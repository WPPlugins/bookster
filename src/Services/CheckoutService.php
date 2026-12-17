<?php
namespace Bookster\Services;

use Bookster\Features\Checkout\ChargeGuard;
use Bookster\Features\Checkout\CheckoutAmount;
use Bookster\Features\Checkout\PaymentReversedException;
use Bookster\Features\Checkout\PriceChangedException;
use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Features\Enums\PaymentStatusEnum;
use Bookster\Features\Enums\TransactionStatusEnum;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Errors\WpErrorException;
use Bookster\Features\Logger;
use Bookster\Features\Payment\Payable;
use Bookster\Features\Payment\PaymentGateway;
use Bookster\Features\Payment\PaymentResult;
use Bookster\Features\Record\RecordTypes;
use Bookster\Features\Utils\Decimal;
use Bookster\Features\Utils\RandomUtils;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\ServiceModel;
use Bookster\Models\TransactionModel;
use Bookster\Services\Payments\RefundService;

/**
 * The checkout's money side: prices a booking request, keeps the gateway session, records what a
 * gateway reports and applies it. Gateways never write transaction rows or booking amounts.
 *
 * @method static CheckoutService get_instance()
 */
class CheckoutService extends BaseService {
    use SingletonTrait;

    /** @var BookingRequestService */
    private $booking_request_service;
    /** @var TransactionsService */
    private $transactions_service;
    /** @var PaymentApplierService */
    private $payment_applier;
    /** @var SettingsService */
    private $settings_service;

    protected function __construct() {
        $this->booking_request_service = BookingRequestService::get_instance();
        $this->transactions_service    = TransactionsService::get_instance();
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
     * What a transaction paid for: its payable, or on an older row its order or booking.
     *
     * @param TransactionModel $transaction
     */
    public function payable_of( TransactionModel $transaction ): Payable {
        $ref = $transaction->payable_ref();
        if ( null === $ref ) {
            throw new NotFoundException( 'Payment is not linked to a booking', ObjectTypeEnum::TRANSACTION, (int) $transaction->transaction_id );
        }
        return RecordTypes::payable_of( $ref['type'], $ref['id'] );
    }

    /**
     * A webhook from a gateway's provider: finds the transaction and applies the payment once.
     * Run it inside a DB transaction (`exec_write`) so the bookings are locked.
     *
     * @param PaymentGateway   $gateway
     * @param \WP_REST_Request $request
     * @param bool             $refund_unknown False when the provider's events can belong to another site
     *                                         (a PayPal app shared between sites): one with no transaction here is dropped.
     * @return TransactionModel|null Null for an event core does not act on.
     */
    public function consume_event( PaymentGateway $gateway, \WP_REST_Request $request, bool $refund_unknown = true ): ?TransactionModel {
        $result = $gateway->parse_event( $request );
        return null === $result ? null : $this->apply_result( $gateway, $result, $refund_unknown );
    }

    /**
     * What the provider reported later (webhook, redirect back from the provider), applied once.
     * Run it inside a DB transaction so the bookings are locked.
     *
     * @param PaymentGateway $gateway
     * @param PaymentResult  $result         With `secret_id` set.
     * @param bool           $refund_unknown See consume_event().
     */
    public function apply_result( PaymentGateway $gateway, PaymentResult $result, bool $refund_unknown = true ): ?TransactionModel {
        // Locked: an event that arrives while the booking request still holds the session waits for
        // its COMMIT and then sees the booked payment, instead of skipping it for good.
        $transaction = null === $result->secret_id ? null : $this->find_by_secret( $gateway, $result->secret_id, null, true );
        if ( null === $transaction && ! $refund_unknown ) {
            return null;
        }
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
            try {
                $payable = $this->payable_of( $transaction );
            } catch ( NotFoundException $ex ) {
                // Staff deleted the booking while the payment was pending; the row stays as a record.
                $gateway->void_or_refund( $result );
                return $this->transactions_service->update(
                    (int) $transaction->transaction_id,
                    [
                        'transaction_status'  => TransactionStatusEnum::FAILED,
                        'transaction_message' => 'Refunded: its booking was deleted before the payment completed',
                    ]
                );
            }
            $this->apply( $transaction, $payable );
            return TransactionModel::find( (int) $transaction->transaction_id );
        }

        $was     = (string) $transaction->transaction_status;
        $status  = PaymentResult::FAILED === $result->status ? TransactionStatusEnum::FAILED : TransactionStatusEnum::PROCESSING;
        $updated = $this->transactions_service->update( (int) $transaction->transaction_id, [ 'transaction_status' => $status ] );
        $ref     = $updated->payable_ref();
        if ( TransactionStatusEnum::FAILED === $status && TransactionStatusEnum::PROCESSING === $was && null !== $ref ) {
            RecordTypes::failed( $ref['type'], $ref['id'], $updated );
        }
        return $updated;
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
     * Keeps a refund that failed, as a payment with no booking and its failed refund, for the failed
     * refunds list. Call after ROLLBACK, or it is lost with it.
     *
     * @param PaymentReversedException $ex
     */
    public function remember_refund_failure( PaymentReversedException $ex ) {
        try {
            RefundService::get_instance()->record_unbooked_failure(
                $ex->gateway_id(),
                $ex->result(),
                null === $ex->refund_error() ? '' : $ex->refund_error()->getMessage()
            );
        } catch ( \Throwable $record_ex ) {
            // The customer still gets the payment error; the log is what is left of the money.
            Logger::log_throwable(
                new \RuntimeException(
                    esc_html( sprintf( 'Refund failed and could not be recorded: %s %s via %s', $ex->result()->amount, (string) $ex->result()->reference, $ex->gateway_id() ) ),
                    0,
                    $record_ex
                )
            );
        }
    }

    /**
     * Charges a saved booking's failed or pending payment again, with new details from the form
     * (after a declined card or failed 3D Secure). The form's session id proves ownership: an
     * unknown id and another customer's booking get the same 404. Run it inside a DB transaction.
     *
     * @param PaymentGateway $gateway           One that supports FEATURE_RETRY.
     * @param string         $secret_id         The form's `sessionId`.
     * @param array          $transaction_input The gateway's input, e.g. Stripe's `confirmationToken`.
     * @param callable       $on_charged        Gets the result once money moved, before it is written: a failed COMMIT must give it back.
     * @return array{status: string, gateway: array}
     * @throws WpErrorException 404 `not_found`, 409 `already_paid` or `booking_closed`, 402 `payment_failed`.
     * @throws PaymentReversedException When the payment was taken but could not be written; it was given back.
     */
    public function retry( PaymentGateway $gateway, string $secret_id, array $transaction_input, callable $on_charged ): array {
        $transaction = $this->find_by_secret( $gateway, $secret_id, null, true );
        $bookings    = null === $transaction ? [] : $this->bookings_of( $transaction );
        if ( [] === $bookings ) {
            throw self::retry_error( 'not_found', __( 'This payment was not found.', 'bookster' ), 404 );
        }
        $paid = TransactionStatusEnum::SUCCEEDED === $transaction->transaction_status
            || [] !== array_filter( $bookings, fn( $b ) => PaymentStatusEnum::COMPLETE === $b['payment_status'] );
        if ( $paid ) {
            throw self::retry_error( 'already_paid', __( 'This booking is already paid.', 'bookster' ), 409 );
        }
        if ( ! in_array( $transaction->transaction_status, [ TransactionStatusEnum::PROCESSING, TransactionStatusEnum::FAILED ], true ) ) {
            throw self::retry_error( 'not_found', __( 'This payment was not found.', 'bookster' ), 404 );
        }
        if ( [] !== array_filter( $bookings, fn( $b ) => BookStatusEnum::CANCELED === $b['book_status'] ) ) {
            throw self::retry_error( 'booking_closed', __( 'This booking was canceled.', 'bookster' ), 409 );
        }

        // What the customer agreed at booking, not priced again.
        $minor  = Decimal::from_string( (string) $transaction->amount )->to_minor_units();
        $amount = new CheckoutAmount(
            [
                [
                    'total' => $minor,
                    'due'   => $minor,
                ],
            ],
            (int) $this->settings_service->get_public_data()['paymentSettings']['number_of_decimals'],
            (string) $bookings[0]['service_name']
        );
        // The provider's payment is renewed if it can't be used again (canceled after a failed write, or
        // still waiting on an abandoned 3D Secure); a later event for the old one has another reference and is refunded.
        $session     = $gateway->create_session( $amount, (string) $transaction->transaction_secret_id, $transaction );
        $transaction = $this->transactions_service->update(
            (int) $transaction->transaction_id,
            [
                'transaction_meta' => array_merge( (array) $transaction->transaction_meta, self::meta_of( $session ) ),
                'transaction_link' => $session->link ?? $transaction->transaction_link,
            ]
        );
        $result      = $gateway->charge( $amount, $transaction, $transaction_input );
        if ( null === $result || ! $result->holds_money() ) {
            throw self::retry_error( 'payment_failed', __( 'The payment did not go through. Please try again.', 'bookster' ), 402 );
        }
        $on_charged( $result );

        return ChargeGuard::run(
            $gateway,
            $result,
            function () use ( $gateway, $result, $transaction ) {
                $recorded = $this->record( $gateway, $result, $transaction, [] );
                if ( PaymentResult::SUCCEEDED === $result->status ) {
                    $this->apply( $recorded, $this->payable_of( $recorded ) );
                }
                return [
                    'status'  => PaymentResult::SUCCEEDED === $result->status ? PaymentResult::SUCCEEDED : PaymentResult::PENDING,
                    'gateway' => $result->client_data,
                ];
            }
        );
    }

    /**
     * The bookings a transaction pays for: its booking, or its order's.
     *
     * @param TransactionModel $transaction
     * @return array[] booking_id, book_status, payment_status, service_name.
     */
    private function bookings_of( TransactionModel $transaction ): array {
        global $wpdb;
        // Read into locals: DataModel has no __isset, so empty() on an attribute is always true.
        $order_id = (int) $transaction->order_id;
        $column   = $order_id > 0 ? 'order_id' : 'booking_id';
        $id       = $order_id > 0 ? $order_id : (int) $transaction->booking_id;
        if ( 0 === $id ) {
            return [];
        }
        $bookings     = BookingModel::get_tablename();
        $appointments = AppointmentModel::get_tablename();
        $services     = ServiceModel::get_tablename();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT b.booking_id, b.book_status, b.payment_status, s.name AS service_name FROM $bookings b JOIN $appointments a ON a.appointment_id = b.appointment_id LEFT JOIN $services s ON s.service_id = a.service_id WHERE b.$column = %d ORDER BY b.booking_id FOR UPDATE", $id ), ARRAY_A );
        $this->validate_wpdb_query( 'Finding Bookings' );
        return $rows;
    }

    private static function retry_error( string $code, string $message, int $status ): WpErrorException {
        return new WpErrorException( new \WP_Error( $code, $message, [ 'status' => $status ] ) );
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
        // MariaDB 11.6+ (innodb_snapshot_isolation): a request that waited on this lock while another
        // one paid or booked this payment is refused, not shown the new row.
        if ( $lock && false !== strpos( (string) $wpdb->last_error, 'Record has changed since last read' ) ) {
            throw new WpErrorException(
                new \WP_Error( 'payment_changed', __( 'This payment just changed. Please refresh to see whether it went through.', 'bookster' ), [ 'status' => 409 ] )
            );
        }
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
