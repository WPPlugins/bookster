<?php
namespace Bookster\Controllers\BookingRequest;

use Bookster\Features\Booking\BookingContact;
use Bookster\Features\Booking\BookingRequestItems;
use Bookster\Features\Checkout\ChargeGuard;
use Bookster\Features\Checkout\CheckoutQuote;
use Bookster\Features\Checkout\CheckoutAmount;
use Bookster\Features\Checkout\PaymentReversedException;
use Bookster\Features\Checkout\SourceCover;
use Bookster\Features\Constants\DataKey;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Enums\PaymentStatusEnum;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Logger;
use Bookster\Features\Notice\TriggerCatalog;
use Bookster\Features\Payment\BookingPayable;
use Bookster\Features\Payment\OrderPayable;
use Bookster\Features\Payment\PaymentGateway;
use Bookster\Features\Payment\PaymentResult;
use Bookster\Features\Utils\Decimal;
use Bookster\Features\Utils\RandomUtils;
use Bookster\Models\CustomerModel;
use Bookster\Models\TransactionModel;
use Bookster\Services\Payments\PaymentSourcesService;
use Bookster\Services\TriggerService;

/**
 * Writes a booking request to the database and opens its payment.
 */
trait BookingCheckoutTrait {

    /**
     * Customer, order, every date's booking, and the payment.
     *
     * @param array[]               $inputs     Prepared dates.
     * @param array[]               $placements Their placements.
     * @param bool                  $is_series
     * @param PaymentGateway        $gateway
     * @param PaymentResult|null    $result     What the charge reported.
     * @param TransactionModel|null $session
     * @param SourceCover[]         $covers     What payment sources pay, from PaymentSourcesService::quote().
     * @return array The response.
     */
    private function write_checkout( array $inputs, array $placements, bool $is_series, PaymentGateway $gateway, ?PaymentResult $result, ?TransactionModel $session, array $covers = [] ): array {
        $contact_input = $inputs[0]['contactInput'];
        $preview_code  = null;
        $existed       = false;
        if ( true === $contact_input['isGuest'] ) {
            $contact                = BookingContact::from_request( $contact_input['values'], '' );
            [ $customer, $existed ] = $this->customer_for_guest( (string) $contact_input['values']['email'], $contact ?? [] );
            $preview_code           = RandomUtils::gen_random_string( 8 );
        } else {
            $customer = $this->update_contact_for_current_customer( $contact_input['values'] );
            $contact  = BookingContact::from_request( $contact_input['values'], (string) wp_get_current_user()->user_email );
        }
        foreach ( $inputs as $index => $input ) {
            $inputs[ $index ]['bookingInput']['contact'] = $contact;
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

        $first   = $written[0];
        $payable = null === $order
            ? new BookingPayable( $first['booking'] )
            : new OrderPayable( $order, array_column( $written, 'booking' ) );
        // Sources pay first: the gateway's payment then goes to what they leave owed.
        if ( [] !== $covers ) {
            PaymentSourcesService::get_instance()->pay( $covers, array_column( $written, 'booking' ), $payable, (int) $customer->customer_id, [ 'trigger_by' => [ 'bookster', 'customer' ] ] );
        }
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

        $first    = $written[0];
        $response = [
            'appointment' => $first['appointment']->to_array_for_customer_role( $customer->customer_id, (int) $first['booking']->booking_id ),
            'transaction' => null === $transaction ? null : $transaction->to_client_array(),
            'customer'    => $existed ? $this->customer_response_for_guest( $customer, $contact_input['values'] ) : $customer->to_array_for_customer_role(),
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
                static fn( $item ) => $item['appointment']->to_array_for_customer_role( $customer->customer_id, (int) $item['booking']->booking_id ),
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
        $booking                         = $this->bookings_service->insert( $booking_input, [], 'customer' );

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

        $contact       = $input['bookingInput']['contact'] ?? null;
        $customer_name = null === $contact ? $customer->first_name . ' ' . $customer->last_name : $contact['first_name'] . ' ' . $contact['last_name'];
        if ( true === $contact_input['isGuest'] ) {
            $activity_title = 'Booked as Guest by ' . $customer_name;
        } else {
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

    /**
     * A booking form request split into shared fields and items, with the contact the form has not asked for yet.
     *
     * @param \WP_REST_Request $request
     * @return array{0: array, 1: array[]|null} BookingRequestItems::split().
     */
    private function form_request( \WP_REST_Request $request ): array {
        [ $shared, $overrides ] = BookingRequestItems::split( $request->get_json_params() );
        $shared['contactInput'] = is_array( $shared['contactInput'] ?? null ) ? $shared['contactInput'] : [
            'isGuest' => ! is_user_logged_in(),
            'values'  => [],
        ];
        return [ $shared, $overrides ];
    }

    /**
     * The server's amounts for a booking request and the ways it can pay, before a gateway is picked.
     * The add-ons' date rules run; slot placement is left to the booking request.
     *
     * @param \WP_REST_Request $request The booking request; `transactionInput` is ignored.
     * @return array{dueNow: string, total: string, dueLater: string, choices: array[]}
     */
    public function quote_checkout( \WP_REST_Request $request ): array {
        [ $shared, $overrides ] = $this->form_request( $request );
        $opt_ins                = $this->opt_ins_of( $shared );
        unset( $shared['transactionInput'] );
        $this->validate_request_keys( $shared, $overrides );

        $inputs = $this->prepare_inputs( $shared, $overrides, false );
        if ( null !== $overrides ) {
            $this->require_items_allowed( $inputs, $overrides );
        }
        $this->validate_dates( $inputs );
        [ $amount, , $covers ] = $this->price_with_sources( $inputs, $opt_ins );
        return CheckoutQuote::of(
            $amount,
            array_map( [ $this->payment_service, 'choice_data' ], $this->payment_service->checkout_choices( null !== $overrides ) ),
            array_map( fn( SourceCover $cover ) => $cover->client, $covers )
        );
    }

    /**
     * The request's opt-ins to payment sources, e.g. `[ 'package' ]`.
     *
     * @param array $shared BookingRequestItems::split()[0].
     * @return string[]
     * @throws InvalidArgumentException When it isn't a list of ids.
     */
    private function opt_ins_of( array $shared ): array {
        $opt_ins = $shared['transactionInput']['paymentSources'] ?? [];
        if ( ! is_array( $opt_ins ) || [] !== array_filter( $opt_ins, fn( $id ) => ! is_string( $id ) ) ) {
            throw new InvalidArgumentException( 'transactionInput.paymentSources must be a list of ids.' );
        }
        return array_values( $opt_ins );
    }

    /**
     * The server's price after the payment sources the request opts into: only a logged-in customer's own
     * holdings count; a guest who opts in is refused.
     *
     * @param array[]  $inputs  Prepared dates.
     * @param string[] $opt_ins
     * @param bool     $required The booking itself: a ticked source that no longer fits refuses it.
     * @return array{0: CheckoutAmount, 1: array[], 2: SourceCover[]} The amount, the dates repriced by the sources, the covers.
     */
    private function price_with_sources( array $inputs, array $opt_ins, bool $required = false ): array {
        $sources = PaymentSourcesService::get_instance();
        $covers  = [];
        if ( [] !== $opt_ins ) {
            $customer_id = true === ( $inputs[0]['contactInput']['isGuest'] ?? false ) || ! is_user_logged_in()
                ? null
                : ( $this->find_customer_id( $inputs[0]['contactInput'], false ) ?? 0 );
            $covers      = $sources->quote( $inputs, $customer_id, $opt_ins, $required );
            $inputs      = $sources->inputs_of( $inputs, $covers );
        }
        return [ $sources->cover_amount( $this->checkout_service->price( $inputs ), $covers ), $inputs, $covers ];
    }

    /**
     * Opens the payment the customer approves in the form, priced by the server for every date
     * of the request. The booking request then charges it.
     *
     * @param \WP_REST_Request $request The booking request; `transactionInput.sessionId` reuses the form's earlier session.
     * @return array{sessionId: string, amount: string, total: string, gateway: array}
     */
    public function open_checkout_session( \WP_REST_Request $request ): array {
        [ $shared, $overrides ] = $this->form_request( $request );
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
        [ $amount ] = $this->price_with_sources( $inputs, $this->opt_ins_of( $shared ) );
        if ( 0 === $amount->due_minor() ) {
            throw new InvalidArgumentException( esc_html__( 'Nothing is due now for this booking.', 'bookster' ) );
        }

        $session_id = $shared['transactionInput']['sessionId'] ?? null;
        return $this->checkout_service->open_session( $gateway, $amount, is_string( $session_id ) && '' !== $session_id ? $session_id : null );
    }
}
