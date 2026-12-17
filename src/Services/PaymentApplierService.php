<?php
namespace Bookster\Services;

use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Enums\PaymentStatusEnum;
use Bookster\Features\Enums\TransactionStatusEnum;
use Bookster\Features\Enums\TransactionTypeEnum;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Notice\TriggerCatalog;
use Bookster\Features\Order\OrderAllocation;
use Bookster\Features\Payment\ManualPaymentEdit;
use Bookster\Features\Payment\Payable;
use Bookster\Features\Payment\PaymentStatusRule;
use Bookster\Features\Record\RecordTypes;
use Bookster\Features\Utils\Decimal;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\TransactionLineModel;
use Bookster\Models\TransactionModel;

/**
 * The one writer of a booking's `paid_amount`, `refunded_amount` and `payment_status` after insert: payments,
 * refunds and staff adjustments, each with its per-booking lines, in the caller's DB transaction. Every
 * gateway write-back goes through here. `paid_amount` stays the sum of the lines and `refunded_amount` the
 * sum of the refund lines, so paid + refunded is what was received.
 *
 * A payment applies once: the transaction is claimed with one conditional UPDATE. Inside a DB
 * transaction the bookings are also locked, so concurrent payments on them do not lose updates.
 *
 * @method static PaymentApplierService get_instance()
 */
class PaymentApplierService extends BaseService {
    use SingletonTrait;

    /** @var TransactionsService */
    private $transactions_service;

    protected function __construct() {
        $this->transactions_service = TransactionsService::get_instance();
    }

    /**
     * A payment: allocated across the payable's bookings, one line per booking it reached. A payable that
     * isn't a booking or order (a package purchase) has no bookings: its row is typed and linked only.
     *
     * @param TransactionModel $transaction
     * @param Payable          $payable
     * @return array<int, array{old: BookingModel, new: BookingModel}> Changed bookings by booking_id.
     */
    public function apply( TransactionModel $transaction, Payable $payable ): array {
        $type = (string) $transaction->transaction_type;
        if ( '' !== $type && TransactionTypeEnum::PAYMENT !== $type ) {
            throw new InvalidArgumentException( esc_html( "Only a payment can be applied, not a $type." ) );
        }
        $payable_type = $payable->get_payable_type();
        // Old columns can't point at it, so only the typed row would say what it paid for.
        if ( self::is_unbooked_type( $payable_type ) && ! TransactionLineModel::ready() ) {
            throw new InvalidArgumentException( esc_html__( 'This payment can be recorded once the Bookster database update finishes.', 'bookster' ) );
        }
        $transaction_id = (int) $transaction->transaction_id;
        if ( ! $this->claim( $transaction_id ) ) {
            return [];
        }

        $booking_ids = array_map(
            function ( $booking ) {
                return (int) $booking->booking_id;
            },
            $payable->get_bookings()
        );
        $bookings    = $this->lock_bookings( $booking_ids );

        $changes = [];
        if ( ! empty( array_filter( $bookings, [ self::class, 'owes' ] ) ) ) {
            $changes = $this->allocate( $transaction_id, $bookings, Decimal::from_string( (string) $transaction->amount )->to_minor_units() );
        }

        if ( Payable::ORDER === $payable_type ) {
            $link = [ 'order_id' => $payable->get_payable_id() ];
        } elseif ( Payable::BOOKING === $payable_type ) {
            $link = [ 'booking_id' => $payable->get_payable_id() ];
        } else {
            $link = null === $payable->get_customer_id() ? [] : [ 'customer_id' => $payable->get_customer_id() ];
        }
        $typed = TransactionLineModel::ready() ? [
            'transaction_type' => TransactionTypeEnum::PAYMENT,
            'payable_type'     => $payable_type,
            'payable_id'       => $payable->get_payable_id(),
        ] : [];
        $paid  = $this->transactions_service->update( $transaction_id, [ 'transaction_status' => TransactionStatusEnum::SUCCEEDED ] + $typed + $link );
        RecordTypes::paid( $payable_type, (int) $payable->get_payable_id(), $paid );
        $this->received( $paid, $payable_type, (int) $payable->get_payable_id(), $changes );

        return $changes;
    }

    /**
     * Like apply(), with the split given instead of allocated, e.g. a package paying its appointment value on each covered
     * booking and leaving the booking's extras owed.
     *
     * @param TransactionModel $transaction
     * @param Payable          $payable
     * @param array<int, int>  $minor_by_booking Minor units by booking_id, each at most what that booking owes.
     * @return array<int, array{old: BookingModel, new: BookingModel}>
     * @throws InvalidArgumentException When the parts don't add up to the row, a booking isn't the payable's, or a part passes what it owes.
     */
    public function apply_split( TransactionModel $transaction, Payable $payable, array $minor_by_booking ): array {
        $type = (string) $transaction->transaction_type;
        if ( '' !== $type && TransactionTypeEnum::PAYMENT !== $type ) {
            throw new InvalidArgumentException( esc_html( "Only a payment can be applied, not a $type." ) );
        }
        if ( ! TransactionLineModel::ready() ) {
            throw new InvalidArgumentException( esc_html__( 'This payment can be recorded once the Bookster database update finishes.', 'bookster' ) );
        }
        $payable_type = $payable->get_payable_type();
        $own          = array_map( fn( $booking ) => (int) $booking->booking_id, $payable->get_bookings() );
        $parts        = array_filter( array_map( 'intval', $minor_by_booking ) );
        if ( self::is_unbooked_type( $payable_type ) || array_diff( array_keys( $parts ), $own )
            || Decimal::from_string( (string) $transaction->amount )->to_minor_units() !== array_sum( $parts ) || [] !== array_filter( $parts, fn( $minor ) => $minor < 0 ) ) {
            throw new InvalidArgumentException( 'A split payment must add up to its row, on the payable’s own bookings.' );
        }
        $bookings = $this->lock_bookings( array_keys( $parts ) );
        foreach ( $bookings as $booking ) {
            if ( ! self::owes( $booking ) || $parts[ (int) $booking->booking_id ] > self::due( $booking ) ) {
                throw new InvalidArgumentException( 'A split part is more than its booking owes.' );
            }
        }
        $transaction_id = (int) $transaction->transaction_id;
        if ( ! $this->claim( $transaction_id ) ) {
            return [];
        }

        $changes = [];
        foreach ( $bookings as $booking ) {
            $id             = (int) $booking->booking_id;
            $paid           = self::minor( $booking->paid_amount ) + $parts[ $id ];
            $refunded       = self::refunded_of( $booking );
            $status         = PaymentStatusRule::from_amounts( $paid + $refunded, self::minor( $booking->total_amount ), $refunded );
            $changes[ $id ] = $this->move( $transaction_id, $booking, $parts[ $id ], $paid, $status );
        }
        $link = Payable::ORDER === $payable_type ? [ 'order_id' => $payable->get_payable_id() ] : [ 'booking_id' => $payable->get_payable_id() ];
        $paid = $this->transactions_service->update(
            $transaction_id,
            [
                'transaction_status' => TransactionStatusEnum::SUCCEEDED,
                'transaction_type'   => TransactionTypeEnum::PAYMENT,
                'payable_type'       => $payable_type,
                'payable_id'         => $payable->get_payable_id(),
            ] + $link
        );
        RecordTypes::paid( $payable_type, (int) $payable->get_payable_id(), $paid );
        $this->received( $paid, $payable_type, (int) $payable->get_payable_id(), $changes );
        return $changes;
    }

    /**
     * A refund row the caller inserted (type refund, negative amount, parent_id): one negative line per
     * booking, the bookings' paid amounts lowered and refunded amounts raised by it. Each booking gets back at most what the parent
     * payment gave it, less earlier refunds of that payment. Checked before the claim, so a refused
     * refund leaves the row unclaimed.
     *
     * A pending refund (the provider confirms later) writes its lines the same way but stays `processing`;
     * `fail_refund()` takes them back if it fails. Either way only a `created` or `processing` row with no
     * lines is applied, so a pending, succeeded or failed row is never applied again.
     *
     * @param TransactionModel $refund
     * @param array<int, int>  $minor_by_booking Positive minor units to take off each booking.
     * @param bool             $pending          The provider accepted it but hasn't confirmed it.
     * @return array<int, array{old: BookingModel, new: BookingModel}>
     * @throws InvalidArgumentException When the parts don't add up to the row, or pass what the payment gave.
     */
    public function apply_refund( TransactionModel $refund, array $minor_by_booking, bool $pending = false ): array {
        if ( ! TransactionLineModel::ready() ) {
            throw new InvalidArgumentException( esc_html__( 'Refunds are available once the Bookster database update finishes.', 'bookster' ) );
        }
        $total  = Decimal::from_string( (string) $refund->amount )->to_minor_units();
        $parent = TransactionModel::find( (int) $refund->parent_id );
        // A payment with no bookings is refunded with no split, and no lines.
        $unbooked = $parent && empty( $minor_by_booking ) && self::is_unbooked( $parent );
        if ( TransactionTypeEnum::REFUND !== $refund->transaction_type || $total >= 0 || ( ! $unbooked && -$total !== array_sum( $minor_by_booking ) )
            || ! $parent || TransactionStatusEnum::SUCCEEDED !== $parent->transaction_status ) {
            throw new InvalidArgumentException( 'A refund row must be negative, split exactly across its bookings, and belong to a succeeded payment.' );
        }
        if ( $unbooked && -$total > $this->unbooked_left( $parent, (int) $refund->transaction_id ) ) {
            throw new InvalidArgumentException( esc_html__( 'A refund can’t be more than what is left of the payment.', 'bookster' ) );
        }
        $bookings = $this->lock_bookings( array_map( 'intval', array_keys( $minor_by_booking ) ) );
        if ( count( $bookings ) !== count( $minor_by_booking ) ) {
            throw new InvalidArgumentException( 'A refunded booking was not found.' );
        }
        $left = $this->refundable( $parent );
        foreach ( $bookings as $booking ) {
            $id   = (int) $booking->booking_id;
            $take = (int) $minor_by_booking[ $id ];
            if ( $take <= 0 || $take > ( $left[ $id ] ?? 0 ) || $take > Decimal::from_string( (string) $booking->paid_amount )->to_minor_units() ) {
                throw new InvalidArgumentException( esc_html__( 'A refund cannot be more than the payment gave the booking.', 'bookster' ) );
            }
        }
        $transaction_id = (int) $refund->transaction_id;
        if ( ! $this->claim_refund( $transaction_id, $pending ) ) {
            return [];
        }
        $payable = $parent->payable_ref();
        if ( null !== $payable && '' === (string) $refund->payable_type ) {
            $this->transactions_service->update(
                $transaction_id,
                [
                    'payable_type' => $payable['type'],
                    'payable_id'   => $payable['id'],
                ]
            );
        }

        $changes = [];
        foreach ( $bookings as $booking ) {
            $id             = (int) $booking->booking_id;
            $take           = (int) $minor_by_booking[ $id ];
            $paid           = self::minor( $booking->paid_amount ) - $take;
            $refunded       = self::refunded_of( $booking ) + $take;
            $status         = PaymentStatusRule::from_amounts( $paid + $refunded, self::minor( $booking->total_amount ), $refunded );
            $changes[ $id ] = $this->move( $transaction_id, $booking, - $take, $paid, $status, $refunded );
        }
        return $changes;
    }

    /**
     * A payment for a record that isn't a booking or order, such as a package purchase: no bookings, no lines.
     *
     * @param TransactionModel $payment
     */
    public static function is_unbooked( TransactionModel $payment ): bool {
        return '' !== (string) $payment->payable_type && self::is_unbooked_type( (string) $payment->payable_type );
    }

    /**
     * What a payment with no bookings has left to refund: its amount less its other refunds, failed ones aside.
     *
     * @param TransactionModel $payment
     * @param int              $except  The refund being applied.
     */
    private function unbooked_left( TransactionModel $payment, int $except ): int {
        global $wpdb;
        $table = TransactionModel::get_tablename();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $taken = $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE( SUM( amount ), 0 ) FROM $table WHERE parent_id = %d AND transaction_type = %s AND transaction_status <> %s AND transaction_id <> %d", (int) $payment->transaction_id, TransactionTypeEnum::REFUND, TransactionStatusEnum::FAILED, $except ) );
        $this->validate_wpdb_query( 'Reading Refunds' );
        return Decimal::from_string( (string) $payment->amount )->to_minor_units() + Decimal::from_string( (string) $taken )->to_minor_units();
    }

    /** @param string $payable_type */
    public static function is_unbooked_type( string $payable_type ): bool {
        return ! in_array( $payable_type, [ Payable::BOOKING, Payable::ORDER ], true );
    }

    /**
     * A refund that failed after its lines were written (pending then failed, or succeeded then sent back
     * by the bank): the row is set failed, its lines are deleted, and the bookings' paid and refunded
     * amounts and statuses go back. A row with no lines is only set failed. The caller holds the payment row lock.
     *
     * @param TransactionModel $refund
     * @return array<int, array{old: BookingModel, new: BookingModel}> Empty when the row was already failed.
     */
    public function fail_refund( TransactionModel $refund ): array {
        global $wpdb;
        $transaction_id = (int) $refund->transaction_id;
        $table          = TransactionModel::get_tablename();
        $claimed        = $wpdb->query(
            $wpdb->prepare(
                "UPDATE $table SET transaction_status = %s WHERE transaction_id = %d AND transaction_type = %s AND transaction_status IN (%s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                TransactionStatusEnum::FAILED,
                $transaction_id,
                TransactionTypeEnum::REFUND,
                TransactionStatusEnum::PROCESSING,
                TransactionStatusEnum::SUCCEEDED
            )
        );
        $this->validate_wpdb_query( 'Failing Refund' );
        if ( 1 !== (int) $claimed || ! TransactionLineModel::ready() ) {
            return [];
        }

        $lines = TransactionLineModel::get_tablename();
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT booking_id, amount FROM $lines WHERE transaction_id = %d", $transaction_id ), ARRAY_A );
        $this->validate_wpdb_query( 'Reading Refund Lines' );
        $back = [];
        foreach ( (array) $rows as $row ) {
            $back[ (int) $row['booking_id'] ] = - Decimal::from_string( (string) $row['amount'] )->to_minor_units();
        }
        $this->exec_wpdb_query( $wpdb->prepare( "DELETE FROM $lines WHERE transaction_id = %d", $transaction_id ), 'Taking Back Refund Lines' );
        // phpcs:enable

        $changes = [];
        foreach ( $this->lock_bookings( array_keys( $back ) ) as $booking ) {
            $id   = (int) $booking->booking_id;
            $paid = self::minor( $booking->paid_amount ) + $back[ $id ];
            // Before the column is ready the lines say it, and this refund's lines are already gone.
            $refunded       = BookingModel::refunded_ready() ? max( 0, self::minor( $booking->refunded_amount ) - $back[ $id ] ) : self::refunded_of( $booking );
            $status         = PaymentStatusRule::from_amounts( $paid + $refunded, self::minor( $booking->total_amount ), $refunded );
            $changes[ $id ] = $this->move( 0, $booking, 0, $paid, $status, $refunded );
        }
        return $changes;
    }

    /**
     * What a payment's bookings can still get back: its lines plus the lines of its refunds, locked. A
     * payment from before the ledger (no payable) has no lines of its own: each booking is capped by its
     * paid amount, and a single booking's also by the payment less its refunds.
     *
     * Refunds with no lines yet (in flight) are not counted here; `RefundService` counts them.
     *
     * @param TransactionModel $payment
     * @return array<int, int> Minor units by booking_id.
     */
    public function refundable( TransactionModel $payment ): array {
        global $wpdb;
        $lines        = TransactionLineModel::get_tablename();
        $transactions = TransactionModel::get_tablename();
        $payment_id   = (int) $payment->transaction_id;
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT l.booking_id, l.amount FROM $lines l JOIN $transactions t ON t.transaction_id = l.transaction_id
                WHERE t.transaction_id = %d OR ( t.parent_id = %d AND t.transaction_type = %s ) FOR UPDATE",
                $payment_id,
                $payment_id,
                TransactionTypeEnum::REFUND
            ),
            ARRAY_A
        );
        // phpcs:enable
        $this->validate_wpdb_query( 'Reading Refundable Lines' );
        $left = [];
        foreach ( (array) $rows as $row ) {
            $id          = (int) $row['booking_id'];
            $left[ $id ] = ( $left[ $id ] ?? 0 ) + Decimal::from_string( (string) $row['amount'] )->to_minor_units();
        }
        if ( '' !== (string) $payment->payable_type ) {
            return $left;
        }

        $payable = $payment->payable_ref();
        if ( null === $payable ) {
            return [];
        }
        if ( Payable::BOOKING === $payable['type'] ) {
            $locked = $this->lock_bookings( [ $payable['id'] ] );
            if ( empty( $locked ) ) {
                return [];
            }
            $from_payment = ( $left[ $payable['id'] ] ?? 0 ) + Decimal::from_string( (string) $payment->amount )->to_minor_units();
            return [ $payable['id'] => min( $from_payment, Decimal::from_string( (string) $locked[0]->paid_amount )->to_minor_units() ) ];
        }
        $bookings = BookingModel::get_tablename();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT booking_id FROM $bookings WHERE order_id = %d ORDER BY booking_id", $payable['id'] ) );
        $this->validate_wpdb_query( 'Reading Order Bookings' );
        $by_paid = [];
        foreach ( $this->lock_bookings( array_map( 'intval', (array) $ids ) ) as $booking ) {
            $by_paid[ (int) $booking->booking_id ] = Decimal::from_string( (string) $booking->paid_amount )->to_minor_units();
        }
        return $by_paid;
    }

    /**
     * Staff set a booking's paid amount: an adjustment row and line for the difference. The staff form
     * reaches it for a single booking only; an order's bookings are paid through the order.
     *
     * @param BookingModel $booking
     * @param string       $paid_amount Decimal string.
     * @param array        $context     trigger_by; reason, kept in the row's meta.
     * @return TransactionModel|null Null when the amount doesn't change.
     * @throws InvalidArgumentException For an amount that isn't a number of 0 or more.
     */
    public function adjust( BookingModel $booking, string $paid_amount, array $context ): ?TransactionModel {
        ManualPaymentEdit::require_paid_amount( $paid_amount );
        $target = Decimal::from_string( $paid_amount )->to_minor_units();
        $locked = $this->lock_bookings( [ (int) $booking->booking_id ] );
        if ( empty( $locked ) ) {
            throw new NotFoundException( 'Booking Not Found', ObjectTypeEnum::BOOKING, (int) $booking->booking_id );
        }
        $booking = $locked[0];
        $delta   = $target - Decimal::from_string( (string) $booking->paid_amount )->to_minor_units();
        if ( 0 === $delta ) {
            return null;
        }
        $refunded = self::refunded_of( $booking );
        // Before 3.5 staff picked Refunded by hand, with no refund recorded: set to 0, it stays refunded.
        $status = PaymentStatusEnum::REFUNDED === $booking->payment_status && 0 === $target
            ? PaymentStatusEnum::REFUNDED
            : PaymentStatusRule::from_amounts( $target + $refunded, self::minor( $booking->total_amount ), $refunded );
        if ( ! TransactionLineModel::ready() ) {
            $this->move( 0, $booking, 0, $target, $status );
            return null;
        }

        $transaction = $this->transactions_service->insert(
            [
                'transaction_type'    => TransactionTypeEnum::ADJUSTMENT,
                'payable_type'        => Payable::BOOKING,
                'payable_id'          => (int) $booking->booking_id,
                'booking_id'          => (int) $booking->booking_id,
                'appointment_id'      => (int) $booking->appointment_id,
                'order_id'            => (int) $booking->order_id > 0 ? (int) $booking->order_id : null,
                'customer_id'         => null === $booking->customer_id ? null : (int) $booking->customer_id,
                'payment_gateway'     => PaymentGatewayEnum::MANUAL,
                'amount'              => Decimal::from_minor_units( $delta )->to_string(),
                'transaction_status'  => TransactionStatusEnum::SUCCEEDED,
                'transaction_message' => 'Paid amount set by hand',
                'transaction_meta'    => [
                    'trigger_by' => $context['trigger_by'] ?? null,
                    'user_id'    => get_current_user_id(),
                    'reason'     => (string) ( $context['reason'] ?? '' ),
                ],
            ]
        );
        $this->move( (int) $transaction->transaction_id, $booking, $delta, $target, $status );
        return $transaction;
    }

    /**
     * An order's booking repriced below what it received: the excess moves to the order's bookings that
     * still owe, in date order (OrderAllocation::move_excess), as one adjustment row of 0 with a line per
     * booking, so each booking's paid amount stays the sum of its lines. With none owing, it stays for the
     * order's refund.
     *
     * @param BookingModel $booking Saved with its new total.
     * @param array        $context trigger_by.
     * @return TransactionModel|null Null when nothing moves.
     */
    public function move_order_excess( BookingModel $booking, array $context ): ?TransactionModel {
        $order_id = (int) $booking->order_id;
        if ( $order_id <= 0 || ! TransactionLineModel::ready() ) {
            return null;
        }
        global $wpdb;
        $bookings     = BookingModel::get_tablename();
        $appointments = AppointmentModel::get_tablename();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT b.booking_id FROM $bookings b JOIN $appointments a ON a.appointment_id = b.appointment_id WHERE b.order_id = %d ORDER BY a.datetime_start, b.booking_id", $order_id ) );
        $this->validate_wpdb_query( 'Reading Order Bookings' );
        $locked   = $this->lock_bookings( array_map( 'intval', $ids ) );
        $by_id    = [];
        $children = [];
        foreach ( $locked as $child ) {
            $by_id[ (int) $child->booking_id ] = $child;
            $children[]                        = [
                'booking_id'     => (int) $child->booking_id,
                'total'          => self::minor( $child->total_amount ),
                'paid'           => self::minor( $child->paid_amount ),
                'refunded'       => self::refunded_of( $child ),
                'book_status'    => (string) $child->book_status,
                'payment_status' => (string) $child->payment_status,
            ];
        }
        $lines = OrderAllocation::move_excess( $children, (int) $booking->booking_id );
        if ( empty( $lines ) ) {
            return null;
        }

        $transaction = $this->transactions_service->insert(
            [
                'transaction_type'    => TransactionTypeEnum::ADJUSTMENT,
                'payable_type'        => Payable::ORDER,
                'payable_id'          => $order_id,
                'order_id'            => $order_id,
                'customer_id'         => null === $booking->customer_id ? null : (int) $booking->customer_id,
                'payment_gateway'     => PaymentGatewayEnum::MANUAL,
                'amount'              => Decimal::zero()->to_string(),
                'transaction_status'  => TransactionStatusEnum::SUCCEEDED,
                'transaction_message' => 'Excess moved to the order’s other dates',
                'transaction_meta'    => [
                    'trigger_by'      => $context['trigger_by'] ?? null,
                    'user_id'         => get_current_user_id(),
                    'from_booking_id' => (int) $booking->booking_id,
                ],
            ]
        );
        foreach ( $lines as $line ) {
            $this->move( (int) $transaction->transaction_id, $by_id[ $line['booking_id'] ], $line['amount'], $line['paid'], $line['payment_status'] );
        }
        return $transaction;
    }

    /**
     * A booking that still takes payments: payment status unpaid or incomplete. The status reads what was
     * received, so a refund never makes a booking owe.
     *
     * @param BookingModel $booking
     */
    public static function owes( BookingModel $booking ): bool {
        return in_array( $booking->payment_status, [ 'unpaid', 'incomplete' ], true );
    }

    /**
     * What a booking still owes, minor units: its total less what it received, never below 0. A refund
     * never raises it.
     *
     * @param BookingModel $booking
     */
    public static function due( BookingModel $booking ): int {
        return max( 0, self::minor( $booking->total_amount ) - self::minor( $booking->paid_amount ) - self::refunded_of( $booking ) );
    }

    /**
     * What went back of a booking, minor units. Until the upgrade step fills the column, a refund on a
     * front-end request or webhook reads the refund lines, which the step sums.
     *
     * @param BookingModel $booking
     */
    public static function refunded_of( BookingModel $booking ): int {
        if ( BookingModel::refunded_ready() ) {
            return self::minor( $booking->refunded_amount );
        }
        if ( ! TransactionLineModel::ready() ) {
            return 0;
        }
        global $wpdb;
        $lines        = TransactionLineModel::get_tablename();
        $transactions = TransactionModel::get_tablename();
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $sum = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COALESCE( SUM( l.amount ), 0 ) FROM $lines l JOIN $transactions t ON t.transaction_id = l.transaction_id
                WHERE l.booking_id = %d AND t.transaction_type = %s",
                (int) $booking->booking_id,
                TransactionTypeEnum::REFUND
            )
        );
        // phpcs:enable
        return - Decimal::from_string( (string) $sum )->to_minor_units();
    }

    /**
     * A booking amount in minor units; null (a column the upgrade hasn't added) reads 0.
     *
     * @param mixed $amount
     */
    private static function minor( $amount ): int {
        return Decimal::from_string( (string) ( $amount ?? '0' ) )->to_minor_units();
    }

    /**
     * Lock the bookings (inside a DB transaction) and read them fresh, in the given order. The locking
     * read is the read: under REPEATABLE READ a plain SELECT after the lock returns the transaction's
     * first snapshot, missing a payment another request committed meanwhile.
     *
     * @param int[] $booking_ids
     * @return BookingModel[]
     */
    public function lock_bookings( array $booking_ids ): array {
        if ( empty( $booking_ids ) ) {
            return [];
        }
        global $wpdb;
        $table        = BookingModel::get_tablename();
        $placeholders = implode( ', ', array_fill( 0, count( $booking_ids ), '%d' ) );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE booking_id IN ($placeholders) FOR UPDATE", $booking_ids ), ARRAY_A );
        $this->validate_wpdb_query( 'Locking Rows' );
        $by_id = [];
        foreach ( (array) $rows as $row ) {
            $by_id[ (int) $row['booking_id'] ] = BookingModel::init_from_data( $row );
        }
        return array_values( array_filter( array_map( fn( $id ) => $by_id[ (int) $id ] ?? null, $booking_ids ) ) );
    }

    /**
     * `payment.received` for a booking or order payment that just succeeded, with what each booking took.
     * It fires after COMMIT, and not at all when the write rolls back.
     *
     * @param TransactionModel $payment      As written: succeeded.
     * @param string           $payable_type
     * @param int              $payable_id
     * @param array            $changes      From move(), by booking_id.
     */
    private function received( TransactionModel $payment, string $payable_type, int $payable_id, array $changes ): void {
        if ( ! in_array( $payable_type, [ Payable::BOOKING, Payable::ORDER ], true ) ) {
            return;
        }
        $amounts = [];
        foreach ( $changes as $booking_id => $change ) {
            $took = Decimal::from_string( (string) $change['new']->paid_amount )->to_minor_units() - Decimal::from_string( (string) $change['old']->paid_amount )->to_minor_units();
            if ( $took > 0 ) {
                $amounts[ (int) $booking_id ] = Decimal::from_minor_units( $took )->to_string();
            }
        }
        // Money no booking took (they were paid already) has no appointment to show under.
        if ( ! $amounts ) {
            return;
        }
        $meta       = json_decode( (string) wp_json_encode( $payment->transaction_meta ), true );
        $meta       = is_array( $meta ) ? $meta : [];
        $trigger_by = (array) ( $meta['trigger_by'] ?? [] );
        TriggerService::get_instance()->record_trigger(
            TriggerCatalog::PAYMENT_RECEIVED,
            $payable_id,
            [
                'subject_type' => $payable_type,
                'order_id'     => Payable::ORDER === $payable_type ? $payable_id : null,
                'booking_ids'  => array_keys( $amounts ),
                'customer_id'  => null === $payment->customer_id ? null : (int) $payment->customer_id,
                'payment_id'   => (int) $payment->transaction_id,
                'gateway'      => (string) $payment->payment_gateway,
                'amounts'      => $amounts,
                'trigger_by'   => $trigger_by,
                'source'       => empty( $trigger_by ) ? 'payment-gateway' : null,
                'user_id'      => (int) ( $meta['user_id'] ?? 0 ),
            ]
        );
    }

    /**
     * Mark the transaction succeeded only if it is not already. A single conditional UPDATE, so two
     * deliveries of the same payment (webhook and redirect) apply it once, with or without a DB transaction.
     *
     * @param int $transaction_id
     */
    private function claim( int $transaction_id ): bool {
        global $wpdb;
        $table   = TransactionModel::get_tablename();
        $claimed = $wpdb->query(
            $wpdb->prepare(
                "UPDATE $table SET transaction_status = %s WHERE transaction_id = %d AND transaction_status <> %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                TransactionStatusEnum::SUCCEEDED,
                $transaction_id,
                TransactionStatusEnum::SUCCEEDED
            )
        );
        $this->validate_wpdb_query( 'Claiming Transaction' );
        return 1 === (int) $claimed;
    }

    /**
     * A refund row is applied once: from `created` or `processing` with no lines. A pending refund keeps
     * `processing`; its lines mark it applied, and the ledger's unique line key stops a second set.
     *
     * @param int  $transaction_id
     * @param bool $pending
     */
    private function claim_refund( int $transaction_id, bool $pending ): bool {
        global $wpdb;
        $table = TransactionModel::get_tablename();
        $lines = TransactionLineModel::get_tablename();
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $has_lines = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $lines WHERE transaction_id = %d", $transaction_id ) );
        $this->validate_wpdb_query( 'Reading Refund Lines' );
        if ( $has_lines > 0 ) {
            return false;
        }
        $open = [ TransactionStatusEnum::CREATED, TransactionStatusEnum::PROCESSING ];
        if ( $pending ) {
            $status = $wpdb->get_var( $wpdb->prepare( "SELECT transaction_status FROM $table WHERE transaction_id = %d FOR UPDATE", $transaction_id ) );
            $this->validate_wpdb_query( 'Reading Refund' );
            return in_array( $status, $open, true );
        }
        $claimed = $wpdb->query(
            $wpdb->prepare(
                "UPDATE $table SET transaction_status = %s WHERE transaction_id = %d AND transaction_status IN (%s, %s)",
                TransactionStatusEnum::SUCCEEDED,
                $transaction_id,
                $open[0],
                $open[1]
            )
        );
        // phpcs:enable
        $this->validate_wpdb_query( 'Claiming Refund' );
        return 1 === (int) $claimed;
    }

    /**
     * @param int            $transaction_id
     * @param BookingModel[] $bookings
     * @param int            $amount Minor units.
     */
    private function allocate( int $transaction_id, array $bookings, int $amount ): array {
        $by_id    = [];
        $children = [];
        foreach ( $bookings as $booking ) {
            $by_id[ (int) $booking->booking_id ] = $booking;
            $children[]                          = [
                'booking_id'     => (int) $booking->booking_id,
                'total'          => Decimal::from_string( (string) $booking->total_amount )->to_minor_units(),
                'paid'           => self::minor( $booking->paid_amount ),
                'refunded'       => self::refunded_of( $booking ),
                'book_status'    => (string) $booking->book_status,
                'payment_status' => (string) $booking->payment_status,
            ];
        }

        $changes = [];
        foreach ( OrderAllocation::allocate_payment( $children, $amount ) as $line ) {
            $booking                        = $by_id[ $line['booking_id'] ];
            $delta                          = $line['paid'] - Decimal::from_string( (string) $booking->paid_amount )->to_minor_units();
            $changes[ $line['booking_id'] ] = $this->move( $transaction_id, $booking, $delta, $line['paid'], $line['payment_status'] );
        }
        return $changes;
    }

    /**
     * The one write of a booking's payment fields, with the line that explains it. A zero move, or one
     * before the ledger is ready, writes no line.
     *
     * @param int          $transaction_id
     * @param BookingModel $booking Locked.
     * @param int          $delta   Minor units, signed.
     * @param int          $paid     The new paid amount, minor units.
     * @param string       $status
     * @param int|null     $refunded The new refunded amount, minor units; null leaves it.
     * @return array{old: BookingModel, new: BookingModel}
     */
    private function move( int $transaction_id, BookingModel $booking, int $delta, int $paid, string $status, ?int $refunded = null ): array {
        if ( 0 !== $delta && TransactionLineModel::ready() ) {
            $line = TransactionLineModel::insert(
                [
                    'transaction_id' => $transaction_id,
                    'booking_id'     => (int) $booking->booking_id,
                    'amount'         => Decimal::from_minor_units( $delta )->to_string(),
                ]
            );
            if ( null === $line ) {
                global $wpdb;
                throw new \Exception( esc_html( 'Error Saving Transaction Line: ' . $wpdb->last_error ) );
            }
        }
        $old    = clone $booking;
        $fields = [
            'paid_amount'    => Decimal::from_minor_units( $paid )->to_string(),
            'payment_status' => $status,
        ];
        // Before the upgrade adds the column, its step sums the refund lines written meanwhile.
        if ( null !== $refunded && BookingModel::refunded_ready() ) {
            $fields['refunded_amount'] = Decimal::from_minor_units( $refunded )->to_string();
        }
        $success = $booking->update( $fields );
        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Editing Data: ' . $wpdb->last_error ) );
        }
        return [
            'old' => $old,
            'new' => $booking,
        ];
    }
}
