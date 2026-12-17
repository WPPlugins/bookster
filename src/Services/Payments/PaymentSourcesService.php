<?php
namespace Bookster\Services\Payments;

use Bookster\Features\Checkout\CheckoutAmount;
use Bookster\Features\Checkout\PaymentSource;
use Bookster\Features\Checkout\SourceCover;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Enums\PaymentStatusEnum;
use Bookster\Features\Enums\TransactionStatusEnum;
use Bookster\Features\Enums\TransactionTypeEnum;
use Bookster\Features\Errors\WpErrorException;
use Bookster\Features\Payment\BookingPayable;
use Bookster\Features\Payment\OrderPayable;
use Bookster\Features\Payment\Payable;
use Bookster\Features\Utils\Decimal;
use Bookster\Features\Utils\RandomUtils;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\BookingModel;
use Bookster\Models\TransactionLineModel;
use Bookster\Models\TransactionModel;
use Bookster\Services\BaseService;
use Bookster\Services\OrdersService;
use Bookster\Services\PaymentApplierService;
use Bookster\Services\TransactionsService;

/**
 * Payment sources at checkout and on cancel. Order in a booking request: quote() → inputs_of() → price →
 * cover_amount() → charge the rest → pay() before the gateway's row is applied → COMMIT.
 *
 * @method static PaymentSourcesService get_instance()
 */
class PaymentSourcesService extends BaseService {
    use SingletonTrait;

    /** @var PaymentApplierService */
    private $applier;
    /** @var TransactionsService */
    private $transactions;

    protected function __construct() {
        $this->applier      = PaymentApplierService::get_instance();
        $this->transactions = TransactionsService::get_instance();
    }

    /** @return PaymentSource[] By id, in registration order. */
    public function registered(): array {
        /**
         * Payment sources: what a customer already holds that pays before the gateway, e.g. a package.
         *
         * @param PaymentSource[] $sources
         */
        $sources = (array) apply_filters( 'bookster_payment_sources', [] );
        $by_id   = [];
        foreach ( $sources as $source ) {
            if ( $source instanceof PaymentSource ) {
                $by_id[ $source->id() ] = $source;
            }
        }
        return $by_id;
    }

    /**
     * @param array[]  $inputs      Prepared booking requests, one per date.
     * @param int|null $customer_id Null for a guest.
     * @param string[] $opt_ins     Source ids the client ticked.
     * @param bool     $required    A booking, not a preview: an opted-in source that no longer fits refuses
     *                              it (409 `payment_source_changed`), so it is never priced in full silently.
     * @return SourceCover[] Each opted-in source that fits, each seeing the previous one's inputs.
     * @throws WpErrorException 403 `payment_source_login` for a guest, 400 `payment_source_unknown`.
     */
    public function quote( array $inputs, ?int $customer_id, array $opt_ins, bool $required = false ): array {
        $opt_ins = array_values( array_unique( array_filter( $opt_ins, 'is_string' ) ) );
        if ( [] === $opt_ins ) {
            return [];
        }
        if ( null === $customer_id ) {
            throw new WpErrorException( new \WP_Error( 'payment_source_login', __( 'Log in to use what your account holds, such as a package.', 'bookster' ), [ 'status' => 403 ] ) );
        }
        $registered = $this->registered();
        $unknown    = array_diff( $opt_ins, array_keys( $registered ) );
        if ( [] !== $unknown ) {
            throw new WpErrorException( new \WP_Error( 'payment_source_unknown', __( 'This way to pay is not available.', 'bookster' ), [ 'status' => 400 ] ) );
        }

        $covers = [];
        foreach ( $registered as $id => $source ) {
            if ( ! in_array( $id, $opt_ins, true ) ) {
                continue;
            }
            $cover = $source->quote( $inputs, $customer_id );
            if ( null !== $cover ) {
                $covers[] = $cover;
                $inputs   = $cover->inputs;
            } elseif ( $required ) {
                throw new WpErrorException( new \WP_Error( 'payment_source_changed', __( 'What your account holds can no longer pay for this booking. Please check the amount and confirm again.', 'bookster' ), [ 'status' => 409 ] ) );
            }
        }
        return $covers;
    }

    /**
     * @param array[]       $inputs
     * @param SourceCover[] $covers
     * @return array[] The last cover's inputs, or $inputs.
     */
    public function inputs_of( array $inputs, array $covers ): array {
        return [] === $covers ? $inputs : end( $covers )->inputs;
    }

    /**
     * @param CheckoutAmount $amount Priced from inputs_of().
     * @param SourceCover[]  $covers
     */
    public function cover_amount( CheckoutAmount $amount, array $covers ): CheckoutAmount {
        if ( [] === $covers ) {
            return $amount;
        }
        $covered = [];
        foreach ( $covers as $cover ) {
            foreach ( $cover->covered as $index => $minor ) {
                $covered[ $index ] = ( $covered[ $index ] ?? 0 ) + (int) $minor;
            }
        }
        return $amount->with_covered( $covered );
    }

    /**
     * Each cover's redeem() and its payment row, applied with the covered amount per booking. In the
     * caller's DB transaction, before the gateway's row is applied.
     *
     * @param SourceCover[]  $covers
     * @param BookingModel[] $bookings    By date index.
     * @param Payable        $payable     The booking, or the order of a series.
     * @param int            $customer_id
     * @param array          $actor
     * @return TransactionModel[]
     */
    public function pay( array $covers, array $bookings, Payable $payable, int $customer_id, array $actor ): array {
        $registered = $this->registered();
        $rows       = [];
        foreach ( $covers as $cover ) {
            $source      = $registered[ $cover->source ];
            $booking_ids = array_map( fn( $booking ) => (int) $booking->booking_id, array_values( $bookings ) );
            // A free package's appointment is used though it pays nothing: no payment row then.
            $source->redeem( $cover, $booking_ids, $actor );
            if ( $cover->covered_minor() <= 0 ) {
                continue;
            }

            $split = [];
            foreach ( $cover->covered as $index => $minor ) {
                if ( $minor > 0 ) {
                    $split[ $booking_ids[ $index ] ] = (int) $minor;
                }
            }
            $first = array_values( $bookings )[0];
            $row   = $this->transactions->insert(
                [
                    'customer_id'           => $customer_id,
                    'appointment_id'        => (int) $first->appointment_id,
                    'payment_gateway'       => $source->gateway_id(),
                    'amount'                => Decimal::from_minor_units( $cover->covered_minor() )->to_string(),
                    'transaction_status'    => TransactionStatusEnum::PROCESSING,
                    'transaction_secret_id' => RandomUtils::gen_unique_id(),
                    'transaction_meta'      => $cover->meta + [ 'trigger_by' => $actor['trigger_by'] ?? null ],
                ]
            );
            $this->applier->apply_split( $row, $payable, $split );
            $rows[] = TransactionModel::find( (int) $row->transaction_id );
        }//end foreach
        return $rows;
    }

    /**
     * The booking went to canceled, or is about to be deleted: each source payment on it that its source
     * takes back is refunded on this booking, key `return:<booking_id>`; a source that paid nothing on it is
     * asked too (a free package's appointment). In the caller's DB transaction.
     *
     * @param BookingModel $booking
     * @param array        $actor
     * @return TransactionModel[] The refund rows written.
     */
    public function on_cancel( BookingModel $booking, array $actor ): array {
        $sources = $this->registered();
        if ( [] === $sources || ! TransactionLineModel::ready() ) {
            return [];
        }
        $booking_id = (int) $booking->booking_id;
        $key        = 'return:' . $booking_id;
        $refunds    = [];
        foreach ( $sources as $source ) {
            $payments = $this->source_payments( $booking_id, $source->gateway_id() );
            if ( [] === $payments ) {
                $source->give_back( $booking, null, $actor );
                continue;
            }
            foreach ( $payments as $payment ) {
                $refund = $this->give_back_payment( $source, $booking, $payment, $key, $actor );
                if ( null !== $refund ) {
                    $refunds[] = $refund;
                }
            }
        }
        return $refunds;
    }

    /**
     * @param PaymentSource    $source
     * @param BookingModel     $booking
     * @param TransactionModel $payment
     * @param string           $key
     * @param array            $actor
     */
    private function give_back_payment( PaymentSource $source, BookingModel $booking, TransactionModel $payment, string $key, array $actor ): ?TransactionModel {
        $booking_id = (int) $booking->booking_id;
        $left       = (int) ( $this->applier->refundable( $payment )[ $booking_id ] ?? 0 );
        if ( $left <= 0 || $this->has_refund( (int) $payment->transaction_id, $key ) || ! $source->give_back( $booking, $payment, $actor ) ) {
            return null;
        }
        $payable = $payment->payable_ref();
        $row     = $this->transactions->insert(
            [
                'transaction_type'      => TransactionTypeEnum::REFUND,
                'parent_id'             => (int) $payment->transaction_id,
                'payable_type'          => $payable['type'] ?? null,
                'payable_id'            => $payable['id'] ?? null,
                'booking_id'            => $booking_id,
                'appointment_id'        => (int) $booking->appointment_id,
                'order_id'              => (int) $booking->order_id > 0 ? (int) $booking->order_id : null,
                'customer_id'           => $payment->customer_id,
                'payment_gateway'       => (string) $payment->payment_gateway,
                'amount'                => Decimal::from_minor_units( -$left )->to_string(),
                'transaction_status'    => TransactionStatusEnum::PROCESSING,
                'transaction_secret_id' => $key,
                'transaction_message'   => 'Returned on cancel',
                'transaction_meta'      => [
                    'split'      => [ $booking_id => $left ],
                    'trigger_by' => $actor['trigger_by'] ?? null,
                ],
            ]
        );
        $this->applier->apply_refund( $row, [ $booking_id => $left ] );
        return TransactionModel::find( (int) $row->transaction_id );
    }

    /**
     * A booking staff create with payment sources ticked (`paymentSources` on its input): repriced and paid
     * by the sources, for the booking's own customer. In the caller's DB transaction.
     *
     * @param int      $service_id
     * @param array    $booking_attrs With `customer_id`, `booking_details`, `total_amount`; may carry `paymentSources`.
     * @param callable $insert        Inserts the booking attrs and returns the BookingModel.
     * @param array    $actor
     * @return BookingModel
     */
    public function insert_staff_booking( int $service_id, array $booking_attrs, callable $insert, array $actor ): BookingModel {
        $opt_ins = $booking_attrs['paymentSources'] ?? [];
        unset( $booking_attrs['paymentSources'] );
        if ( ! is_array( $opt_ins ) || [] === $opt_ins ) {
            return $insert( $booking_attrs );
        }
        $customer_id = (int) ( $booking_attrs['customer_id'] ?? 0 );
        if ( $customer_id <= 0 ) {
            throw new WpErrorException( new \WP_Error( 'payment_source_customer', __( 'Pick the customer whose package pays for this booking.', 'bookster' ), [ 'status' => 400 ] ) );
        }
        $input = [
            'apptInput'    => [ 'service_id' => $service_id ],
            'bookingInput' => [
                'booking_details' => $booking_attrs['booking_details'] ?? [],
                'total_amount'    => (string) ( $booking_attrs['total_amount'] ?? '0' ),
            ],
            'orderItem'    => [
                'index'  => 0,
                'count'  => 1,
                'visits' => 'one',
            ],
        ];
        // A series' later dates may run past the appointments left and are paid as usual.
        $covers = $this->quote( [ $input ], $customer_id, $opt_ins, empty( $booking_attrs['order_id'] ) );
        if ( [] === $covers ) {
            return $insert( $booking_attrs );
        }
        // The sources pay; what staff typed as paid no longer applies.
        $priced   = $this->inputs_of( [ $input ], $covers )[0]['bookingInput'];
        $booking  = $insert(
            array_merge(
                $booking_attrs,
                [
                    'booking_details' => $priced['booking_details'],
                    'total_amount'    => $priced['total_amount'],
                    'paid_amount'     => '0',
                    'payment_status'  => PaymentStatusEnum::INCOMPLETE,
                ]
            )
        );
        $order_id = (int) $booking->order_id;
        $payable  = $order_id > 0
            ? new OrderPayable( OrdersService::get_instance()->get_order( $order_id ), [ $booking ] )
            : new BookingPayable( $booking );
        $this->pay( $covers, [ $booking ], $payable, $customer_id, $actor );
        return BookingModel::find( (int) $booking->booking_id );
    }

    /** @param string $gateway_id */
    public function is_source_gateway( string $gateway_id ): bool {
        if ( PaymentGatewayEnum::PACKAGE === $gateway_id ) {
            return true;
        }
        foreach ( $this->registered() as $source ) {
            if ( $source->gateway_id() === $gateway_id ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Succeeded payments of one source that gave this booking a line.
     *
     * @param int    $booking_id
     * @param string $gateway_id
     * @return TransactionModel[]
     */
    private function source_payments( int $booking_id, string $gateway_id ): array {
        global $wpdb;
        $transactions = TransactionModel::get_tablename();
        $lines        = TransactionLineModel::get_tablename();
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT t.* FROM $transactions t JOIN $lines l ON l.transaction_id = t.transaction_id
                WHERE l.booking_id = %d AND l.amount > 0 AND t.transaction_type = %s AND t.transaction_status = %s AND t.payment_gateway = %s
                ORDER BY t.transaction_id FOR UPDATE",
                $booking_id,
                TransactionTypeEnum::PAYMENT,
                TransactionStatusEnum::SUCCEEDED,
                $gateway_id
            ),
            ARRAY_A
        );
        // phpcs:enable
        $this->validate_wpdb_query( 'Reading Source Payments' );
        return array_map( [ TransactionModel::class, 'init_from_data' ], (array) $rows );
    }

    /**
     * @param int    $payment_id
     * @param string $key
     */
    private function has_refund( int $payment_id, string $key ): bool {
        global $wpdb;
        $table = TransactionModel::get_tablename();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $id = $wpdb->get_var( $wpdb->prepare( "SELECT transaction_id FROM $table WHERE parent_id = %d AND transaction_type = %s AND transaction_secret_id = %s FOR UPDATE", $payment_id, TransactionTypeEnum::REFUND, $key ) );
        $this->validate_wpdb_query( 'Reading Source Refund' );
        return null !== $id;
    }
}
