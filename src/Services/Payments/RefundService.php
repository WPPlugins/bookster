<?php
namespace Bookster\Services\Payments;

use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Enums\TransactionStatusEnum;
use Bookster\Features\Enums\TransactionTypeEnum;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Payment\Payable;
use Bookster\Features\Payment\PaymentGateway;
use Bookster\Features\Payment\PaymentResult;
use Bookster\Features\Payment\RefundEvent;
use Bookster\Features\Payment\RefundableGateway;
use Bookster\Features\Utils\DbTransaction;
use Bookster\Features\Utils\Decimal;
use Bookster\Features\Logger;
use Bookster\Features\Notice\TriggerCatalog;
use Bookster\Features\Record\RecordTypes;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\BookingModel;
use Bookster\Models\CustomerModel;
use Bookster\Models\TransactionLineModel;
use Bookster\Models\TransactionModel;
use Bookster\Services\BaseService;
use Bookster\Services\PaymentApplierService;
use Bookster\Services\PaymentService;
use Bookster\Services\RecordRefsService;
use Bookster\Services\TransactionsService;
use Bookster\Services\TriggerService;

/**
 * The one way money goes back: the refund dialog, Orders bulk cancel and package revoke all call
 * `refund()`; gateway events and the pending re-check call `settle()` and `record_outside()`.
 *
 * A refund is two DB transactions with the gateway call between them, so no lock is held while the
 * provider answers:
 *  1. Lock the payment row, check the caps, insert the refund row: `processing`, negative amount,
 *     `parent_id` = the payment, `transaction_secret_id` = the idempotency key, the split in
 *     `transaction_meta.split`.
 *  2. `RefundableGateway::refund()` with that key.
 *  3. Lock the payment row again. Succeeded: lines through the applier, row `succeeded`. Pending: lines
 *     through the applier, row stays `processing` with `transaction_meta.gateway_status` = `pending`.
 *     Failed: no lines, row `failed`.
 *
 * A crash between 1 and 3 leaves a `processing` row with no `gateway_status`: it still counts against
 * what is left, and `retry()` asks `find_refund()` before resending it with the same key.
 *
 * Steps 1 and 3 each run in one DB transaction that marks the trigger batch and discards it on
 * rollback, so a rolled-back step sends no notice. Callers are never inside a DB transaction: the gateway
 * call must not hold one open. Step 3 moves the row out of `processing` with one
 * conditional UPDATE before writing lines, so two answers for one refund (the reply and a webhook)
 * apply once, and a `failed` row is never applied. A `payment-manual` payment moves no money,
 * and neither does a refund staff made outside Bookster (`$outside`): either is recorded as succeeded at once. A refund never changes a booking's status.
 *
 * @method static RefundService get_instance()
 */
class RefundService extends BaseService {
    use SingletonTrait;

    /** `transaction_meta.gateway_status` of a refund the provider accepted and confirms later. */
    const GATEWAY_PENDING = 'pending';
    /** `transaction_meta` flag on a failed refund staff dealt with outside Bookster. */
    const HANDLED = 'handled';

    /** @var PaymentApplierService */
    private $applier;
    /** @var TransactionsService */
    private $transactions;

    protected function __construct() {
        $this->applier      = PaymentApplierService::get_instance();
        $this->transactions = TransactionsService::get_instance();
    }

    /**
     * @param int                $payment_id A succeeded payment row.
     * @param array<int, string> $amounts    Decimal strings by booking_id, each more than 0.
     * @param string             $reason     Shown in the Payment section; may be empty.
     * @param bool               $notify     Send the customer the "Refund issued" notice.
     * @param string             $key        Idempotency key from the caller. The same key on this payment with the same
     *                                       split returns that refund and nothing moves; with another payment or split it is refused.
     * @param array              $actor      trigger_by, kept in the row's meta.
     * @param bool               $outside    Staff already gave the money back another way: nothing is sent to the
     *                                       gateway, so a gateway that can't refund is allowed. Recorded as succeeded at once.
     * @return TransactionModel The refund row, after step 3.
     * @throws InvalidArgumentException Nothing is written when: the payment isn't a succeeded payment, its
     *         gateway can't refund, a booking isn't on it, or an amount passes the booking's cap (its lines
     *         from this payment, or its `paid_amount` for a payment from before the ledger) or the
     *         payment's (amount − refunds succeeded or processing). An error from the gateway call
     *         passes through, and the row stays `processing` for Retry.
     */
    public function refund( int $payment_id, array $amounts, string $reason, bool $notify, string $key, array $actor, bool $outside = false ): TransactionModel {
        $split = self::split_of( $amounts );
        // Less left on the payment can take its failed refunds off the list.
        delete_transient( self::FAILED_COUNT );
        if ( '' === trim( $key ) ) {
            throw new InvalidArgumentException( 'A refund needs an idempotency key.' );
        }
        $sent = DbTransaction::run(
            function () use ( $payment_id, $split, $reason, $notify, $key, $actor, $outside ) {
                $payment  = $this->lock_payment( $payment_id );
                $outside  = $outside && PaymentGatewayEnum::MANUAL !== (string) $payment->payment_gateway;
                $existing = $this->find_by_key( $key );
                if ( null !== $existing ) {
                    $meta = self::meta_of( $existing );
                    // A key sent through the gateway and then as outside (or back) is two refunds, not one.
                    if ( (int) $existing->parent_id !== $payment_id || $meta['split'] != $split || ! empty( $meta['outside'] ) !== $outside ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- key order may differ.
                        throw new InvalidArgumentException( 'This refund key was already used for another refund.' );
                    }
                    return [ 'row' => $existing ];
                }
                $gateway = $outside ? $this->outside_gateway_of( $payment ) : $this->gateway_of( $payment );
                $this->check_caps( $payment, $split );
                $meta = [
                    'notify'     => $notify,
                    'trigger_by' => $actor['trigger_by'] ?? null,
                    'user_id'    => get_current_user_id(),
                ];
                if ( $outside ) {
                    $meta['outside'] = true;
                }
                $row = $this->insert_refund( $payment, $split, $reason, $key, $meta );
                if ( null === $gateway ) {
                    $this->applier->apply_refund( $row, $split );
                    $this->record_issued( (int) $row->transaction_id );
                    return [ 'row' => $row ];
                }
                return [
                    'row'     => $row,
                    'gateway' => $gateway,
                    'payment' => $payment,
                ];
            }
        );
        if ( ! isset( $sent['gateway'] ) ) {
            // Again after COMMIT: a list read meanwhile cached the count from before.
            delete_transient( self::FAILED_COUNT );
            return TransactionModel::find( (int) $sent['row']->transaction_id );
        }
        $result = $this->send( $sent['gateway'], $sent['payment'], Decimal::from_minor_units( array_sum( $split ) )->to_string(), $key );
        return $this->answer( (int) $sent['row']->transaction_id, $result );
    }

    /**
     * `refund()` for a payment with no bookings, such as a package purchase: the amount is checked against
     * the payment only, and the refund row has no lines.
     *
     * @param int    $payment_id A succeeded payment whose payable isn't a booking or order.
     * @param string $amount     Decimal string, more than 0.
     * @param string $reason
     * @param bool   $notify
     * @param string $key        As in `refund()`: the same key on this payment and amount returns that refund.
     * @param array  $actor
     * @throws InvalidArgumentException As `refund()` does, and for a payment with bookings.
     */
    public function refund_unbooked( int $payment_id, string $amount, string $reason, bool $notify, string $key, array $actor ): TransactionModel {
        $minor = is_numeric( $amount ) ? Decimal::from_string( $amount )->to_minor_units() : 0;
        if ( $minor <= 0 ) {
            throw new InvalidArgumentException( esc_html__( 'Choose an amount to refund.', 'bookster' ) );
        }
        if ( '' === trim( $key ) ) {
            throw new InvalidArgumentException( 'A refund needs an idempotency key.' );
        }
        $sent = DbTransaction::run(
            function () use ( $payment_id, $minor, $reason, $notify, $key, $actor ) {
                $payment = $this->lock_payment( $payment_id );
                if ( ! PaymentApplierService::is_unbooked( $payment ) ) {
                    throw new InvalidArgumentException( 'This payment has bookings: refund it by booking.' );
                }
                $existing = $this->find_by_key( $key );
                if ( null !== $existing ) {
                    if ( (int) $existing->parent_id !== $payment_id || -$minor !== Decimal::from_string( (string) $existing->amount )->to_minor_units() ) {
                        throw new InvalidArgumentException( 'This refund key was already used for another refund.' );
                    }
                    return [ 'row' => $existing ];
                }
                $gateway = $this->gateway_of( $payment );
                if ( $minor > $this->caps( $payment )['payment'] ) {
                    throw new InvalidArgumentException( esc_html__( 'A refund can’t be more than what is left of the payment.', 'bookster' ) );
                }
                $row = $this->insert_refund(
                    $payment,
                    [],
                    $reason,
                    $key,
                    [
                        'notify'     => $notify,
                        'trigger_by' => $actor['trigger_by'] ?? null,
                        'user_id'    => get_current_user_id(),
                    ],
                    $minor
                );
                if ( null === $gateway ) {
                    $this->applier->apply_refund( $row, [] );
                    return [ 'row' => $row ];
                }
                return [
                    'row'     => $row,
                    'gateway' => $gateway,
                    'payment' => $payment,
                ];
            }
        );
        if ( ! isset( $sent['gateway'] ) ) {
            return TransactionModel::find( (int) $sent['row']->transaction_id );
        }
        $result = $this->send( $sent['gateway'], $sent['payment'], Decimal::from_minor_units( $minor )->to_string(), $key );
        return $this->answer( (int) $sent['row']->transaction_id, $result );
    }

    /**
     * Tries a refund again. A `processing` row with no gateway answer takes the provider's refund for its
     * key (`find_refund()`) if there is one, else is resent with that key; a pending row asks the provider
     * for its status; a failed row gets a new refund row with a new key, for the same split, under
     * today's caps, and leaves the failed list.
     *
     * @param int   $refund_id
     * @param array $actor
     * @return TransactionModel The row that was sent.
     */
    public function retry( int $refund_id, array $actor ): TransactionModel {
        $row  = $this->find_refund_row( $refund_id );
        $meta = self::meta_of( $row );
        if ( TransactionStatusEnum::FAILED === $row->transaction_status ) {
            return $this->retry_failed( $row, $actor );
        }
        if ( ! self::is_open( $row ) ) {
            throw new InvalidArgumentException( esc_html__( 'This refund is already done.', 'bookster' ) );
        }
        $payment = TransactionModel::find( (int) $row->parent_id );
        $gateway = $payment ? $this->gateway_of( $payment ) : null;
        if ( null === $gateway ) {
            throw new InvalidArgumentException( esc_html__( 'This refund can’t be sent again from Bookster.', 'bookster' ) );
        }
        if ( self::GATEWAY_PENDING === ( $meta['gateway_status'] ?? null ) ) {
            return $this->answer( $refund_id, $gateway->refund_status( (string) ( $meta['reference'] ?? '' ) ) );
        }
        $key    = (string) $row->transaction_secret_id;
        $result = $gateway->find_refund( $payment, $key )
            ?? $this->send( $gateway, $payment, Decimal::from_minor_units( - Decimal::from_string( (string) $row->amount )->to_minor_units() )->to_string(), $key );
        return $this->answer( $refund_id, $result );
    }

    /**
     * A failed refund sent again as a new row, once however often Retry is clicked.
     *
     * @param TransactionModel $row
     * @param array            $actor
     */
    private function retry_failed( TransactionModel $row, array $actor ): TransactionModel {
        $failed_id = (int) $row->transaction_id;
        $meta      = self::meta_of( $row );
        if ( ! empty( $meta[ self::HANDLED ] ) ) {
            throw new InvalidArgumentException( esc_html__( 'This refund was marked handled.', 'bookster' ) );
        }
        // Once retried, Retry again returns that first try (its key), whatever it left on the payment.
        $payment = empty( $meta['retried_by'] ) ? TransactionModel::find( (int) $row->parent_id ) : null;
        if ( $payment && self::is_spent( $row, $this->caps( $payment ) ) ) {
            throw new InvalidArgumentException( esc_html__( 'This payment has too little left to send this refund again.', 'bookster' ) );
        }
        $amounts = array_map(
            function ( $minor ) {
                return Decimal::from_minor_units( (int) $minor )->to_string();
            },
            (array) ( $meta['split'] ?? [] )
        );
        if ( empty( $meta['split'] ) ) {
            if ( '' !== (string) $row->payable_type && ! PaymentApplierService::is_unbooked( $row ) ) {
                // A refund recorded without lines (made outside Bookster before the ledger): sending it
                // again would move money no booking shows. A package purchase has no bookings to show it.
                throw new InvalidArgumentException( esc_html__( 'This refund can’t be sent again from Bookster.', 'bookster' ) );
            }
            $next = $this->resend_unbooked( $row, $actor );
            $this->update_meta( $failed_id, [ 'retried_by' => (int) $next->transaction_id ] );
            return $next;
        }
        // One key per failed row: a second Retry of it returns the first one's refund.
        $next = $this->refund( (int) $row->parent_id, $amounts, (string) $row->transaction_message, ! empty( $meta['notify'] ), 'bookster-retry-' . $failed_id, $actor );
        $this->update_meta( $failed_id, [ 'retried_by' => (int) $next->transaction_id ] );
        return $next;
    }

    /**
     * Takes a failed refund off the failed list: staff refunded it outside Bookster, or decided not to.
     *
     * @param int $refund_id
     */
    public function mark_handled( int $refund_id ): void {
        $row = $this->find_refund_row( $refund_id );
        if ( TransactionStatusEnum::FAILED !== $row->transaction_status ) {
            throw new InvalidArgumentException( esc_html__( 'Only a failed refund can be marked handled.', 'bookster' ) );
        }
        $this->update_meta( $refund_id, [ self::HANDLED => true ] );
    }

    /**
     * What can still be refunded from a payment.
     *
     * @param int $payment_id
     * @return array{payment: int, bookings: array<int, int>} Minor units.
     */
    public function left( int $payment_id ): array {
        $payment = TransactionModel::find( $payment_id );
        if ( ! $payment ) {
            throw new NotFoundException( 'Payment Not Found', ObjectTypeEnum::TRANSACTION, $payment_id );
        }
        return $this->caps( $payment );
    }

    /**
     * The provider's later answer on a refund row: from a webhook, or `refund_status()`. Succeeded sets the
     * row succeeded. Failed takes back the row's lines through `PaymentApplierService::fail_refund()`
     * under the payment row lock, so the bookings' paid amounts go back up. An answer the row already
     * has changes nothing.
     *
     * @param TransactionModel $refund
     * @param PaymentResult    $result
     */
    public function settle( TransactionModel $refund, PaymentResult $result ): void {
        $this->answer( (int) $refund->transaction_id, $result );
    }

    /**
     * A refund the provider reports that Bookster didn't start: made in the gateway's dashboard, or a lost
     * dispute. Written as a succeeded refund row with lines, split from the last booking back, up to what
     * is left on the payment. A reference already recorded changes nothing.
     *
     * @param TransactionModel $payment
     * @param PaymentResult    $result  `reference` is the provider's refund or dispute id; `amount` is positive;
     *                                  `secret_id` is the refund key the provider kept, when Bookster started it.
     * @param string           $reason  e.g. "Refunded in Stripe", "Chargeback".
     * @return TransactionModel|null Null when the reference was already recorded, or nothing is left.
     */
    public function record_outside( TransactionModel $payment, PaymentResult $result, string $reason ): ?TransactionModel {
        $reference = (string) $result->reference;
        if ( '' === $reference ) {
            throw new InvalidArgumentException( 'An outside refund needs the provider\'s reference.' );
        }
        delete_transient( self::FAILED_COUNT );
        return DbTransaction::run(
            function () use ( $payment, $result, $reason, $reference ) {
                $payment = $this->lock_payment( (int) $payment->transaction_id );
                if ( null !== $this->own_refund( $payment, $result ) ) {
                    return null;
                }
                $amount = abs( Decimal::from_string( (string) $result->amount )->to_minor_units() );
                $meta   = [
                    'reference' => $reference,
                    'outside'   => true,
                    'notify'    => false,
                ];
                if ( ! TransactionLineModel::ready() ) {
                    // The money left; with no ledger yet it is kept as a row the bookings don't take.
                    $row = $this->insert_refund( $payment, [], $reason, $reference, $meta + [ 'not_applied' => 'The Bookster database update has not finished.' ], $amount );
                    $this->transactions->update( (int) $row->transaction_id, [ 'transaction_status' => TransactionStatusEnum::SUCCEEDED ] );
                    return TransactionModel::find( (int) $row->transaction_id );
                }
                $caps   = $this->caps( $payment );
                $remain = min( $amount, $caps['payment'] );
                if ( PaymentApplierService::is_unbooked( $payment ) ) {
                    if ( $remain <= 0 ) {
                        return null;
                    }
                    $row = $this->insert_refund( $payment, [], $reason, $reference, $meta, $remain );
                    $this->applier->apply_refund( $row, [] );
                    return TransactionModel::find( (int) $row->transaction_id );
                }
                $split = [];
                $ids   = array_keys( $caps['bookings'] );
                rsort( $ids );
                foreach ( $ids as $id ) {
                    $take = min( $caps['bookings'][ $id ], $remain );
                    if ( $take > 0 ) {
                        $split[ $id ] = $take;
                        $remain      -= $take;
                    }
                }
                if ( empty( $split ) ) {
                    return null;
                }
                ksort( $split );
                $row    = $this->insert_refund( $payment, $split, $reason, $reference, $meta );
                $answer = [];
                if ( ! $this->lines_for( $row, $split, false, $answer ) ) {
                    $this->transactions->update( (int) $row->transaction_id, [ 'transaction_status' => TransactionStatusEnum::SUCCEEDED ] );
                    $this->update_meta( (int) $row->transaction_id, $answer );
                }
                $this->record_issued( (int) $row->transaction_id );
                return TransactionModel::find( (int) $row->transaction_id );
            }
        );
    }

    /**
     * A webhook about refunds of one payment. A refund Bookster started (matched by its key or the
     * provider's id) takes the provider's answer; any other succeeded refund or lost dispute is recorded
     * as made outside Bookster. An event for a payment that isn't here is dropped, with nothing written.
     * Run outside any DB transaction.
     *
     * @param PaymentGateway $gateway The gateway whose webhook it came through.
     * @param RefundEvent    $event
     * @return int How many results were applied: an answer to an open refund, or a new outside refund.
     */
    public function consume_event( PaymentGateway $gateway, RefundEvent $event ): int {
        $payments = TransactionModel::where(
            [
                'transaction_secret_id' => $event->payment_secret_id,
                'payment_gateway'       => $gateway->id(),
                'transaction_status'    => TransactionStatusEnum::SUCCEEDED,
            ]
        );
        $payment  = null;
        foreach ( $payments as $row ) {
            if ( in_array( (string) $row->transaction_type, [ '', TransactionTypeEnum::PAYMENT ], true ) ) {
                $payment = $row;
            }
        }
        if ( null === $payment ) {
            return 0;
        }
        $changed = 0;
        foreach ( $event->results as $result ) {
            $own = $this->own_refund( $payment, $result );
            if ( null !== $own ) {
                $reversed = TransactionStatusEnum::SUCCEEDED === $own->transaction_status && PaymentResult::FAILED === $result->status;
                if ( self::is_open( $own ) || $reversed ) {
                    $this->answer( (int) $own->transaction_id, $result );
                    ++$changed;
                }
                continue;
            }
            if ( PaymentResult::SUCCEEDED === $result->status && null !== $this->record_outside( $payment, $result, $event->reason ) ) {
                ++$changed;
            }
        }
        return $changed;
    }

    /**
     * The refund row of this payment a provider's result is about: by the refund key the provider kept, or
     * by the provider's id once an answer saved it.
     *
     * @param TransactionModel $payment
     * @param PaymentResult    $result
     */
    private function own_refund( TransactionModel $payment, PaymentResult $result ): ?TransactionModel {
        foreach ( $this->refund_rows( (int) $payment->transaction_id ) as $row ) {
            $secret = (string) $row->transaction_secret_id;
            if ( ( null !== $result->secret_id && $result->secret_id === $secret )
                || ( null !== $result->reference && ( $result->reference === $secret || $result->reference === ( self::meta_of( $row )['reference'] ?? null ) ) ) ) {
                return $row;
            }
        }
        return null;
    }

    /**
     * A charge that booked nothing and whose automatic refund failed (`ChargeGuard`): kept as a succeeded
     * payment with no booking and a failed refund of all of it, so the failed list shows it and Retry has
     * the payment's reference. Call outside any DB transaction: after the booking's ROLLBACK.
     *
     * @param string        $gateway_id
     * @param PaymentResult $result     What the charge returned.
     * @param string        $error      Why the automatic refund failed.
     * @return TransactionModel The failed refund.
     */
    public function record_unbooked_failure( string $gateway_id, PaymentResult $result, string $error ): TransactionModel {
        delete_transient( self::FAILED_COUNT );
        return DbTransaction::run(
            function () use ( $gateway_id, $result, $error ) {
                $amount  = abs( Decimal::from_string( (string) $result->amount )->to_minor_units() );
                $payment = $this->transactions->insert(
                    [
                        'transaction_type'    => TransactionTypeEnum::PAYMENT,
                        'payment_gateway'     => $gateway_id,
                        'amount'              => Decimal::from_minor_units( $amount )->to_string(),
                        'transaction_status'  => TransactionStatusEnum::SUCCEEDED,
                        'transaction_message' => __( 'No booking was made', 'bookster' ),
                        'transaction_link'    => $result->link,
                        'transaction_meta'    => (array) $result->meta + [ 'reference' => $result->reference ],
                    ]
                );
                $refund  = $this->insert_refund(
                    $payment,
                    [],
                    __( 'No booking was made', 'bookster' ),
                    'bookster-unbooked-' . (int) $payment->transaction_id,
                    [
                        'error'          => $error,
                        'gateway_status' => PaymentResult::FAILED,
                        'notify'         => false,
                    ],
                    $amount
                );
                return $this->transactions->update( (int) $refund->transaction_id, [ 'transaction_status' => TransactionStatusEnum::FAILED ] );
            }
        );
    }

    /**
     * Pending refunds of charges that booked nothing, and of add-on payables such as package purchases: no
     * booking's Payment section opens them, so the failed list re-checks them, at most once a minute each.
     */
    public function recheck_unbooked(): void {
        global $wpdb;
        $table = TransactionModel::get_tablename();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE transaction_type = %s AND transaction_status = %s AND ( payable_type IS NULL OR payable_type NOT IN ( %s, %s ) )", TransactionTypeEnum::REFUND, TransactionStatusEnum::PROCESSING, Payable::BOOKING, Payable::ORDER ), ARRAY_A );
        $this->validate_wpdb_query( 'Loading Pending Refunds' );
        foreach ( array_map( [ TransactionModel::class, 'init_from_data' ], $rows ) as $row ) {
            $payment = TransactionModel::find( (int) $row->parent_id );
            if ( $payment ) {
                $this->recheck( $payment, $row );
            }
        }
    }

    /**
     * Asks the gateway about the payable's pending refunds, at most once a minute per payment.
     *
     * @param string $payable_type
     * @param int    $payable_id
     */
    public function recheck_pending( string $payable_type, int $payable_id ): void {
        foreach ( $this->payment_rows( $payable_type, $payable_id ) as $payment ) {
            foreach ( $this->refund_rows( (int) $payment->transaction_id ) as $row ) {
                $this->recheck( $payment, $row );
            }
        }
    }

    /**
     * The Payment section: each payment of the order or booking, its refunds, what is left, and whether
     * it can be refunded here. Pending refunds are re-checked first.
     *
     * @param string $payable_type `order` or `booking`. A booking also lists the payments that gave it lines.
     * @param int    $payable_id
     * @return array<int, array>
     */
    public function payments_of( string $payable_type, int $payable_id ): array {
        $this->recheck_pending( $payable_type, $payable_id );
        return array_map( [ $this, 'section_of' ], $this->payment_rows( $payable_type, $payable_id ) );
    }

    /**
     * Succeeded payments of an order or booking. A booking also gets the payments that gave it lines,
     * an order's among them; rows from before the ledger match by their order or booking id.
     *
     * @param string $payable_type
     * @param int    $payable_id
     * @return TransactionModel[]
     */
    private function payment_rows( string $payable_type, int $payable_id ): array {
        global $wpdb;
        $transactions = TransactionModel::get_tablename();
        $lines        = TransactionLineModel::get_tablename();
        $legacy       = 'order' === $payable_type ? 'order_id' : 'booking_id';
        // Rows from before the ledger link through these columns; an add-on payable never had them.
        $old_rows = in_array( $payable_type, [ Payable::BOOKING, Payable::ORDER ], true )
            ? $wpdb->prepare( " OR ( t.payable_type IS NULL AND t.$legacy = %d )", $payable_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            : '';
        $through  = 'booking' === $payable_type && TransactionLineModel::ready()
            ? $wpdb->prepare( " OR t.transaction_id IN ( SELECT transaction_id FROM $lines WHERE booking_id = %d AND amount > 0 )", $payable_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            : '';
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT t.* FROM $transactions t
                WHERE ( t.transaction_type = %s OR t.transaction_type = '' ) AND t.transaction_status = %s
                AND ( ( t.payable_type = %s AND t.payable_id = %d )$old_rows$through )
                ORDER BY t.transaction_id",
                TransactionTypeEnum::PAYMENT,
                TransactionStatusEnum::SUCCEEDED,
                $payable_type,
                $payable_id
            ),
            ARRAY_A
        );
        // phpcs:enable
        $this->validate_wpdb_query( 'Loading Payments' );

        return array_map( [ TransactionModel::class, 'init_from_data' ], (array) $rows );
    }

    /**
     * @param TransactionModel $payment
     */
    private function section_of( TransactionModel $payment ): array {
        try {
            $this->gateway_of( $payment );
            $refundable = true;
        } catch ( InvalidArgumentException $ex ) {
            $refundable = false;
        }
        $caps = $this->caps( $payment );
        $meta = json_decode( (string) wp_json_encode( $payment->transaction_meta ), true );
        $note = is_array( $meta ) ? trim( (string) ( $meta['note'] ?? '' ) ) : '';
        return [
            'payment'    => $payment->to_client_array(),
            'note'       => '' !== $note ? $note : null,
            'link'       => '' !== (string) $payment->transaction_link ? (string) $payment->transaction_link : null,
            'refundable' => $refundable,
            'source'     => PaymentSourcesService::get_instance()->is_source_gateway( (string) $payment->payment_gateway ),
            'left'       => [
                'payment'  => Decimal::from_minor_units( $caps['payment'] )->to_string(),
                'bookings' => array_map(
                    function ( $minor ) {
                        return Decimal::from_minor_units( $minor )->to_string();
                    },
                    $caps['bookings']
                ),
            ],
            'refunds'    => array_map(
                function ( $refund ) use ( $caps ) {
                    return self::refund_client( $refund, self::is_spent( $refund, $caps ) );
                },
                $this->refund_rows( (int) $payment->transaction_id )
            ),
        ];
    }

    /**
     * Failed refunds that are not handled and not retried, newest first.
     *
     * @return array<int, array>
     */
    public function failed(): array {
        global $wpdb;
        $table = TransactionModel::get_tablename();
        // Meta is JSON from wp_json_encode: `"handled":true`, `"retried_by":<id>`.
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $table WHERE transaction_type = %s AND transaction_status = %s
                AND ( transaction_meta IS NULL OR ( transaction_meta NOT LIKE %s AND transaction_meta NOT LIKE %s ) )
                ORDER BY transaction_id DESC",
                TransactionTypeEnum::REFUND,
                TransactionStatusEnum::FAILED,
                '%' . $wpdb->esc_like( '"' . self::HANDLED . '":true' ) . '%',
                '%' . $wpdb->esc_like( '"retried_by":' ) . '%'
            ),
            ARRAY_A
        );
        // phpcs:enable
        $this->validate_wpdb_query( 'Loading Failed Refunds' );
        $caps   = [];
        $failed = [];
        foreach ( (array) $rows as $data ) {
            $refund     = TransactionModel::init_from_data( $data );
            $payment_id = (int) $refund->parent_id;
            if ( ! array_key_exists( $payment_id, $caps ) ) {
                $payment             = TransactionModel::find( $payment_id );
                $caps[ $payment_id ] = $payment ? $this->caps( $payment ) : self::NOTHING_LEFT;
            }
            if ( ! self::owes_nothing( $refund, $caps[ $payment_id ] ) ) {
                $failed[] = self::refund_client( $refund, self::is_spent( $refund, $caps[ $payment_id ] ) );
            }
        }
        return $failed;
    }

    /**
     * One page of `failed()` for the Failed refunds page. The list is filtered after the query, as only the
     * payment's caps tell whether a refund still owes anything, so paging slices the filtered list.
     *
     * @param int $limit
     * @param int $offset
     * @return array{data: array<int, array>, total: int} Each row also has `customer_name`, `payable_ref` (an
     *                                                     add-on record's display ref, as `PK-7F3K9Q`) and the
     *                                                     booking's `appointment_id`.
     */
    public function failed_page( int $limit, int $offset ): array {
        $failed = $this->failed();
        $page   = array_slice( $failed, $offset, $limit );

        global $wpdb;
        $customers    = [];
        $customer_ids = array_values( array_unique( array_filter( array_map( 'intval', array_column( $page, 'customer_id' ) ) ) ) );
        if ( ! empty( $customer_ids ) ) {
            $table = CustomerModel::get_tablename();
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT customer_id, first_name, last_name FROM $table WHERE customer_id IN (" . implode( ', ', array_fill( 0, count( $customer_ids ), '%d' ) ) . ')',
                    $customer_ids
                ),
                ARRAY_A
            );
            // phpcs:enable
            $this->validate_wpdb_query( 'Loading Failed Refunds Customers' );
            foreach ( (array) $rows as $row ) {
                $name                                   = trim( $row['first_name'] . ' ' . $row['last_name'] );
                $customers[ (int) $row['customer_id'] ] = '' !== $name ? $name : null;
            }
        }

        $refs_ready = RecordRefsService::get_instance()->ready();
        $data       = [];
        foreach ( $page as $refund ) {
            // `to_client_array()` leaves out null columns; the page reads these on every row.
            $refund += array_fill_keys( [ 'payable_type', 'payable_id', 'customer_id', 'appointment_id' ], null );
            $type    = (string) $refund['payable_type'];
            $id      = (int) $refund['payable_id'];
            $ref     = null;
            if ( $refs_ready && '' !== $type && $id > 0 && ! in_array( $type, [ RecordTypes::BOOKING, RecordTypes::ORDER ], true ) && null !== RecordTypes::prefix_of( $type ) ) {
                $code = RecordRefsService::get_instance()->stored( $type, $id );
                $ref  = null === $code ? null : RecordTypes::display_ref( $type, $code );
            }
            if ( RecordTypes::BOOKING === $type && empty( $refund['appointment_id'] ) ) {
                $booking                  = BookingModel::find( $id );
                $refund['appointment_id'] = $booking ? (int) $booking->appointment_id : null;
            }
            $customer_id = (int) $refund['customer_id'];
            $data[]      = $refund + [
                'customer_name' => $customers[ $customer_id ] ?? null,
                'payable_ref'   => $ref,
            ];
        }
        // The title link's cached count follows the list just read, which may have re-checked refunds.
        set_transient( self::FAILED_COUNT, count( $failed ), HOUR_IN_SECONDS );
        return [
            'data'  => $data,
            'total' => count( $failed ),
        ];
    }

    const NOTHING_LEFT = [
        'payment'  => 0,
        'bookings' => [],
    ];

    /**
     * A failed refund that Retry can no longer send, as `check_caps()` would refuse it: its payment, or one
     * of its bookings, has less left than it, as when part went back another way. A refund with no bookings
     * is resent capped by what is left.
     *
     * @param TransactionModel                               $refund
     * @param array{payment: int, bookings: array<int, int>} $caps   What is left on its payment (`caps()`).
     */
    private static function is_spent( TransactionModel $refund, array $caps ): bool {
        if ( TransactionStatusEnum::FAILED !== $refund->transaction_status ) {
            return false;
        }
        $split = (array) ( self::meta_of( $refund )['split'] ?? [] );
        if ( empty( $split ) ) {
            return $caps['payment'] <= 0;
        }
        if ( $caps['payment'] < array_sum( $split ) ) {
            return true;
        }
        foreach ( $split as $id => $minor ) {
            if ( ( $caps['bookings'][ (int) $id ] ?? 0 ) < (int) $minor ) {
                return true;
            }
        }
        return false;
    }

    /**
     * A failed refund nothing more can go back for: its payment, or each of its bookings, has nothing left.
     * One only partly covered another way stays on the failed list, since the customer is still owed the rest.
     *
     * @param TransactionModel                               $refund
     * @param array{payment: int, bookings: array<int, int>} $caps
     */
    private static function owes_nothing( TransactionModel $refund, array $caps ): bool {
        if ( $caps['payment'] <= 0 ) {
            return true;
        }
        $split = (array) ( self::meta_of( $refund )['split'] ?? [] );
        foreach ( array_keys( $split ) as $id ) {
            if ( ( $caps['bookings'][ (int) $id ] ?? 0 ) > 0 ) {
                return false;
            }
        }
        return ! empty( $split );
    }

    /** Transient holding how many refunds the failed list shows, for the admin notice. */
    const FAILED_COUNT = 'bookster_failed_refunds_count';

    /**
     * How many refunds the failed list shows, cached for the admin notice on every admin page; 0 before the
     * ledger's columns exist.
     */
    public function failed_count(): int {
        $cached = get_transient( self::FAILED_COUNT );
        if ( false !== $cached ) {
            return (int) $cached;
        }
        if ( ! TransactionLineModel::ready() ) {
            return 0;
        }
        try {
            $count = count( $this->failed() );
        } catch ( \Throwable $ex ) {
            Logger::log_throwable( $ex );
            return 0;
        }
        set_transient( self::FAILED_COUNT, $count, HOUR_IN_SECONDS );
        return $count;
    }

    /**
     * A refund for the admin: the row, plus its reason and what the provider said.
     *
     * @param TransactionModel $refund
     * @param bool             $spent  A failed refund its payment no longer covers (`is_spent()`).
     */
    public static function refund_client( TransactionModel $refund, bool $spent = false ): array {
        $meta = self::meta_of( $refund );
        return $refund->to_client_array() + [
            'reason'         => (string) $refund->transaction_message,
            'gateway_status' => $meta['gateway_status'] ?? null,
            'reference'      => $meta['reference'] ?? null,
            'error'          => $meta['error'] ?? null,
            'not_applied'    => $meta['not_applied'] ?? null,
            'outside'        => ! empty( $meta['outside'] ),
            'handled'        => ! empty( $meta[ self::HANDLED ] ),
            'retried_by'     => isset( $meta['retried_by'] ) ? (int) $meta['retried_by'] : null,
            'spent'          => $spent,
        ];
    }

    /**
     * Retry of a refund with no bookings (`record_unbooked_failure()`): the same amount back, capped by what
     * is left on the payment, with no lines.
     *
     * @param TransactionModel $failed
     * @param array            $actor
     */
    private function resend_unbooked( TransactionModel $failed, array $actor ): TransactionModel {
        $key    = 'bookster-retry-' . (int) $failed->transaction_id;
        $amount = - Decimal::from_string( (string) $failed->amount )->to_minor_units();
        $sent   = DbTransaction::run(
            function () use ( $failed, $key, $amount, $actor ) {
                $payment  = $this->lock_payment( (int) $failed->parent_id );
                $existing = $this->find_by_key( $key );
                if ( null !== $existing ) {
                    return [ 'row' => $existing ];
                }
                $gateway = $this->gateway_of( $payment );
                if ( null === $gateway || $amount > $this->caps( $payment )['payment'] ) {
                    throw new InvalidArgumentException( esc_html__( 'This refund can’t be sent again from Bookster.', 'bookster' ) );
                }
                $row = $this->insert_refund(
                    $payment,
                    [],
                    (string) $failed->transaction_message,
                    $key,
                    [
                        'notify'     => false,
                        'trigger_by' => $actor['trigger_by'] ?? null,
                        'user_id'    => get_current_user_id(),
                    ],
                    $amount
                );
                return [
                    'row'     => $row,
                    'gateway' => $gateway,
                    'payment' => $payment,
                ];
            }
        );
        if ( ! isset( $sent['gateway'] ) ) {
            return TransactionModel::find( (int) $sent['row']->transaction_id );
        }
        return $this->answer( (int) $sent['row']->transaction_id, $this->send( $sent['gateway'], $sent['payment'], Decimal::from_minor_units( $amount )->to_string(), $key ) );
    }

    /**
     * The gateway call. A gateway throws Bookster's InvalidArgumentException only when it sent nothing (no
     * capture to refund, a refusal it can read): that is a failed refund. Anything else may have reached
     * the provider, so it passes through and the row stays `processing` for Retry.
     *
     * @param RefundableGateway $gateway
     * @param TransactionModel  $payment
     * @param string            $amount
     * @param string            $key
     */
    private function send( RefundableGateway $gateway, TransactionModel $payment, string $amount, string $key ): PaymentResult {
        try {
            return $gateway->refund( $payment, $amount, $key );
        } catch ( InvalidArgumentException $ex ) {
            return new PaymentResult( PaymentResult::FAILED, $amount, null, [ 'error' => $ex->getMessage() ] );
        }
    }

    /**
     * @param TransactionModel $payment
     * @param TransactionModel $row A refund of it.
     */
    private function recheck( TransactionModel $payment, TransactionModel $row ): void {
        $meta = self::meta_of( $row );
        if ( ! self::is_open( $row ) || self::GATEWAY_PENDING !== ( $meta['gateway_status'] ?? null ) || empty( $meta['reference'] ) ) {
            return;
        }
        $throttle = 'bookster_refund_recheck_' . (int) $row->transaction_id;
        if ( get_transient( $throttle ) ) {
            return;
        }
        set_transient( $throttle, 1, MINUTE_IN_SECONDS );
        try {
            $gateway = $this->gateway_of( $payment );
            if ( null !== $gateway ) {
                $this->answer( (int) $row->transaction_id, $gateway->refund_status( (string) $meta['reference'] ) );
            }
        } catch ( \Throwable $ex ) {
            Logger::log_throwable( $ex );
        }
    }

    /**
     * Step 3: the provider's answer, applied once under the payment row lock.
     *
     * @param int           $refund_id
     * @param PaymentResult $result
     */
    private function answer( int $refund_id, PaymentResult $result ): TransactionModel {
        $payment_id = (int) $this->find_refund_row( $refund_id )->parent_id;
        delete_transient( self::FAILED_COUNT );
        return DbTransaction::run(
            function () use ( $refund_id, $payment_id, $result ) {
                // The lock comes first: a plain read before it would pin this transaction's snapshot to
                // before another answer for this refund committed.
                $this->lock_payment( $payment_id, false );
                $refund = $this->find_refund_row( $refund_id );
                // A refund can still fail after it succeeded (the bank sends it back): its lines come back too.
                $reversed = TransactionStatusEnum::SUCCEEDED === $refund->transaction_status && PaymentResult::FAILED === $result->status;
                if ( ! self::is_open( $refund ) && ! $reversed ) {
                    return $refund;
                }
                $this->apply_answer( $refund, $result );
                return TransactionModel::find( $refund_id );
            }
        );
    }

    /**
     * @param TransactionModel $refund Open, read under the payment row lock.
     * @param PaymentResult    $result
     */
    private function apply_answer( TransactionModel $refund, PaymentResult $result ): void {
        $refund_id = (int) $refund->transaction_id;
        $meta      = self::meta_of( $refund );
        $has_lines = self::GATEWAY_PENDING === ( $meta['gateway_status'] ?? null );
        $split     = array_map( 'intval', (array) ( $meta['split'] ?? [] ) );
        $answer    = array_filter(
            [
                'reference' => $result->reference,
                'error'     => $result->meta['error'] ?? null,
            ]
        );
        switch ( $result->status ) {
            case PaymentResult::SUCCEEDED:
                // A refund with no bookings (a charge that booked nothing) has no lines to write.
                if ( $has_lines || empty( $split ) || ! $this->lines_for( $refund, $split, false, $answer ) ) {
                    $this->transactions->update( $refund_id, [ 'transaction_status' => TransactionStatusEnum::SUCCEEDED ] );
                }
                $this->update_meta( $refund_id, [ 'gateway_status' => PaymentResult::SUCCEEDED ] + $answer );
                $this->record_issued( $refund_id );
                break;
            case PaymentResult::PENDING:
                if ( ! $has_lines ) {
                    $this->transactions->update( $refund_id, [ 'transaction_status' => TransactionStatusEnum::PROCESSING ] );
                    if ( ! empty( $split ) ) {
                        $this->lines_for( TransactionModel::find( $refund_id ), $split, true, $answer );
                    }
                    $this->update_meta( $refund_id, [ 'gateway_status' => self::GATEWAY_PENDING ] + $answer );
                }
                break;
            case PaymentResult::FAILED:
                if ( TransactionStatusEnum::CREATED === $refund->transaction_status ) {
                    $this->transactions->update( $refund_id, [ 'transaction_status' => TransactionStatusEnum::PROCESSING ] );
                }
                $this->applier->fail_refund( $refund );
                $this->update_meta( $refund_id, [ 'gateway_status' => PaymentResult::FAILED ] + $answer );
                break;
            default:
                throw new \UnexpectedValueException( esc_html( 'Unknown refund status: ' . $result->status ) );
        }//end switch
    }

    /**
     * The lines of a refund the provider made. The money already moved, so when the applier refuses (a
     * booking deleted meanwhile, the payment changed) the row is still recorded, with why in
     * `not_applied`, and not left `processing`.
     *
     * @param TransactionModel $refund
     * @param array<int, int>  $split
     * @param bool             $pending
     * @param array            $answer Gets `not_applied` when the lines can't be written.
     * @return bool The lines were written.
     */
    private function lines_for( TransactionModel $refund, array $split, bool $pending, array &$answer ): bool {
        try {
            $this->applier->apply_refund( $refund, $split, $pending );
            return true;
        } catch ( InvalidArgumentException $ex ) {
            Logger::log_throwable( $ex );
            $answer['not_applied'] = $ex->getMessage();
            return false;
        }
    }

    /**
     * What is left on a payment: its amount less refunds succeeded or processing; per booking, the
     * applier's caps less refunds still in flight with no lines.
     *
     * @param TransactionModel $payment
     * @return array{payment: int, bookings: array<int, int>}
     */
    private function caps( TransactionModel $payment ): array {
        $bookings = $this->applier->refundable( $payment );
        $taken    = 0;
        foreach ( $this->refund_rows( (int) $payment->transaction_id ) as $row ) {
            if ( TransactionStatusEnum::FAILED === $row->transaction_status ) {
                continue;
            }
            $taken -= Decimal::from_string( (string) $row->amount )->to_minor_units();
            $meta   = self::meta_of( $row );
            if ( self::is_open( $row ) && self::GATEWAY_PENDING !== ( $meta['gateway_status'] ?? null ) ) {
                foreach ( (array) ( $meta['split'] ?? [] ) as $id => $minor ) {
                    $bookings[ (int) $id ] = ( $bookings[ (int) $id ] ?? 0 ) - (int) $minor;
                }
            }
        }
        return [
            'payment'  => max( 0, Decimal::from_string( (string) $payment->amount )->to_minor_units() - $taken ),
            'bookings' => array_map(
                function ( $minor ) {
                    return max( 0, $minor );
                },
                $bookings
            ),
        ];
    }

    /**
     * @param TransactionModel $payment Locked.
     * @param array<int, int>  $split
     */
    private function check_caps( TransactionModel $payment, array $split ): void {
        $caps = $this->caps( $payment );
        foreach ( $split as $id => $minor ) {
            if ( $minor > ( $caps['bookings'][ $id ] ?? 0 ) ) {
                throw new InvalidArgumentException( esc_html__( 'A refund can’t be more than what is left of the payment for that booking.', 'bookster' ) );
            }
        }
        if ( array_sum( $split ) > $caps['payment'] ) {
            throw new InvalidArgumentException( esc_html__( 'A refund can’t be more than what is left of the payment.', 'bookster' ) );
        }
    }

    /**
     * The gateway that refunds this payment; null for a manual payment, which moves no money.
     *
     * @param TransactionModel $payment
     */
    private function gateway_of( TransactionModel $payment ): ?RefundableGateway {
        $id = (string) $payment->payment_gateway;
        if ( PaymentGatewayEnum::MANUAL === $id ) {
            return null;
        }
        if ( PaymentSourcesService::get_instance()->is_source_gateway( $id ) ) {
            throw new InvalidArgumentException( esc_html__( 'A package payment goes back when its booking is canceled, not as a refund.', 'bookster' ) );
        }
        $gateway = PaymentService::get_instance()->get_gateway( $id );
        if ( ! $gateway instanceof RefundableGateway ) {
            throw new InvalidArgumentException( esc_html__( 'This payment can’t be refunded from Bookster. Refund it in its payment gateway.', 'bookster' ) );
        }
        return $gateway;
    }

    /**
     * `gateway_of()` for a refund only recorded: any gateway but a payment source, and never sent.
     *
     * @param TransactionModel $payment
     */
    private function outside_gateway_of( TransactionModel $payment ): ?RefundableGateway {
        if ( PaymentSourcesService::get_instance()->is_source_gateway( (string) $payment->payment_gateway ) ) {
            throw new InvalidArgumentException( esc_html__( 'A package payment goes back when its booking is canceled, not as a refund.', 'bookster' ) );
        }
        return null;
    }

    /**
     * Locks a succeeded payment's row and reads it fresh.
     *
     * @param int  $payment_id
     * @param bool $refundable Also require a succeeded payment.
     */
    private function lock_payment( int $payment_id, bool $refundable = true ): TransactionModel {
        global $wpdb;
        $table = TransactionModel::get_tablename();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE transaction_id = %d FOR UPDATE", $payment_id ), ARRAY_A );
        $this->validate_wpdb_query( 'Locking Payment' );
        if ( ! $row ) {
            throw new NotFoundException( 'Payment Not Found', ObjectTypeEnum::TRANSACTION, $payment_id );
        }
        $payment = TransactionModel::init_from_data( $row );
        $type    = (string) $payment->transaction_type;
        if ( $refundable && ( ( '' !== $type && TransactionTypeEnum::PAYMENT !== $type ) || TransactionStatusEnum::SUCCEEDED !== $payment->transaction_status ) ) {
            throw new InvalidArgumentException( esc_html__( 'Only a succeeded payment can be refunded.', 'bookster' ) );
        }
        return $payment;
    }

    /**
     * @param TransactionModel $payment
     * @param array<int, int>  $split
     * @param string           $reason
     * @param string           $secret_id The idempotency key, or an outside refund's reference.
     * @param array            $meta
     * @param int|null         $amount Minor units, positive; the split's sum when null.
     */
    private function insert_refund( TransactionModel $payment, array $split, string $reason, string $secret_id, array $meta, ?int $amount = null ): TransactionModel {
        $payable = $payment->payable_ref();
        return $this->transactions->insert(
            [
                'transaction_type'      => TransactionTypeEnum::REFUND,
                'parent_id'             => (int) $payment->transaction_id,
                'payable_type'          => $payable['type'] ?? null,
                'payable_id'            => $payable['id'] ?? null,
                'booking_id'            => $payment->booking_id,
                'appointment_id'        => $payment->appointment_id,
                'order_id'              => $payment->order_id,
                'customer_id'           => $payment->customer_id,
                'payment_gateway'       => (string) $payment->payment_gateway,
                'amount'                => Decimal::from_minor_units( - ( $amount ?? array_sum( $split ) ) )->to_string(),
                'transaction_status'    => TransactionStatusEnum::PROCESSING,
                'transaction_secret_id' => $secret_id,
                'transaction_message'   => $reason,
                'transaction_meta'      => [ 'split' => $split ] + $meta,
            ]
        );
    }

    /**
     * `refund.issued` for a refund row that just reached `succeeded`, inside the DB transaction that set it:
     * it fires after COMMIT and drops on rollback. Only a refund of bookings: a package purchase has none.
     * A webhook's answer runs as no one, so the actor is whoever started the refund (`trigger_by` in its meta).
     *
     * @param int $refund_id
     */
    private function record_issued( int $refund_id ): void {
        $row     = TransactionModel::find( $refund_id );
        $payable = $row ? $row->payable_ref() : null;
        if ( ! $row || TransactionStatusEnum::SUCCEEDED !== $row->transaction_status || null === $payable
            || ! in_array( $payable['type'], [ RecordTypes::BOOKING, RecordTypes::ORDER ], true ) ) {
            return;
        }
        $meta        = self::meta_of( $row );
        $booking_ids = array_map( 'intval', array_keys( (array) ( $meta['split'] ?? [] ) ) );
        if ( empty( $booking_ids ) && RecordTypes::BOOKING === $payable['type'] ) {
            $booking_ids = [ (int) $payable['id'] ];
        }
        if ( empty( $booking_ids ) ) {
            return;
        }
        $trigger_by = (array) ( $meta['trigger_by'] ?? [] );
        $amounts    = [];
        foreach ( (array) ( $meta['split'] ?? [] ) as $booking_id => $minor ) {
            $amounts[ (int) $booking_id ] = Decimal::from_minor_units( (int) $minor )->to_string();
        }
        if ( ! $amounts ) {
            $amounts[ (int) $payable['id'] ] = Decimal::from_minor_units( - Decimal::from_string( (string) $row->amount )->to_minor_units() )->to_string();
        }
        TriggerService::get_instance()->record_trigger(
            TriggerCatalog::REFUND_ISSUED,
            (int) $payable['id'],
            [
                'subject_type' => $payable['type'],
                'order_id'     => RecordTypes::ORDER === $payable['type'] ? (int) $payable['id'] : null,
                'booking_ids'  => $booking_ids,
                'customer_id'  => null === $row->customer_id ? null : (int) $row->customer_id,
                'refund_id'    => $refund_id,
                'notify'       => ! empty( $meta['notify'] ),
                // Money given back outside Bookster went no gateway's way.
                'gateway'      => empty( $meta['outside'] ) ? (string) $row->payment_gateway : '',
                'amounts'      => $amounts,
                'trigger_by'   => $trigger_by,
                'source'       => empty( $trigger_by ) ? 'payment-gateway' : null,
                'user_id'      => (int) ( $meta['user_id'] ?? 0 ),
            ]
        );
    }

    private function find_by_key( string $key ): ?TransactionModel {
        $rows = TransactionModel::where(
            [
                'transaction_secret_id' => $key,
                'transaction_type'      => TransactionTypeEnum::REFUND,
            ]
        );
        return $rows[0] ?? null;
    }

    /**
     * @param int $payment_id
     * @return TransactionModel[]
     */
    private function refund_rows( int $payment_id ): array {
        return TransactionModel::where(
            [
                'parent_id'        => $payment_id,
                'transaction_type' => TransactionTypeEnum::REFUND,
            ]
        );
    }

    private function find_refund_row( int $refund_id ): TransactionModel {
        $row = TransactionModel::find( $refund_id );
        if ( ! $row || TransactionTypeEnum::REFUND !== $row->transaction_type ) {
            throw new NotFoundException( 'Refund Not Found', ObjectTypeEnum::TRANSACTION, $refund_id );
        }
        return $row;
    }

    private function update_meta( int $transaction_id, array $changes ): void {
        delete_transient( self::FAILED_COUNT );
        $row = TransactionModel::find( $transaction_id );
        $this->transactions->update( $transaction_id, [ 'transaction_meta' => $changes + self::meta_of( $row ) ] );
    }

    private static function meta_of( TransactionModel $row ): array {
        $meta = json_decode( (string) wp_json_encode( $row->transaction_meta ), true );
        return is_array( $meta ) ? $meta : [];
    }

    /**
     * Still waiting on the provider, with or without its lines.
     *
     * @param TransactionModel $row
     */
    private static function is_open( TransactionModel $row ): bool {
        return in_array( $row->transaction_status, [ TransactionStatusEnum::CREATED, TransactionStatusEnum::PROCESSING ], true );
    }

    /**
     * @param array $amounts Decimal strings by booking_id.
     * @return array<int, int> Minor units, by booking_id ascending.
     */
    private static function split_of( array $amounts ): array {
        $split = [];
        foreach ( $amounts as $id => $amount ) {
            $minor = is_numeric( $amount ) ? Decimal::from_string( (string) $amount )->to_minor_units() : 0;
            if ( (int) $id <= 0 || $minor <= 0 ) {
                throw new InvalidArgumentException( esc_html__( 'Each refund amount must be more than 0.', 'bookster' ) );
            }
            $split[ (int) $id ] = $minor;
        }
        if ( empty( $split ) ) {
            throw new InvalidArgumentException( esc_html__( 'Choose an amount to refund.', 'bookster' ) );
        }
        ksort( $split );
        return $split;
    }
}
