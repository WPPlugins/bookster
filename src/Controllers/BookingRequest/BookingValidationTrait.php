<?php
namespace Bookster\Controllers\BookingRequest;

use Bookster\Features\Auth\CustomerOwnership;
use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Booking\BookingParts;
use Bookster\Features\Booking\BookingRequestItems;
use Bookster\Features\Errors\ForbiddenException;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Errors\SlotUnavailableException;
use Bookster\Features\Notice\CustomerLocale;
use Bookster\Features\Order\OrderItem;
use Bookster\Features\Order\OrderKinds;
use Bookster\Features\Order\SeriesItems;
use Bookster\Models\ServiceModel;
use Bookster\Services\SlotEnforcementService;

/**
 * Checks a booking request before anything is written: input, permissions and slots.
 */
trait BookingValidationTrait {

    /**
     * Every item of the request, prepared. Each gets its place in the order (`orderItem`) first,
     * so the prepare and pricing filters can read it.
     *
     * @param array        $shared        BookingRequestItems::split()[0].
     * @param array[]|null $overrides     BookingRequestItems::split()[1].
     * @param bool         $contact_known See prepare_input().
     * @return array[]
     */
    private function prepare_inputs( array $shared, ?array $overrides, bool $contact_known = true ): array {
        $inputs     = BookingRequestItems::inputs( $shared, $overrides );
        $kind       = null === $overrides ? '' : $this->booking_request_service->order_kind_before_prepare( $inputs );
        $registered = OrderKinds::registered();
        $count      = count( $inputs );
        $agent_ids  = array_map( fn( $input ) => (int) ( $input['apptInput']['agent_ids'][0] ?? 0 ), array_values( $inputs ) );
        foreach ( $inputs as $index => $input ) {
            $context            = OrderItem::context( $index, $count, $kind, $registered, $agent_ids );
            $input['orderItem'] = $context;
            $inputs[ $index ]   = array_merge( $this->prepare_input( $input, $contact_known ), [ 'orderItem' => $context ] );
        }
        return $inputs;
    }

    /**
     * Service, time and price of one date, the guest rules, and the prepare filter.
     *
     * @param array $input
     * @param bool  $contact_known False for a check, which may come before the Contact step.
     * @return array
     */
    private function prepare_input( array $input, bool $contact_known = true ): array {
        $input  = $this->booking_request_service->validate_and_prepare_transient_booking_request_input( $input );
        $locale = CustomerLocale::to_store( $input['bookingMetaInput'][ CustomerLocale::META_KEY ] ?? null );
        if ( null === $locale ) {
            unset( $input['bookingMetaInput'][ CustomerLocale::META_KEY ] );
        } else {
            $input['bookingMetaInput'][ CustomerLocale::META_KEY ] = $locale;
        }

        // Before the filters, so add-ons only ever see a guest who may book.
        // A check before the Contact step has no email yet.
        if ( true === ( $input['contactInput']['isGuest'] ?? false ) && ( $contact_known || ! empty( $input['contactInput']['values'] ) ) ) {
            $guest_email = $input['contactInput']['values']['email'] ?? '';
            if ( ! is_string( $guest_email ) || ! is_email( $guest_email ) ) {
                throw new InvalidArgumentException( esc_html__( 'Please enter a valid email address.', 'bookster' ) );
            }
            $this->guest_can_book_appointment( $guest_email );
        }

        /**
         * Some data need to be prepared in the backend, e.g: total_amount, payment gateway, ...
         */
        return apply_filters( 'bookster_prepare_booking_input', $input );
    }

    /**
     * Another item takes what the request-level validation decided for the first: its metas,
     * contact and transaction input. The item keeps its own metas, and what it prepared for itself.
     *
     * @param array $input      Prepared item.
     * @param array $validated  The first item after `bookster_validate_booking_input`.
     * @param array $first_meta The first item's meta before validation.
     * @param array $shared     BookingRequestItems::split()[0].
     * @param array $first_item BookingRequestItems::split()[1][0].
     * @param array $item       This item in BookingRequestItems::split()[1].
     * @return array
     */
    private function with_validated( array $input, array $validated, array $first_meta, array $shared, array $first_item, array $item ): array {
        foreach ( [ 'contactInput', 'transactionInput' ] as $key ) {
            if ( array_key_exists( $key, $validated ) ) {
                $input[ $key ] = $validated[ $key ];
            }
        }
        if ( is_array( $validated['bookingMetaInput'] ?? null ) ) {
            $input['bookingMetaInput'] = BookingRequestItems::validated_meta(
                $validated['bookingMetaInput'],
                $first_meta,
                (array) ( $input['bookingMetaInput'] ?? [] ),
                $shared,
                $first_item,
                $item
            );
        }
        return $input;
    }

    /**
     * The customer a booking will belong to, found the way the write step finds it, without
     * writing. Null for someone with no customer record yet, who has no bookings.
     *
     * @param array $contact_input
     * @param bool  $include_guests Look a guest up by the email they typed. The check route
     *                              doesn't, so nobody can probe another person's bookings.
     * @return int|null
     */
    private function find_customer_id( array $contact_input, bool $include_guests ): ?int {
        if ( true === ( $contact_input['isGuest'] ?? false ) ) {
            $email = $contact_input['values']['email'] ?? '';
            if ( ! $include_guests || ! is_string( $email ) || '' === $email ) {
                return null;
            }
            $customer = $this->customers_service->find_one_with_info( [ 'email' => $email ] );
            return null === $customer ? null : (int) $customer->customer_id;
        }

        $customer_id = $contact_input['values']['customer_id'] ?? null;
        if ( null !== $customer_id ) {
            return (int) $this->customers_service->require_customer_is_current_user( (int) $customer_id )->customer_id;
        }
        $customer = $this->customers_service->find_one_with_info( [ 'email' => wp_get_current_user()->user_email ] );
        if ( null === $customer ) {
            return null;
        }
        // Refused here, before pricing and charging, not only when the contact is written.
        if ( CustomerOwnership::DENY === $this->customers_service->ownership_of( $customer, wp_get_current_user() ) ) {
            throw new ForbiddenException( esc_html__( 'This email belongs to another account.', 'bookster' ) );
        }
        return (int) $customer->customer_id;
    }

    /**
     * Several bookings need an add-on that allows them: a series of one service, or several
     * services booked together. No two may overlap.
     *
     * @param array[]      $inputs      Prepared items.
     * @param array[]|null $overrides   BookingRequestItems::split()[1].
     * @param bool         $enforce_max False for a check: the form checks spare dates to replace unavailable ones.
     * @throws InvalidArgumentException Otherwise.
     */
    private function require_items_allowed( array $inputs, ?array $overrides, bool $enforce_max = true ): void {
        if ( ! BookingRequestItems::are_parts( $overrides ) ) {
            $this->require_series_allowed( $inputs, $enforce_max );
            return;
        }

        BookingParts::require_accepted( $inputs );
    }

    /**
     * A series needs a service whose add-on allows it, with no more dates than it allows.
     *
     * @param array[] $inputs
     * @param bool    $enforce_max
     */
    private function require_series_allowed( array $inputs, bool $enforce_max = true ): void {
        $appt_input = $inputs[0]['apptInput'];

        /**
         * Most dates one series of this service may hold; 0 (the default) means it can't be booked as a series.
         *
         * @param int          $max
         * @param ServiceModel $service
         */
        $max = (int) apply_filters( 'bookster_booking_series_max', 0, $appt_input['service'] );
        if ( 0 === $max || ( $enforce_max && count( $inputs ) > $max ) ) {
            throw new InvalidArgumentException(
                0 === $max
                    ? esc_html__( 'This service cannot be booked as a series.', 'bookster' )
                    /* translators: %d: most appointments in one series */
                    : esc_html( sprintf( __( 'This service can be booked at most %d times in a series.', 'bookster' ), $max ) )
            );
        }

        SeriesItems::reject_overlaps( array_column( $inputs, 'apptInput' ) );
    }

    /**
     * Lets the service's add-on reject the request's dates, one date or a series.
     *
     * @param array[] $inputs Prepared dates.
     * @throws InvalidArgumentException From an add-on.
     */
    private function validate_dates( array $inputs ): void {
        /**
         * Rejects dates this service's add-on doesn't accept, e.g. full days that are not
         * consecutive, or fewer than a stay's fewest days. Throw InvalidArgumentException with a
         * message for the customer.
         *
         * @param array[]      $inputs  Prepared dates, in request order.
         * @param ServiceModel $service
         */
        do_action( 'bookster_validate_booking_dates', $inputs, $inputs[0]['apptInput']['service'] );
    }

    /**
     * Each date's placement, without writing.
     *
     * @param array[]  $inputs      Prepared dates.
     * @param int|null $customer_id
     * @return array[] SlotEnforcementService::place() results, in date order.
     */
    private function place_dates( array $inputs, ?int $customer_id ): array {
        return array_map(
            fn( $input ) => $this->slot_enforcement_service->place(
                $input['apptInput'],
                $customer_id,
                (int) ( $input['bookingInput']['seats'] ?? 1 ),
                [ 'booking_request_input' => $input ]
            ),
            $inputs
        );
    }

    /**
     * @param array[]  $inputs
     * @param int|null $customer_id
     * @return array[] Placements, in date order.
     * @throws SlotUnavailableException 409 listing every date that can't be booked.
     */
    private function place_series_or_throw( array $inputs, ?int $customer_id ): array {
        $placements = $this->place_dates( $inputs, $customer_id );
        $rejected   = [];
        $codes      = [];
        foreach ( $placements as $index => $placement ) {
            if ( SlotEnforcementService::must_reject( $placement ) ) {
                $item_codes = array_column( $placement['result']['conflicts'], 'code' );
                $rejected[] = [
                    'index'          => $index,
                    'datetime_start' => $inputs[ $index ]['apptInput']['datetime_start'],
                    'conflicts'      => $item_codes,
                ];
                $codes      = array_merge( $codes, $item_codes );
            }
        }
        if ( empty( $rejected ) ) {
            return $placements;
        }

        throw SlotUnavailableException::conflict(
            [] === array_filter( $rejected, static fn( $item ) => ! in_array( SlotEnforcementService::CUSTOMER_CANCELED, $item['conflicts'], true ) )
                ? SlotEnforcementService::customer_canceled_message( 'customer' )
                : __( 'Some of these times are no longer available. Please check the dates again.', 'bookster' ),
            $codes,
            [
                'service_id'  => (int) ( $inputs[0]['apptInput']['service_id'] ?? 0 ),
                'customer_id' => $customer_id,
                'items'       => $rejected,
                'trigger_by'  => 'customer',
            ],
            [ 'items' => $rejected ]
        );
    }

    /**
     * Whether each date of a request can be booked, writing nothing. Runs the request's
     * validation without `bookster_validate_booking_input`, which spends single-use tokens (reCAPTCHA).
     *
     * @param \WP_REST_Request $request
     * @return array{items: array<int, array{index: int, datetime_start: string, available: bool, conflicts: string[]}>}
     */
    public function check_booking_request( \WP_REST_Request $request ): array {
        // The form checks dates on the Date & time step, before the Contact step.
        [ $shared, $overrides ] = $this->form_request( $request );
        $this->validate_request_keys( $shared, $overrides );
        if ( isset( $shared['transactionInput']['payment_gateway'] ) ) {
            $this->require_gateway( $shared, null !== $overrides );
        }

        $inputs = $this->prepare_inputs( $shared, $overrides, false );
        if ( null !== $overrides ) {
            $this->require_items_allowed( $inputs, $overrides, false );
        }
        $this->validate_dates( $inputs );
        $placements = $this->place_dates( $inputs, $this->find_customer_id( $inputs[0]['contactInput'], false ) );

        // Codes only: conflict details name other people's appointments.
        $items = [];
        foreach ( $placements as $index => $placement ) {
            $items[] = [
                'index'          => $index,
                'datetime_start' => $inputs[ $index ]['apptInput']['datetime_start'],
                'available'      => ! SlotEnforcementService::must_reject( $placement ),
                'conflicts'      => array_values( array_unique( array_column( $placement['result']['conflicts'], 'code' ) ) ),
            ];
        }
        return [ 'items' => $items ];
    }

    /**
     * The shared request's keys, and each item's own booking meta.
     *
     * @param array        $shared    BookingRequestItems::split()[0].
     * @param array[]|null $overrides BookingRequestItems::split()[1].
     * @throws InvalidArgumentException On a key no one allows.
     */
    private function validate_request_keys( array $shared, ?array $overrides ): void {
        $this->validate_payload_allowed_keys( $shared );
        /**
         * Booking meta keys an item of `bookings[]` may set for itself, e.g. a bundle's part.
         * The add-on checks them per item in `bookster_prepare_booking_input`.
         *
         * @param string[] $keys
         */
        // Only parts carry their own meta: a series' dates share the request's.
        BookingRequestItems::require_item_meta_keys(
            $overrides,
            BookingRequestItems::are_parts( $overrides ) ? (array) apply_filters( 'bookster_booking_item_meta_keys', [] ) : []
        );
    }

    private function validate_payload_allowed_keys( array $booking_request_input ) {
        $allowed_keys = [
            'apptInput'        => [
                'service_id',
                'advanced_duration_id',
                'agent_ids',
                'datetime_start',
                'customer_note',
            ],
            'bookingMetaInput' => [ CustomerLocale::META_KEY ],
            'transactionInput' => [ 'transactionId', 'payment_gateway', 'sessionId', 'paymentSources' ],
            'contactInput'     => [ 'isNewCustomer', 'isGuest', 'values' ],
        ];
        $allowed_keys = apply_filters( 'bookster_booking_payload_allowed_keys', $allowed_keys );

        foreach ( $booking_request_input as $input_key => $input_values ) {
            if ( ! array_key_exists( $input_key, $allowed_keys ) ) {
                throw new InvalidArgumentException( esc_html( "Invalid booking input key: $input_key" ) );
            }

            $allowed_fields = $allowed_keys[ $input_key ];
            foreach ( $input_values as $field_key => $field_value ) {
                if ( ! in_array( $field_key, $allowed_fields, true ) ) {
                    throw new InvalidArgumentException( esc_html( "Invalid booking input field: $input_key.$field_key" ) );
                }
            }
        }

        if ( array_key_exists( 'isGuest', $booking_request_input['contactInput'] ?? [] ) && ! is_bool( $booking_request_input['contactInput']['isGuest'] ) ) {
            throw new InvalidArgumentException( 'contactInput.isGuest must be true or false.' );
        }

        $allowed_contact_fields = [ 'first_name', 'last_name', 'email', 'phone', 'customer_id', 'customer_note' ];
        $allowed_contact_fields = apply_filters( 'bookster_booking_contact_allowed_fields', $allowed_contact_fields );
        if ( isset( $booking_request_input['contactInput']['values'] ) ) {
            $contact_values = $booking_request_input['contactInput']['values'];
            foreach ( $contact_values as $field_key => $field_value ) {
                if ( ! in_array( $field_key, $allowed_contact_fields, true ) ) {
                    throw new InvalidArgumentException( esc_html( "Invalid booking contact field: $field_key" ) );
                }
            }
        }

        return $booking_request_input;
    }

    public function user_can_book_appointment( \WP_REST_Request $request ) {
        return BookingRequestItems::is_guest( $request->get_json_params() ) ? true : RestAuth::require_login();
    }

    /**
     * @param string $guest_email
     * @param bool   $strict When true, reject guests whose email belongs to a registered WP user.
     *                       The BOOKSTER_GUEST_CAN_BOOK_APPOINTMENT_STRICT constant, when defined, overrides it.
     */
    public function guest_can_book_appointment( string $guest_email, bool $strict = false ) {
        if ( defined( 'BOOKSTER_GUEST_CAN_BOOK_APPOINTMENT_STRICT' ) ) {
            $strict = (bool) \BOOKSTER_GUEST_CAN_BOOK_APPOINTMENT_STRICT;
        }

        $account_settings = $this->settings_service->get_permissions_settings()['account'];
        if ( true !== $account_settings['enable_guest_booking'] ) {
            throw new ForbiddenException( 'Please login to book appointment!' );
        }

        if ( $strict ) {
            $user = get_user_by( 'email', $guest_email );
            if ( false !== $user ) {
                throw new ForbiddenException( 'Please login to book appointment!' );
            }
        }
    }
}
