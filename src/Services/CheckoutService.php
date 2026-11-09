<?php
namespace Bookster\Services;

use Bookster\Features\Checkout\CheckoutAmount;
use Bookster\Features\Checkout\PaymentReversedException;
use Bookster\Features\Checkout\PriceChangedException;
use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Features\Enums\TransactionStatusEnum;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Errors\WpErrorException;
use Bookster\Features\Payment\BookingPayable;
use Bookster\Features\Payment\OrderPayable;
use Bookster\Features\Payment\Payable;
use Bookster\Features\Payment\PaymentGateway;
use Bookster\Features\Payment\PaymentResult;
use Bookster\Features\Utils\Decimal;
use Bookster\Features\Utils\RandomUtils;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\TransactionModel;

/**
 * The checkout's money side: prices a booking request, keeps the gateway session, records what a
 * gateway reports and applies it. Gateways never write transaction rows or booking amounts.
 *
 * @method static CheckoutService get_instance()
 */
class CheckoutService extends BaseService {
    use SingletonTrait;

    /** Refunds that failed after a booking failed; listed in an admin notice until cleared. */
    public const REFUND_FAILURES_OPTION = 'bookster_refund_failures';

    /** @var BookingRequestService */
    private $booking_request_service;
    /** @var TransactionsService */
    private $transactions_service;
    /** @var BookingsService */
    private $bookings_service;
    /** @var OrdersService */
    private $orders_service;
    /** @var PaymentApplierService */
    private $payment_applier;
    /** @var SettingsService */
    private $settings_service;

    protected function __construct() {
        $this->booking_request_service = BookingRequestService::get_instance();
        $this->transactions_service    = TransactionsService::get_instance();
        $this->bookings_service        = BookingsService::get_instance();
        $this->orders_service          = OrdersService::get_instance();
        $this->payment_applier         = PaymentApplierService::get_instance();
        $this->settings_service        = SettingsService::get_instance();
    }

    /**
     * Total and amount due now of prepared booking requests, one per date. The only price the
     * checkout charges; amounts from the client are never used.
     *
     * @param array[] $inputs Prepared booking requests.
     */
    public function price( array $inputs ): CheckoutAmount {
        $lines   = array_map(
            function ( $input ) {
                return [
                    'total' => Decimal::from_string( (string) $input['bookingInput']['total_amount'] )->to_minor_units(),
                    'due'   => $this->booking_request_service->calculate_deposit_amount( $input )->to_minor_units(),
                ];
            },
            $inputs
        );
        $service = $inputs[0]['apptInput']['service'] ?? null;
        $amount  = new CheckoutAmount(
            $lines,
            (int) $this->settings_service->get_public_data()['paymentSettings']['number_of_decimals'],
            null === $service ? '' : (string) $service->name
        );

        /**
         * The checkout's amount, e.g. a series that pays only its first date now (`with_due()`).
         *
         * @param CheckoutAmount $amount
         * @param array[]        $inputs Prepared booking requests, one per date.
         */
        $filtered = apply_filters( 'bookster_checkout_amount', $amount, $inputs );
        return $filtered instanceof CheckoutAmount ? $filtered : $amount;
    }

    /**
     * Opens the payment the customer approves in the form, or updates this form's earlier one.
     *
     * @param PaymentGateway $gateway
     * @param CheckoutAmount $amount
     * @param string|null    $session_id The form's earlier `sessionId`.
     * @return array{sessionId: string, amount: string, total: string, gateway: array}
     */
    public function open_session( PaymentGateway $gateway, CheckoutAmount $amount, ?string $session_id ): array {
        // Locked: a booking that is charging this session right now must not see it reopened.
        $previous = null === $session_id ? null : $this->find_session( $gateway, $session_id, true );
        $secret   = null === $previous ? RandomUtils::gen_unique_id() : (string) $previous->transaction_secret_id;
        $result   = $gateway->create_session( $amount, $secret, $previous );

        $attributes = [
            'transaction_secret_id' => $secret,
            'payment_gateway'       => $gateway->id(),
            'amount'                => $amount->due(),
            'transaction_status'    => TransactionStatusEnum::CREATED,
            'transaction_message'   => 'Paid via ' . $gateway->label(),
            'transaction_link'      => $result->link,
            'transaction_meta'      => self::meta_of( $result ),
        ];
        if ( null === $previous ) {
            $this->transactions_service->insert( $attributes );
        } else {
            $this->transactions_service->update( (int) $previous->transaction_id, $attributes );
        }

        return [
            'sessionId' => $secret,
            'amount'    => $amount->due(),
            'total'     => $amount->total(),
            'gateway'   => $result->client_data,
        ];
    }

    /**
     * The session a booking request pays with, locked so a second request can't use it too.
     *
     * @param PaymentGateway $gateway
     * @param array          $transaction_input The request's `transactionInput`.
     * @param CheckoutAmount $amount            Priced again for this request.
     * @return TransactionModel|null Null for a gateway without sessions (pay later, free).
     * @throws InvalidArgumentException When the request has no session.
     * @throws WpErrorException         409 `session_expired` when the session was used or expired.
     * @throws PriceChangedException    When the amount due is not what the customer approved.
     */
    public function require_session( PaymentGateway $gateway, array $transaction_input, CheckoutAmount $amount ): ?TransactionModel {
        // A form that opened a pay-now session and then switched to pay later still sends its id.
        if ( ! $gateway->supports( PaymentGateway::FEATURE_SESSION ) ) {
            return null;
        }
        $session_id = $transaction_input['sessionId'] ?? null;
        if ( ! is_string( $session_id ) || '' === $session_id ) {
            throw new InvalidArgumentException( 'A checkout session is required for this payment method.' );
        }

        $session = $this->find_session( $gateway, $session_id, true );
        if ( null === $session ) {
            // 409 so the form opens a new session instead of showing a dead end.
            throw new WpErrorException(
                new \WP_Error( 'session_expired', __( 'This payment was already used or has expired. Please check out again.', 'bookster' ), [ 'status' => 409 ] )
            );
        }
        $approved = Decimal::from_string( (string) $session->amount );
        if ( $approved->to_minor_units() !== $amount->due_minor() ) {
            throw new PriceChangedException( $approved->to_string(), $amount->due() );
        }
        return $session;
    }

    /**
     * Writes what the charge reported, linked to what it paid for. A succeeded charge is then
     * applied with `apply()`; a pending one waits for the gateway's event.
     *
     * @param PaymentGateway        $gateway
     * @param PaymentResult|null    $result  What `charge()` returned; null writes nothing.
     * @param TransactionModel|null $session
     * @param array                 $links   appointment_id, customer_id, and booking_id or order_id.
     */
    public function record( PaymentGateway $gateway, ?PaymentResult $result, ?TransactionModel $session, array $links ): ?TransactionModel {
        if ( null === $result ) {
            return null;
        }
        if ( ! $result->holds_money() ) {
            throw new InvalidArgumentException( esc_html__( 'The payment did not go through. Please try again.', 'bookster' ) );
        }

        $attributes = array_merge(
            $links,
            [
                'payment_gateway'     => $gateway->id(),
                'amount'              => $result->amount,
                // apply() marks it succeeded; a pending payment stays processing until its event.
                'transaction_status'  => TransactionStatusEnum::PROCESSING,
                'transaction_message' => 'Paid via ' . $gateway->label(),
                'transaction_link'    => $result->link ?? ( null === $session ? null : $session->transaction_link ),
                'transaction_meta'    => array_merge( null === $session ? [] : (array) $session->transaction_meta, self::meta_of( $result ) ),
            ]
        );
        if ( null === $session ) {
            $attributes['transaction_secret_id'] = RandomUtils::gen_unique_id();
            return $this->transactions_service->insert( $attributes );
        }
        return $this->transactions_service->update( (int) $session->transaction_id, $attributes );
    }

    /**
     * @param TransactionModel $transaction
     * @param Payable          $payable
     * @return array PaymentApplierService::apply() changes.
     */
    public function apply( TransactionModel $transaction, Payable $payable ): array {
        return $this->payment_applier->apply( $transaction, $payable );
    }

    /**
     * What a transaction paid for: its order, or its booking.
     *
     * @param TransactionModel $transaction
     */
    public function payable_of( TransactionModel $transaction ): Payable {
        // Read into locals: DataModel has no __isset, so empty() on an attribute is always true.
        $order_id   = (int) $transaction->order_id;
        $booking_id = (int) $transaction->booking_id;
        if ( $order_id > 0 ) {
            return new OrderPayable( $this->orders_service->get_order( $order_id ), $this->orders_service->get_bookings( $order_id ) );
        }
        if ( $booking_id > 0 ) {
            return new BookingPayable( $this->bookings_service->get_booking( $booking_id ) );
        }
        throw new NotFoundException( 'Payment is not linked to a booking', ObjectTypeEnum::TRANSACTION, (int) $transaction->transaction_id );
    }

    /**
     * A webhook from a gateway's provider: finds the transaction and applies the payment once.
     * Run it inside a DB transaction (`exec_write`) so the bookings are locked.
     *
     * @param PaymentGateway   $gateway
     * @param \WP_REST_Request $request
     * @return TransactionModel|null Null for an event core does not act on.
     */
    public function consume_event( PaymentGateway $gateway, \WP_REST_Request $request ): ?TransactionModel {
        $result = $gateway->parse_event( $request );
        return null === $result ? null : $this->apply_result( $gateway, $result );
    }

    /**
     * What the provider reported later (webhook, redirect back from the provider), applied once.
     * Run it inside a DB transaction so the bookings are locked.
     *
     * @param PaymentGateway $gateway
     * @param PaymentResult  $result With `secret_id` set.
     */
    public function apply_result( PaymentGateway $gateway, PaymentResult $result ): ?TransactionModel {
        // Locked: an event that arrives while the booking request still holds the session waits for
        // its COMMIT and then sees the booked payment, instead of skipping it for good.
        $transaction = null === $result->secret_id ? null : $this->find_by_secret( $gateway, $result->secret_id, null, true );
        // A payment nothing was booked with: no session (cleaned up), a session still open (paid with the
        // client secret alone), or an earlier payment of a reopened session. Refunded, not kept; a failed
        // refund throws so the provider sends the event again. A declined card must not end the session;
        // the customer may try another.
        $reference = null === $transaction ? null : ( $transaction->transaction_meta->reference ?? null );
        $unbooked  = null === $transaction
            || TransactionStatusEnum::CREATED === $transaction->transaction_status
            || ( null !== $result->reference && null !== $reference && $reference !== $result->reference );
        if ( $unbooked ) {
            if ( PaymentResult::SUCCEEDED === $result->status ) {
                $gateway->void_or_refund( $result );
            }
            return $transaction;
        }
        if ( TransactionStatusEnum::SUCCEEDED === $transaction->transaction_status ) {
            return $transaction;
        }

        if ( PaymentResult::SUCCEEDED === $result->status ) {
            // The amount the provider took, not the one asked for.
            $transaction = $this->transactions_service->update( (int) $transaction->transaction_id, [ 'amount' => $result->amount ] );
            $this->apply( $transaction, $this->payable_of( $transaction ) );
            return TransactionModel::find( (int) $transaction->transaction_id );
        }

        $status = PaymentResult::FAILED === $result->status ? TransactionStatusEnum::FAILED : TransactionStatusEnum::PROCESSING;
        return $this->transactions_service->update( (int) $transaction->transaction_id, [ 'transaction_status' => $status ] );
    }

    /**
     * Runs apply_result() in its own DB transaction, for a provider callback outside the REST routes
     * (e.g. the redirect back from a payment page).
     *
     * @param PaymentGateway $gateway
     * @param PaymentResult  $result
     */
    public function apply_result_in_transaction( PaymentGateway $gateway, PaymentResult $result ): ?TransactionModel {
        global $wpdb;
        $wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB
        try {
            $transaction = $this->apply_result( $gateway, $result );
            if ( false === $wpdb->query( 'COMMIT' ) ) { // phpcs:ignore WordPress.DB
                throw new \Exception( esc_html( 'Error Saving Data: ' . $wpdb->last_error ) );
            }
            return $transaction;
        } catch ( \Throwable $ex ) {
            $wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB
            throw $ex;
        }
    }

    /**
     * Keeps a refund that failed for the admin notice. Call after ROLLBACK, or it is lost with it.
     *
     * @param PaymentReversedException $ex
     */
    public function remember_refund_failure( PaymentReversedException $ex ) {
        $failures   = $this->get_refund_failures();
        $failures[] = [
            'gateway'   => $ex->gateway_id(),
            'reference' => $ex->result()->reference,
            'amount'    => $ex->result()->amount,
            'at'        => current_time( 'mysql' ),
        ];
        update_option( self::REFUND_FAILURES_OPTION, array_slice( $failures, -20 ), false );
    }

    /** @return array<int, array{gateway: string, reference: ?string, amount: string, at: string}> */
    public function get_refund_failures(): array {
        $failures = get_option( self::REFUND_FAILURES_OPTION, [] );
        return is_array( $failures ) ? $failures : [];
    }

    public function clear_refund_failures() {
        delete_option( self::REFUND_FAILURES_OPTION );
    }

    /**
     * Whether this id is a checkout session still open, of any gateway.
     *
     * @param string $session_id Secret id.
     */
    public function is_open_session( string $session_id ): bool {
        global $wpdb;
        $table = TransactionModel::get_tablename();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $id = $wpdb->get_var( $wpdb->prepare( "SELECT transaction_id FROM $table WHERE transaction_secret_id = %s AND transaction_status = %s", $session_id, TransactionStatusEnum::CREATED ) );
        return null !== $id;
    }

    /**
     * A session still waiting for its charge.
     *
     * @param PaymentGateway $gateway
     * @param string         $session_id Secret id.
     * @param bool           $lock       SELECT … FOR UPDATE, inside a DB transaction.
     */
    private function find_session( PaymentGateway $gateway, string $session_id, bool $lock = false ): ?TransactionModel {
        return $this->find_by_secret( $gateway, $session_id, TransactionStatusEnum::CREATED, $lock );
    }

    /**
     * @param PaymentGateway $gateway
     * @param string         $secret_id
     * @param string|null    $status    Only a transaction in this status.
     * @param bool           $lock      SELECT … FOR UPDATE, inside a DB transaction.
     */
    private function find_by_secret( PaymentGateway $gateway, string $secret_id, ?string $status, bool $lock ): ?TransactionModel {
        global $wpdb;
        $table = TransactionModel::get_tablename();
        $sql   = "SELECT transaction_id FROM $table WHERE transaction_secret_id = %s AND payment_gateway = %s";
        $args  = [ $secret_id, $gateway->id() ];
        if ( null !== $status ) {
            $sql   .= ' AND transaction_status = %s';
            $args[] = $status;
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $id = $wpdb->get_var( $wpdb->prepare( $sql . ( $lock ? ' FOR UPDATE' : '' ), $args ) );
        $this->validate_wpdb_query( 'Finding Transaction' );
        return null === $id ? null : TransactionModel::find( (int) $id );
    }

    /**
     * What a transaction keeps of a result: the gateway's meta, and the payment reference that
     * apply_result() matches events against.
     *
     * @param PaymentResult $result
     */
    private static function meta_of( PaymentResult $result ): array {
        return null === $result->reference ? $result->meta : array_merge( $result->meta, [ 'reference' => $result->reference ] );
    }
}
