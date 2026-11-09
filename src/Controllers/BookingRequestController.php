<?php
namespace Bookster\Controllers;

use Bookster\Features\Auth\CustomerOwnership;
use Bookster\Services\SettingsService;
use Bookster\Services\AppointmentsService;
use Bookster\Services\BookingsService;
use Bookster\Services\CustomersService;
use Bookster\Services\BookingRequestService;
use Bookster\Services\BookingEventService;
use Bookster\Services\AppointmentMetasService;
use Bookster\Services\BookingMetasService;
use Bookster\Services\SlotEnforcementService;
use Bookster\Services\OrdersService;
use Bookster\Services\OrderGuardService;
use Bookster\Services\CheckoutService;
use Bookster\Services\PaymentService;
use Bookster\Features\Booking\BookingParts;
use Bookster\Features\Booking\BookingRequestItems;
use Bookster\Features\Checkout\ChargeGuard;
use Bookster\Features\Checkout\SessionThrottle;
use Bookster\Features\Checkout\PaymentReversedException;
use Bookster\Features\Payment\BookingPayable;
use Bookster\Features\Payment\OrderPayable;
use Bookster\Features\Payment\PaymentGateway;
use Bookster\Features\Payment\PaymentResult;
use Bookster\Features\Utils\Decimal;
use Bookster\Features\Errors\SlotUnavailableException;
use Bookster\Features\Order\OrderItem;
use Bookster\Features\Order\OrderKinds;
use Bookster\Features\Order\SeriesItems;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Enums\PaymentStatusEnum;
use Bookster\Features\Logger;
use Bookster\Models\ServiceModel;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Auth\RestAuth;
use Bookster\Models\TransactionModel;
use Bookster\Models\CustomerModel;
use Bookster\Features\Utils\ArrayUtils;
use Bookster\Features\Utils\RandomUtils;
use Bookster\Features\Errors\ForbiddenException;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Utils\AgentLock;
use Bookster\Features\Constants\DataKey;
use Bookster\Services\TriggerService;
use Bookster\Features\Notice\TriggerCatalog;

/**
 * API Controller for Booking Request from Customer
 *
 * @method static BookingRequestController get_instance()
 */
class BookingRequestController extends BaseRestController {
    use SingletonTrait;

    /** @var SettingsService */
    private $settings_service;
    /** @var AppointmentsService */
    private $appointments_service;
    /** @var BookingsService */
    private $bookings_service;
    /** @var CustomersService */
    private $customers_service;
    /** @var AppointmentMetasService */
    private $appointment_metas_service;
    /** @var BookingMetasService */
    private $booking_metas_service;
    /** @var BookingRequestService */
    private $booking_request_service;
    /** @var BookingEventService */
    private $booking_event_service;
    /** @var SlotEnforcementService */
    private $slot_enforcement_service;
    /** @var OrdersService */
    private $orders_service;
    /** @var OrderGuardService */
    private $order_guard;
    /** @var CheckoutService */
    private $checkout_service;
    /** @var PaymentService */
    private $payment_service;
    /** @var callable[] Booking events of the current request, fired after COMMIT. */
    private $after_commit = [];
    /** @var PaymentReversedException[] Refunds of the current request that failed, kept after ROLLBACK. */
    private $refund_failures = [];
    /** @var array{0: PaymentGateway, 1: PaymentResult}|null The current request's charge, until it is committed or reversed. */
    private $charged = null;

    /** Order source of a series booked from the booking form. */
    public const ORDER_SOURCE = 'customer';

    protected function __construct() {
        $this->settings_service          = SettingsService::get_instance();
        $this->appointments_service      = AppointmentsService::get_instance();
        $this->bookings_service          = BookingsService::get_instance();
        $this->customers_service         = CustomersService::get_instance();
        $this->appointment_metas_service = AppointmentMetasService::get_instance();
        $this->booking_event_service     = BookingEventService::get_instance();
        $this->booking_metas_service     = BookingMetasService::get_instance();
        $this->booking_request_service   = BookingRequestService::get_instance();
        $this->slot_enforcement_service  = SlotEnforcementService::get_instance();
        $this->orders_service            = OrdersService::get_instance();
        $this->order_guard               = OrderGuardService::get_instance();
        $this->checkout_service          = CheckoutService::get_instance();
        $this->payment_service           = PaymentService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        register_rest_route(
            self::REST_NAMESPACE,
            'bookings/request',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_request_booking' ],
                    'permission_callback' => [ $this, 'user_can_book_appointment' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            'checkout/session',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_open_checkout_session' ],
                    // Like the booking form's other routes: guests pay too. It only opens a payment at the server's price.
                    'permission_callback' => '__return_true',
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            'bookings/request/check',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_check_booking_request' ],
                    // Writes nothing and returns conflict codes only, like the public booked-times routes.
                    'permission_callback' => '__return_true',
                ],
            ]
        );
    }

    public function request_booking( \WP_REST_Request $request ) {
        [ $shared, $overrides ] = BookingRequestItems::split( $request->get_json_params() );
        $this->validate_request_keys( $shared, $overrides );
        $is_series = null !== $overrides;
        $gateway   = $this->require_gateway( $shared, $is_series );

        // Validate. The request's own filters (captcha, timezone) run once; each date gets its own time and price.
        $inputs = $this->prepare_inputs( $shared, $overrides );
        if ( $is_series ) {
            $this->require_items_allowed( $inputs, $overrides );
        }
        $this->validate_dates( $inputs );

        /**
         * Validate input before saving to database, e.g: captcha, ... No money moves here: a gateway charges in `charge()`.
         */
        $first_meta = (array) ( $inputs[0]['bookingMetaInput'] ?? [] );
        $inputs[0]  = array_merge( apply_filters( 'bookster_validate_booking_input', $inputs[0] ), [ 'orderItem' => $inputs[0]['orderItem'] ] );
        for ( $i = 1, $count = count( $inputs ); $i < $count; $i++ ) {
            $inputs[ $i ] = $this->with_validated( $inputs[ $i ], $inputs[0], $first_meta, $shared, $overrides[0], $overrides[ $i ] );
        }

        // Price. Only the server's amount is charged; a session approved for another amount is refused.
        $amount  = $this->checkout_service->price( $inputs );
        $inputs  = $this->with_free_status( $inputs, $gateway );
        $session = $this->checkout_service->require_session( $gateway, $inputs[0]['transactionInput'], $amount );

        // Reserve. Every date is checked before anything is written.
        $contact_input = $inputs[0]['contactInput'];
        $customer_id   = $this->find_customer_id( $contact_input, true );
        $placements    = $is_series
            ? $this->place_series_or_throw( $inputs, $customer_id )
            : [
                $this->slot_enforcement_service->place_or_throw(
                    $inputs[0]['apptInput'],
                    $customer_id,
                    (int) ( $inputs[0]['bookingInput']['seats'] ?? 1 ),
                    [ 'booking_request_input' => $inputs[0] ]
                ),
            ];

        // Charge: the only place money moves. Anything that fails after it gives the money back.
        $result = $gateway->charge( $amount, $session, $inputs[0]['transactionInput'] );
        if ( null !== $result && ! $result->holds_money() ) {
            throw new InvalidArgumentException( esc_html__( 'The payment did not go through. Please try again.', 'bookster' ) );
        }
        // Kept until COMMIT: a failed COMMIT still has to give the money back.
        $this->charged = null === $result ? null : [ $gateway, $result ];
        try {
            return ChargeGuard::run(
                $gateway,
                $result,
                fn() => $this->write_checkout( $inputs, $placements, $is_series, $gateway, $result, $session )
            );
        } catch ( PaymentReversedException $ex ) {
            $this->charged = null;
            if ( null !== $ex->refund_error() ) {
                $this->refund_failures[] = $ex;
            }
            throw $ex;
        }
    }

    /**
     * Customer, order, every date's booking, and the payment.
     *
     * @param array[]               $inputs     Prepared dates.
     * @param array[]               $placements Their placements.
     * @param bool                  $is_series
     * @param PaymentGateway        $gateway
     * @param PaymentResult|null    $result     What the charge reported.
     * @param TransactionModel|null $session
     * @return array The response.
     */
    private function write_checkout( array $inputs, array $placements, bool $is_series, PaymentGateway $gateway, ?PaymentResult $result, ?TransactionModel $session ): array {
        $contact_input = $inputs[0]['contactInput'];
        $preview_code  = null;
        if ( true === $contact_input['isGuest'] ) {
            // check customer exist with email -> create new customer
            $customer     = $this->update_contact_for_guest_customer( $contact_input['values'] );
            $preview_code = RandomUtils::gen_random_string( 8 );
        } else {
            $customer = $this->update_contact_for_current_customer( $contact_input['values'] );
        }

        $order   = $is_series
            ? $this->orders_service->create(
                [
                    'customer_id' => (int) $customer->customer_id,
                    'source'      => self::ORDER_SOURCE,
                    'kind'        => $inputs[0]['orderItem']['kind'],
                ]
            )
            : null;
        $written = $this->order_guard->as_order(
            function () use ( $inputs, $placements, $customer, $order ) {
                $written = [];
                foreach ( $inputs as $index => $input ) {
                    $written[] = $this->insert_booking( $input, $placements[ $index ], $customer, $order );
                }
                return $written;
            }
        );

        $first       = $written[0];
        $transaction = $this->checkout_service->record(
            $gateway,
            $result,
            $session,
            [
                'appointment_id' => (int) $first['appointment']->appointment_id,
                'customer_id'    => (int) $customer->customer_id,
            ] + ( null === $order ? [ 'booking_id' => (int) $first['booking']->booking_id ] : [ 'order_id' => (int) $order->order_id ] )
        );
        if ( null !== $transaction && PaymentResult::SUCCEEDED === $result->status ) {
            $payable = null === $order
                ? new BookingPayable( $first['booking'] )
                : new OrderPayable( $order, array_column( $written, 'booking' ) );
            $this->checkout_service->apply( $transaction, $payable );
            $transaction = TransactionModel::find( (int) $transaction->transaction_id );
        }

        foreach ( $written as $index => $item ) {
            $written[ $index ] = $this->finish_booking( $inputs[ $index ], $item, $customer, $transaction, $preview_code, 0 === $index );
        }

        // Notices after COMMIT, so a rollback never sends one.
        $context              = [ 'trigger_by' => [ 'bookster', 'customer' ] ];
        $fire                 = function () use ( $written, $order, $context ) {
            foreach ( $written as $item ) {
                if ( $item['created'] ) {
                    $this->booking_event_service->fire_appointment_created( $item['appointment'], $context );
                } else {
                    $this->booking_event_service->fire_booking_created( $item['booking'], $item['appointment'], $context );
                }
            }
            if ( null !== $order ) {
                $this->booking_event_service->fire_order_created( $order, $context );
            }
        };
        $this->after_commit[] = null === $order
            ? $fire
            : fn() => TriggerService::get_instance()->within_order( (int) $order->order_id, TriggerCatalog::ORDER_CREATED, $fire );

        $first               = $written[0];
        $is_guest_on_account = true === $contact_input['isGuest'] && $this->is_linked_to_wp_user( $customer );
        $response            = [
            'appointment' => $first['appointment']->to_array_for_customer_role( $customer->customer_id ),
            'transaction' => null === $transaction ? null : $transaction->to_client_array(),
            'customer'    => $is_guest_on_account ? $this->customer_response_for_guest( $customer, $contact_input['values'] ) : $customer->to_array_for_customer_role(),
        ];
        if ( null !== $preview_code ) {
            $response['preview_code'] = $preview_code;
        }
        if ( null !== $result && ! empty( $result->client_data ) ) {
            $response['payment'] = $result->client_data;
        }
        if ( null !== $order ) {
            $response['order_id']     = (int) $order->order_id;
            $response['appointments'] = array_map(
                static fn( $item ) => $item['appointment']->to_array_for_customer_role( $customer->customer_id ),
                $written
            );
        }

        $response = apply_filters( 'bookster_request_booking_response', $response, $first['appointment'], $first['booking'], $transaction, $customer, $inputs[0] );
        return $response;
    }

    /**
     * One date's appointment and booking.
     *
     * @param array                            $input     Prepared booking request of one date.
     * @param array                            $placement Its placement.
     * @param CustomerModel                    $customer
     * @param \Bookster\Models\OrderModel|null $order
     * @return array{appointment: \Bookster\Models\AppointmentModel, booking: \Bookster\Models\BookingModel, created: bool}
     */
    private function insert_booking( array $input, array $placement, CustomerModel $customer, $order ): array {
        $appt_input                   = $input['apptInput'];
        $booking_input                = $input['bookingInput'];
        $booking_meta_input           = $input['bookingMetaInput'];
        $booking_input['customer_id'] = $customer->customer_id;
        if ( null !== $order ) {
            $booking_input['order_id'] = (int) $order->order_id;
        }

        /**
         * Which appointment to add the new booking. Addons may resolve or reject it; $placement
         * holds the engine's target (`new` or `join` an existing appointment).
         */
        $appointment = apply_filters( 'bookster_booking_appointment', null, $appt_input, $booking_input, $booking_meta_input, $placement );
        if ( null === $appointment && 'join' === $placement['result']['target']['kind'] ) {
            $appointment = $this->appointments_service->find_by_id_with_info( (int) $placement['result']['target']['appointment_id'] );
        }
        $created = false;
        if ( null === $appointment ) {
            $appointment = $this->appointments_service->insert( $appt_input );
            $created     = true;
        }

        $booking_input['appointment_id'] = $appointment->appointment_id;
        $booking                         = $this->bookings_service->insert( $booking_input );

        return [
            'appointment' => $appointment,
            'booking'     => $this->bookings_service->get_booking( $booking->booking_id ),
            'created'     => $created,
        ];
    }

    /**
     * A date's metas, then the success action. It runs here, inside the transaction: add-ons
     * save their own data in it.
     *
     * @param array                 $input        Prepared booking request of one date.
     * @param array                 $item         insert_booking() result.
     * @param CustomerModel         $customer
     * @param TransactionModel|null $transaction  The checkout's payment, shared by every date.
     * @param string|null           $preview_code Guest preview code, shared by every date.
     * @param bool                  $is_first     The date the payment's activity is logged on; it may not cover the others.
     * @return array{appointment: \Bookster\Models\AppointmentModel, booking: \Bookster\Models\BookingModel, transaction: TransactionModel|null, created: bool}
     */
    private function finish_booking( array $input, array $item, CustomerModel $customer, ?TransactionModel $transaction, ?string $preview_code, bool $is_first ): array {
        $booking_meta_input = $input['bookingMetaInput'];
        $contact_input      = $input['contactInput'];
        if ( null !== $preview_code ) {
            $booking_meta_input[ DataKey::BOOKING_META_PREVIEW_CODE ] = $preview_code;
        }

        $is_guest_on_account = true === $contact_input['isGuest'] && $this->is_linked_to_wp_user( $customer );
        if ( $is_guest_on_account ) {
            $customer_name  = $contact_input['values']['first_name'] . ' ' . $contact_input['values']['last_name'];
            $activity_title = 'Booked as Guest by ' . $customer_name;
        } else {
            $customer_name  = $customer->first_name . ' ' . $customer->last_name;
            $activity_title = 'Booked by Customer ' . $customer_name;
        }
        $booking_meta_input['displayActivities'] = [
            [
                'title'     => $activity_title,
                'timestamp' => current_time( 'mysql' ),
            ],
        ];
        if ( null !== $transaction && $is_first ) {
            $booking_meta_input['displayActivities'][] = [
                'title'     => 'Payment ' . $transaction->transaction_status,
                'timestamp' => current_time( 'mysql' ),
            ];
        }

        $booking = $item['booking'];
        $this->booking_metas_service->upsert_multiple_by_booking_id( $booking->booking_id, $booking->appointment_id, $booking->customer_id, $booking_meta_input );

        /** Load Model with Joined Property */
        $appointment = $this->appointments_service->find_by_id_with_info( $item['appointment']->appointment_id );
        $booking     = $this->bookings_service->get_booking( $booking->booking_id );

        /**
         * Do something after new booking, blocking the response, e.g: save meta, validate ...
         */
        do_action( 'bookster_request_booking_success', $appointment, $booking, $transaction, $customer, $input );

        return [
            'appointment' => $appointment,
            'booking'     => $booking,
            'transaction' => $transaction,
            'created'     => $item['created'],
        ];
    }

    /**
     * The gateway a request pays with: enabled and offered at checkout, and able to pay for a series.
     *
     * @param array $shared BookingRequestItems::split()[0].
     * @param bool  $is_series
     * @throws InvalidArgumentException Otherwise.
     */
    private function require_gateway( array $shared, bool $is_series ): PaymentGateway {
        $gateway_id = $shared['transactionInput']['payment_gateway'] ?? null;
        if ( ! is_string( $gateway_id ) || '' === $gateway_id ) {
            throw new InvalidArgumentException( 'Payment Gateway is Required' );
        }

        $gateway = $this->payment_service->get_gateway( $gateway_id );
        if ( null === $gateway || ! $this->payment_service->is_payment_gateway_enabled( $gateway_id ) ) {
            throw new InvalidArgumentException( 'Payment Gateway is Not Enabled' );
        }
        if ( $is_series && ! $gateway->supports( PaymentGateway::FEATURE_SERIES ) ) {
            throw new InvalidArgumentException( esc_html__( 'This payment method cannot pay for a series.', 'bookster' ) );
        }
        return $gateway;
    }

    /**
     * Free marks paid only what costs nothing: a date whose deposit is 0 still owes its total.
     *
     * @param array[]        $inputs
     * @param PaymentGateway $gateway
     * @return array[]
     */
    private function with_free_status( array $inputs, PaymentGateway $gateway ): array {
        if ( PaymentGatewayEnum::FREE !== $gateway->id() ) {
            return $inputs;
        }
        foreach ( $inputs as $index => $input ) {
            if ( Decimal::from_string( (string) $input['bookingInput']['total_amount'] )->is_zero() ) {
                $inputs[ $index ]['bookingInput']['payment_status'] = PaymentStatusEnum::COMPLETE;
            }
        }
        return $inputs;
    }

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
        $input = $this->booking_request_service->validate_and_prepare_transient_booking_request_input( $input );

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
            __( 'Some of these times are no longer available. Please check the dates again.', 'bookster' ),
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
        [ $shared, $overrides ] = BookingRequestItems::split( $request->get_json_params() );
        // The form checks dates on the Date & time step, before the Contact step.
        $shared['contactInput'] = is_array( $shared['contactInput'] ?? null ) ? $shared['contactInput'] : [
            'isGuest' => ! is_user_logged_in(),
            'values'  => [],
        ];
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
     * Opens the payment the customer approves in the form, priced by the server for every date
     * of the request. The booking request then charges it.
     *
     * @param \WP_REST_Request $request The booking request; `transactionInput.sessionId` reuses the form's earlier session.
     * @return array{sessionId: string, amount: string, total: string, gateway: array}
     */
    public function open_checkout_session( \WP_REST_Request $request ): array {
        [ $shared, $overrides ] = BookingRequestItems::split( $request->get_json_params() );
        $shared['contactInput'] = is_array( $shared['contactInput'] ?? null ) ? $shared['contactInput'] : [
            'isGuest' => ! is_user_logged_in(),
            'values'  => [],
        ];
        $this->validate_request_keys( $shared, $overrides );
        $gateway = $this->require_gateway( $shared, null !== $overrides );
        if ( ! $gateway->supports( PaymentGateway::FEATURE_SESSION ) ) {
            throw new InvalidArgumentException( 'This payment method has no checkout session.' );
        }

        $inputs = $this->prepare_inputs( $shared, $overrides, false );
        if ( null !== $overrides ) {
            $this->require_items_allowed( $inputs, $overrides );
        }
        $this->validate_dates( $inputs );
        $amount = $this->checkout_service->price( $inputs );
        if ( 0 === $amount->due_minor() ) {
            throw new InvalidArgumentException( esc_html__( 'Nothing is due now for this booking.', 'bookster' ) );
        }

        $session_id = $shared['transactionInput']['sessionId'] ?? null;
        return $this->checkout_service->open_session( $gateway, $amount, is_string( $session_id ) && '' !== $session_id ? $session_id : null );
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
            'bookingMetaInput' => [],
            'transactionInput' => [ 'transactionId', 'payment_gateway', 'sessionId' ],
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

    private function update_contact_for_guest_customer( $values ) {
        $email = $values['email'];

        $update_args = ArrayUtils::pick(
            $values,
            [ 'first_name', 'last_name', 'phone' ]
        );

        $customer = $this->customers_service->find_one_with_info( [ 'email' => $email ] );

        if ( null === $customer ) {
            // create new customer record
            $update_args['email'] = $email;
            $customer             = $this->customers_service->insert( $update_args );
        } elseif ( ! $this->is_linked_to_wp_user( $customer ) ) {
            // customer record existed, a guest must not modify the profile of a registered account
            $customer->update( $update_args );
        }

        return $customer;
    }

    /**
     * Reads through the magic getter: DataModel has no __isset, so empty()/isset() on an attribute is always "unset".
     *
     * @param CustomerModel $customer
     * @return bool
     */
    private function is_linked_to_wp_user( CustomerModel $customer ) {
        return (int) $customer->wp_user_id > 0;
    }

    /**
     * For guest booking on a registered account, only return what the guest submitted
     *
     * @param CustomerModel $customer
     * @param array         $values
     *
     * @return array
     */
    private function customer_response_for_guest( CustomerModel $customer, $values ) {
        $arr = $customer->to_array_for_customer_role();
        return array_merge(
            ArrayUtils::pick( $arr, [ 'customer_id', 'email' ] ),
            ArrayUtils::pick( $values, [ 'first_name', 'last_name', 'phone' ] )
        );
    }

    private function update_contact_for_current_customer( $values ) {
        $current_user = wp_get_current_user();
        $customer_id  = $values['customer_id'] ?? null;

        $update_args               = ArrayUtils::pick(
            $values,
            [ 'first_name', 'last_name', 'phone' ]
        );
        $update_args['wp_user_id'] = $current_user->ID;

        if ( null !== $customer_id ) {
            // update record with customer_id
            $customer = $this->customers_service->require_customer_is_current_user( $customer_id );
            $customer->update( $update_args );

            return $customer;
        }

        $customer = $this->customers_service->find_one_with_info( [ 'email' => $current_user->user_email ] );
        if ( null !== $customer && CustomerOwnership::DENY === $this->customers_service->ownership_of( $customer, $current_user ) ) {
            throw new ForbiddenException( esc_html__( 'This email belongs to another account.', 'bookster' ) );
        }

        if ( null === $customer ) {
            // create new customer record
            $update_args['email'] = $current_user->user_email;
            $customer             = $this->customers_service->insert( $update_args );
        } else {
            // customer record existed
            $customer->update( $update_args );
        }

        return $customer;
    }

    /**
     * Serializes requests for the same agent with a MySQL session lock, held for the whole
     * write (slot check + insert), so two simultaneous requests for the same slot can't both
     * pass the overlap check before either commits. Scoped to this call site rather than
     * `BaseRestController::exec_write()` itself, which many unrelated write endpoints share
     * and have no "agent" to lock on.
     *
     * @param \WP_REST_Request $request
     */
    public function exec_request_booking( \WP_REST_Request $request ) {
        $this->after_commit    = [];
        $this->refund_failures = [];
        $this->charged         = null;
        $response              = AgentLock::run(
            BookingRequestItems::agent_ids( $request->get_json_params() ),
            fn() => $this->exec_write( [ $this, 'request_booking' ], $request )
        );

        if ( ! is_wp_error( $response ) ) {
            foreach ( $this->after_commit as $fire ) {
                // The booking is committed: a failing listener must not turn it into an error the client retries.
                try {
                    $fire();
                } catch ( \Throwable $ex ) {
                    Logger::log_throwable( $ex );
                }
            }
        }
        $this->after_commit = [];
        if ( is_wp_error( $response ) && null !== $this->charged ) {
            // Charged, written, then COMMIT failed: nothing was booked.
            $this->reverse_uncommitted_charge( ...$this->charged );
        }
        $this->charged = null;
        // After ROLLBACK, which would erase it.
        foreach ( $this->refund_failures as $failure ) {
            $this->checkout_service->remember_refund_failure( $failure );
        }
        $this->refund_failures = [];

        return rest_ensure_response( $response );
    }

    private function reverse_uncommitted_charge( PaymentGateway $gateway, PaymentResult $result ) {
        try {
            ChargeGuard::run(
                $gateway,
                $result,
                static function () {
                    throw new \RuntimeException( 'The booking could not be saved.' );
                }
            );
        } catch ( PaymentReversedException $ex ) {
            Logger::log_throwable( $ex );
            if ( null !== $ex->refund_error() ) {
                $this->refund_failures[] = $ex;
            }
        }
    }

    public function exec_open_checkout_session( \WP_REST_Request $request ) {
        // Counted before the write and outside its log: a refused request is expected, and a bot sends many.
        // Reopening the form's own open session updates its payment; any other id opens a new one.
        $session_id = ( (array) $request->get_json_params() )['transactionInput']['sessionId'] ?? null;
        if ( ! is_string( $session_id ) || ! $this->checkout_service->is_open_session( $session_id ) ) {
            $refused = SessionThrottle::count_new_session();
            if ( null !== $refused ) {
                return rest_ensure_response( $refused );
            }
        }
        return $this->exec_write( [ $this, 'open_checkout_session' ], $request );
    }

    public function exec_check_booking_request( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'check_booking_request' ], $request );
    }
}
