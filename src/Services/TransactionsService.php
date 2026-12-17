<?php
namespace Bookster\Services;

use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Enums\TransactionStatusEnum;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\OrderModel;
use Bookster\Models\TransactionModel;
use Bookster\Features\Errors\NotFoundException;

/**
 * Logic for Transaction Models
 *
 * @method static TransactionsService get_instance()
 */
class TransactionsService extends BaseService {
    use SingletonTrait;

    /** @var AssignmentsService */
    private $assignments_service;
    /** @var BookingsService */
    private $bookings_service;

    protected function __construct() {
        $this->assignments_service = AssignmentsService::get_instance();
        $this->bookings_service    = BookingsService::get_instance();
    }

    /**
     * @param int $transaction_id
     * @return TransactionModel
     */
    public function get_by_id( int $transaction_id ) {
        $transaction = TransactionModel::find( $transaction_id );
        if ( ! $transaction ) {
            throw new NotFoundException( 'Transaction Not Found', ObjectTypeEnum::TRANSACTION, $transaction_id );
        }
        return $transaction;
    }

    /**
     * @param int $appointment_id
     * @return TransactionModel[]
     */
    public function get_by_appt_id( $appointment_id ) {
        return TransactionModel::where( [ 'appointment_id' => $appointment_id ] );
    }

    /**
     * @param int $appointment_id
     * @param int $customer_id
     * @return TransactionModel[]
     */
    public function get_by_customer_id( $appointment_id, $customer_id ) {
        return TransactionModel::where(
            [
                'appointment_id' => $appointment_id,
                'customer_id'    => $customer_id,
            ]
        );
    }

    /**
     * @param string $transaction_secret_id
     * @return TransactionModel[]
     */
    public function get_by_transaction_secret_id( $transaction_secret_id ) {
        return TransactionModel::where( [ 'transaction_secret_id' => $transaction_secret_id ] );
    }

    public function insert( array $attributes ): TransactionModel {
        $transaction = TransactionModel::insert( TransactionModel::prepare_saved_data( $attributes ) );
        if ( is_null( $transaction ) ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Transaction: ' . $wpdb->last_error ) );
        }
        return $transaction;
    }

    public function update( int $transaction_id, array $data ): TransactionModel {
        $transaction = TransactionModel::find( $transaction_id );
        if ( ! $transaction ) {
            throw new NotFoundException( 'Transaction Not Found', ObjectTypeEnum::TRANSACTION, $transaction_id );
        }

        $success = $transaction->update( TransactionModel::prepare_saved_data( $data ) );
        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Transaction: ' . $wpdb->last_error ) );
        }
        return $transaction;
    }

    /**
     * After a delete: rows of deleted appointments, bookings and orders keep their money and lines but lose
     * those ids, which MySQL 5.7 can give a new record after a restart, so a new record never shows them. A
     * payment still pending loses its payable too: if it completes, it is refunded, not applied to a record
     * that reused the id.
     */
    public function detach_orphans() {
        global $wpdb;
        $transactions = TransactionModel::get_tablename();
        $links        = [
            'appointment_id' => AppointmentModel::get_tablename(),
            'booking_id'     => BookingModel::get_tablename(),
            'order_id'       => OrderModel::get_tablename(),
        ];
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        foreach ( $links as $column => $table ) {
            $this->exec_wpdb_query(
                "UPDATE $transactions t LEFT JOIN $table r ON r.$column = t.$column
                SET t.$column = NULL WHERE t.$column IS NOT NULL AND r.$column IS NULL",
                'Detaching Payments'
            );
        }
        $bookings = $links['booking_id'];
        $orders   = $links['order_id'];
        $this->exec_wpdb_query(
            $wpdb->prepare(
                "UPDATE $transactions t
                LEFT JOIN $bookings b ON t.payable_type = 'booking' AND b.booking_id = t.payable_id
                LEFT JOIN $orders o ON t.payable_type = 'order' AND o.order_id = t.payable_id
                SET t.payable_type = NULL, t.payable_id = NULL
                WHERE t.transaction_status IN ( %s, %s ) AND t.payable_type IN ( 'booking', 'order' )
                    AND b.booking_id IS NULL AND o.order_id IS NULL",
                TransactionStatusEnum::CREATED,
                TransactionStatusEnum::PROCESSING
            ),
            'Detaching Pending Payments'
        );
        // phpcs:enable
    }
}
