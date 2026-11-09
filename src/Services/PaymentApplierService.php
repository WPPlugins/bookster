<?php
namespace Bookster\Services;

use Bookster\Features\Enums\TransactionStatusEnum;
use Bookster\Features\Order\OrderAllocation;
use Bookster\Features\Payment\Payable;
use Bookster\Features\Utils\Decimal;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\BookingModel;
use Bookster\Models\TransactionModel;

/**
 * Records a successful payment on what it paid for: allocates the amount across the payable's
 * bookings and marks the transaction succeeded. Every gateway write-back goes through here.
 *
 * A payment applies once: the transaction is claimed with one conditional UPDATE. Inside a DB
 * transaction the bookings are also locked, so concurrent payments on them do not lose updates.
 *
 * @method static PaymentApplierService get_instance()
 */
class PaymentApplierService extends BaseService {
    use SingletonTrait;

    /** @var BookingsService */
    private $bookings_service;
    /** @var TransactionsService */
    private $transactions_service;
    /** @var OrderGuardService */
    private $order_guard;

    protected function __construct() {
        $this->bookings_service     = BookingsService::get_instance();
        $this->transactions_service = TransactionsService::get_instance();
        $this->order_guard          = OrderGuardService::get_instance();
    }

    /**
     * @param TransactionModel $transaction
     * @param Payable          $payable
     * @return array<int, array{old: BookingModel, new: BookingModel}> Changed bookings by booking_id.
     */
    public function apply( TransactionModel $transaction, Payable $payable ): array {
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
            $changes = $this->allocate( $bookings, Decimal::from_string( (string) $transaction->amount )->to_minor_units() );
        }

        $link = Payable::ORDER === $payable->get_payable_type()
            ? [ 'order_id' => $payable->get_payable_id() ]
            : [ 'booking_id' => $payable->get_payable_id() ];
        $this->transactions_service->update( $transaction_id, [ 'transaction_status' => TransactionStatusEnum::SUCCEEDED ] + $link );

        return $changes;
    }

    /**
     * A booking that still takes payments: payment status unpaid or incomplete.
     *
     * @param BookingModel $booking
     */
    public static function owes( BookingModel $booking ): bool {
        return in_array( $booking->payment_status, [ 'unpaid', 'incomplete' ], true );
    }

    /**
     * Lock the bookings (inside a DB transaction) and read them fresh, in the given order.
     *
     * @param int[] $booking_ids
     * @return BookingModel[]
     */
    public function lock_bookings( array $booking_ids ): array {
        $this->lock( BookingModel::get_tablename(), 'booking_id', $booking_ids );
        return array_values( array_filter( array_map( [ BookingModel::class, 'find' ], $booking_ids ) ) );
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
     * @param BookingModel[] $bookings
     * @param int            $amount Minor units.
     */
    private function allocate( array $bookings, int $amount ): array {
        $by_id    = [];
        $children = [];
        foreach ( $bookings as $booking ) {
            $by_id[ (int) $booking->booking_id ] = $booking;
            $children[]                          = [
                'booking_id'     => (int) $booking->booking_id,
                'total'          => Decimal::from_string( (string) $booking->total_amount )->to_minor_units(),
                'paid'           => Decimal::from_string( (string) $booking->paid_amount )->to_minor_units(),
                'book_status'    => (string) $booking->book_status,
                'payment_status' => (string) $booking->payment_status,
            ];
        }

        $changes = [];
        foreach ( OrderAllocation::allocate_payment( $children, $amount ) as $line ) {
            $old                            = clone $by_id[ $line['booking_id'] ];
            $updated                        = $this->order_guard->as_order(
                function () use ( $line ) {
                    return $this->bookings_service->update(
                        $line['booking_id'],
                        [
                            'paid_amount'    => Decimal::from_minor_units( $line['paid'] )->to_string(),
                            'payment_status' => $line['payment_status'],
                        ]
                    );
                }
            );
            $changes[ $line['booking_id'] ] = [
                'old' => $old,
                'new' => $updated,
            ];
        }
        return $changes;
    }

    /**
     * SELECT … FOR UPDATE; a no-op outside a DB transaction.
     *
     * @param string $table
     * @param string $column
     * @param int[]  $ids
     */
    private function lock( string $table, string $column, array $ids ) {
        if ( empty( $ids ) ) {
            return;
        }
        global $wpdb;
        $placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $wpdb->get_col( $wpdb->prepare( "SELECT $column FROM $table WHERE $column IN ($placeholders) FOR UPDATE", $ids ) );
        $this->validate_wpdb_query( 'Locking Rows' );
    }
}
