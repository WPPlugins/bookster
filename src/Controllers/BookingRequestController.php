<?php
namespace Bookster\Controllers;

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
use Bookster\Features\Booking\BookingRequestItems;
use Bookster\Features\Checkout\ChargeGuard;
use Bookster\Features\Checkout\SessionThrottle;
use Bookster\Features\Checkout\PaymentReversedException;
use Bookster\Features\Payment\PaymentGateway;
use Bookster\Features\Payment\PaymentResult;
use Bookster\Features\Logger;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Errors\WpErrorException;
use Bookster\Features\Utils\AgentLock;
use Bookster\Controllers\BookingRequest\BookingCheckoutTrait;
use Bookster\Controllers\BookingRequest\BookingValidationTrait;
use Bookster\Controllers\BookingRequest\BookingContactTrait;

/**
 * API Controller for Booking Request from Customer
 *
 * @method static BookingRequestController get_instance()
 */
class BookingRequestController extends BaseRestController {
    use SingletonTrait;
    use BookingCheckoutTrait;
    use BookingValidationTrait;
    use BookingContactTrait;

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
            'checkout/quote',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_quote_checkout' ],
                    // Writes nothing and returns only the server's price for what the request already names.
                    'permission_callback' => '__return_true',
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            'checkout/retry',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_retry_payment' ],
                    // Guests retry too; the form's session id proves the booking is theirs.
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
         * Runs once, on the first item; what it changes applies to every item.
         *
         * @param array   $input  The first item.
         * @param array[] $inputs Every item: a series' dates or a bundle's parts, or the one booking.
         */
        $first_meta = (array) ( $inputs[0]['bookingMetaInput'] ?? [] );
        $inputs[0]  = array_merge( apply_filters( 'bookster_validate_booking_input', $inputs[0], $inputs ), [ 'orderItem' => $inputs[0]['orderItem'] ] );
        for ( $i = 1, $count = count( $inputs ); $i < $count; $i++ ) {
            $inputs[ $i ] = $this->with_validated( $inputs[ $i ], $inputs[0], $first_meta, $shared, $overrides[0], $overrides[ $i ] );
        }

        // Price. Only the server's amount is charged; a session approved for another amount is refused.
        // Payment sources (a package) pay their part first; the gateway charges the rest.
        [ $amount, $inputs, $covers ] = $this->price_with_sources( $inputs, $this->opt_ins_of( $shared ), true );
        $inputs                       = $this->with_free_status( $inputs, $gateway );
        $session                      = $this->checkout_service->require_session( $gateway, $inputs[0]['transactionInput'], $amount );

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
                fn() => $this->write_checkout( $inputs, $placements, $is_series, $gateway, $result, $session, $covers )
            );
        } catch ( PaymentReversedException $ex ) {
            $this->forget_reversed( $ex );
            throw $ex;
        }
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
        $this->settle_charge( $response );

        return rest_ensure_response( $response );
    }

    /**
     * After a write that may have charged: a failed COMMIT gives the money back, and refunds that
     * failed are remembered, after ROLLBACK, which would erase them.
     *
     * @param mixed $response What exec_write() returned.
     */
    private function settle_charge( $response ): void {
        if ( is_wp_error( $response ) && null !== $this->charged ) {
            $this->reverse_uncommitted_charge( ...$this->charged );
        }
        $this->charged = null;
        foreach ( $this->refund_failures as $failure ) {
            $this->checkout_service->remember_refund_failure( $failure );
        }
        $this->refund_failures = [];
    }

    /**
     * ChargeGuard already gave the money back; a failed refund is remembered.
     *
     * @param PaymentReversedException $ex
     */
    private function forget_reversed( PaymentReversedException $ex ): void {
        $this->charged = null;
        if ( null !== $ex->refund_error() ) {
            $this->refund_failures[] = $ex;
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

    public function exec_quote_checkout( \WP_REST_Request $request ) {
        $refused = SessionThrottle::count_quote();
        if ( null !== $refused ) {
            return rest_ensure_response( $refused );
        }
        return $this->exec_read( [ $this, 'quote_checkout' ], $request );
    }

    /**
     * Pays a saved booking again with new details from the form: CheckoutService::retry().
     *
     * @param \WP_REST_Request $request `transactionInput`: payment_gateway, sessionId and the gateway's input.
     */
    public function retry_payment( \WP_REST_Request $request ): array {
        $input      = (array) ( ( (array) $request->get_json_params() )['transactionInput'] ?? [] );
        $gateway_id = $input['payment_gateway'] ?? null;
        $session_id = $input['sessionId'] ?? null;
        $gateway    = is_string( $gateway_id ) ? $this->payment_service->get_gateway( $gateway_id ) : null;
        if ( null === $gateway || ! $gateway->supports( PaymentGateway::FEATURE_RETRY ) || ! $this->payment_service->is_payment_gateway_enabled( $gateway_id ) ) {
            throw new WpErrorException( new \WP_Error( 'retry_not_supported', __( 'This payment method cannot be retried. Please check out again.', 'bookster' ), [ 'status' => 400 ] ) );
        }
        if ( ! is_string( $session_id ) || '' === $session_id ) {
            throw new WpErrorException( new \WP_Error( 'not_found', __( 'This payment was not found.', 'bookster' ), [ 'status' => 404 ] ) );
        }
        try {
            return $this->checkout_service->retry(
                $gateway,
                $session_id,
                $input,
                function ( PaymentResult $result ) use ( $gateway ) {
                    $this->charged = [ $gateway, $result ];
                }
            );
        } catch ( PaymentReversedException $ex ) {
            $this->forget_reversed( $ex );
            throw $ex;
        }
    }

    public function exec_retry_payment( \WP_REST_Request $request ) {
        // Every call counts: each one may charge a card.
        $refused = SessionThrottle::count_new_session();
        if ( null !== $refused ) {
            return rest_ensure_response( $refused );
        }
        $this->refund_failures = [];
        $this->charged         = null;
        $response              = $this->exec_write( [ $this, 'retry_payment' ], $request );
        $this->settle_charge( $response );
        return $response;
    }

    public function exec_check_booking_request( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'check_booking_request' ], $request );
    }
}
