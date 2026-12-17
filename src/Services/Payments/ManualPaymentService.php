<?php
namespace Bookster\Services\Payments;

use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Enums\TransactionStatusEnum;
use Bookster\Features\Enums\TransactionTypeEnum;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Payment\BookingPayable;
use Bookster\Features\Payment\ManualPaymentEdit;
use Bookster\Features\Utils\Decimal;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\TransactionModel;
use Bookster\Services\AppointmentsService;
use Bookster\Services\BaseService;
use Bookster\Services\BookingEventService;
use Bookster\Services\PaymentApplierService;
use Bookster\Services\TransactionsService;

/**
 * Staff money on a single booking (not an order's): a payment taken at the desk, and a correction of Paid.
 * Callers run these inside a DB transaction, so the booking lock holds until COMMIT.
 *
 * @method static ManualPaymentService get_instance()
 */
class ManualPaymentService extends BaseService {
    use SingletonTrait;

    /** @var PaymentApplierService */
    private $applier;
    /** @var TransactionsService */
    private $transactions;

    protected function __construct() {
        $this->applier      = PaymentApplierService::get_instance();
        $this->transactions = TransactionsService::get_instance();
    }

    /**
     * A manual payment of up to what is due, refundable like any payment.
     *
     * @param int    $booking_id
     * @param string $amount  Decimal string.
     * @param string $note    Shown in the payment history.
     * @param string $key     Made once per dialog: a resent request returns the first row.
     * @param array  $context trigger_by.
     * @throws InvalidArgumentException For an order's booking, a booking that takes no payments, or an amount above Due.
     */
    public function record( int $booking_id, string $amount, string $note, string $key, array $context ): TransactionModel {
        ManualPaymentEdit::require_paid_amount( $amount );
        $minor = Decimal::from_string( $amount )->to_minor_units();
        if ( $minor <= 0 ) {
            throw new InvalidArgumentException( esc_html__( 'Enter an amount above 0.', 'bookster' ) );
        }
        $booking = $this->lock_single( $booking_id );
        // After the booking lock, the first request has committed its row; the locking read sees it even
        // when this transaction's snapshot is older.
        $first = $this->recorded_with( $booking_id, $key );
        if ( null !== $first ) {
            return $first;
        }
        // The lock is the read: a record that just committed has already lowered Due.
        $due = PaymentApplierService::due( $booking );
        if ( ! PaymentApplierService::owes( $booking ) || 'canceled' === $booking->book_status || $due <= 0 ) {
            throw new InvalidArgumentException( esc_html__( 'Nothing is due on this appointment.', 'bookster' ) );
        }
        if ( $minor > $due ) {
            throw new InvalidArgumentException(
                esc_html(
                    sprintf(
                        /* translators: %s: amount due */
                        __( 'Only %s is due. Record that or less.', 'bookster' ),
                        Decimal::from_minor_units( $due )->to_string()
                    )
                )
            );
        }

        $transaction = $this->transactions->insert(
            [
                'booking_id'          => (int) $booking->booking_id,
                'appointment_id'      => (int) $booking->appointment_id,
                'customer_id'         => null === $booking->customer_id ? null : (int) $booking->customer_id,
                'payment_gateway'     => PaymentGatewayEnum::MANUAL,
                'amount'              => Decimal::from_minor_units( $minor )->to_string(),
                'transaction_status'  => TransactionStatusEnum::CREATED,
                'transaction_message' => 'Recorded by staff',
                'transaction_meta'    => self::meta( $context ) + [
                    'note' => trim( $note ),
                    'key'  => $key,
                ],
            ]
        );
        $old         = AppointmentsService::get_instance()->find_by_id_with_info( (int) $booking->appointment_id );
        $this->applier->apply( $transaction, new BookingPayable( $booking ) );
        $this->fire( $old, $context + [ 'action' => 'record_payment' ] );
        return TransactionModel::find( (int) $transaction->transaction_id );
    }

    /**
     * @param int    $booking_id
     * @param string $key
     */
    private function recorded_with( int $booking_id, string $key ): ?TransactionModel {
        global $wpdb;
        $table = TransactionModel::get_tablename();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE booking_id = %d AND payment_gateway = %s AND transaction_meta LIKE %s ORDER BY transaction_id LIMIT 1 FOR UPDATE", $booking_id, PaymentGatewayEnum::MANUAL, '%' . $wpdb->esc_like( '"key":' . wp_json_encode( $key ) ) . '%' ), ARRAY_A );
        $this->validate_wpdb_query( 'Loading Recorded Payment' );
        return $row ? TransactionModel::init_from_data( $row ) : null;
    }

    /**
     * What a new single booking was paid when it was created ("Paid now"), as a manual payment. Not
     * capped at the total: the REST API took any paid amount on create before.
     *
     * @param BookingModel $booking Just inserted, paid 0.
     * @param string       $amount  Decimal string above 0.
     * @param array        $context trigger_by.
     */
    public function pay_on_create( BookingModel $booking, string $amount, array $context ): void {
        $transaction = $this->transactions->insert(
            [
                'booking_id'          => (int) $booking->booking_id,
                'appointment_id'      => (int) $booking->appointment_id,
                'customer_id'         => null === $booking->customer_id ? null : (int) $booking->customer_id,
                'payment_gateway'     => PaymentGatewayEnum::MANUAL,
                'amount'              => Decimal::from_string( $amount )->to_string(),
                'transaction_status'  => TransactionStatusEnum::CREATED,
                'transaction_message' => 'Paid when booked',
                'transaction_meta'    => self::meta( $context ),
            ]
        );
        $this->applier->apply( $transaction, new BookingPayable( $booking ) );
    }

    /**
     * Sets Paid by hand: an adjustment row with its reason, no payment or refund.
     *
     * @param int    $booking_id
     * @param string $paid_amount Decimal string.
     * @param string $reason      Required.
     * @param array  $context     trigger_by.
     * @return TransactionModel|null Null before the ledger update finishes: Paid moves with no row.
     * @throws InvalidArgumentException For an order's booking, no reason, or no change.
     */
    public function correct( int $booking_id, string $paid_amount, string $reason, array $context ): ?TransactionModel {
        $reason = trim( $reason );
        if ( '' === $reason ) {
            throw new InvalidArgumentException( esc_html__( 'Say why Paid is corrected.', 'bookster' ) );
        }
        ManualPaymentEdit::require_paid_amount( $paid_amount );
        $booking = $this->lock_single( $booking_id );
        if ( Decimal::from_string( $paid_amount )->to_minor_units() === Decimal::from_string( (string) $booking->paid_amount )->to_minor_units() ) {
            throw new InvalidArgumentException( esc_html__( 'Paid is already that amount.', 'bookster' ) );
        }
        $old         = AppointmentsService::get_instance()->find_by_id_with_info( (int) $booking->appointment_id );
        $transaction = $this->applier->adjust( $booking, $paid_amount, $context + [ 'reason' => $reason ] );
        $this->fire( $old, $context + [ 'action' => 'correct_paid' ] );
        return $transaction;
    }

    /**
     * A booking's adjustments, oldest first, for its payment history. `reason` is null for one set
     * through the booking's paid_amount field, which takes none.
     *
     * @param int $booking_id
     * @return array<int, array{transaction_id: int, created_at: string, amount: string, reason: string|null}>
     */
    public function adjustments_of( int $booking_id ): array {
        global $wpdb;
        $table = TransactionModel::get_tablename();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE transaction_type = %s AND booking_id = %d ORDER BY transaction_id", TransactionTypeEnum::ADJUSTMENT, $booking_id ), ARRAY_A );
        $this->validate_wpdb_query( 'Loading Adjustments' );
        return array_map(
            function ( $row ) {
                $meta   = json_decode( (string) $row['transaction_meta'], true );
                $reason = is_array( $meta ) ? trim( (string) ( $meta['reason'] ?? '' ) ) : '';
                return [
                    'transaction_id' => (int) $row['transaction_id'],
                    'created_at'     => (string) $row['created_at'],
                    'amount'         => Decimal::from_string( (string) $row['amount'] )->to_string(),
                    'reason'         => '' !== $reason ? $reason : null,
                ];
            },
            (array) $rows
        );
    }

    /**
     * @param int $booking_id
     * @throws NotFoundException For a deleted booking.
     * @throws InvalidArgumentException For an order's booking.
     */
    private function lock_single( int $booking_id ): BookingModel {
        $locked = $this->applier->lock_bookings( [ $booking_id ] );
        if ( empty( $locked ) ) {
            throw new NotFoundException( 'Booking Not Found', ObjectTypeEnum::BOOKING, $booking_id );
        }
        if ( (int) $locked[0]->order_id > 0 ) {
            throw new InvalidArgumentException( esc_html__( 'This appointment is paid through its order.', 'bookster' ) );
        }
        return $locked[0];
    }

    private function fire( AppointmentModel $old_appointment, array $context ): void {
        $appointment = AppointmentsService::get_instance()->find_by_id_with_info( (int) $old_appointment->appointment_id );
        BookingEventService::get_instance()->fire_appointment_updated_and_booking_events( $appointment, $old_appointment, $context + [ 'trigger_by' => [] ] );
    }

    private static function meta( array $context ): array {
        return [
            'trigger_by' => $context['trigger_by'] ?? null,
            'user_id'    => get_current_user_id(),
        ];
    }
}
