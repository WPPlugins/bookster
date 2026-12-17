<?php
namespace Bookster\Services;

use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Enums\TransactionStatusEnum;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Order\OrderKinds;
use Bookster\Features\Order\OrderPolicy;
use Bookster\Features\Order\OrderStatus;
use Bookster\Features\Payment\OrderPayable;
use Bookster\Features\Record\RecordTypes;
use Bookster\Features\Utils\Decimal;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\OrderMetaModel;
use Bookster\Models\OrderModel;
use Bookster\Models\TransactionModel;
use Bookster\Features\Notice\TriggerCatalog;
use Bookster\Services\Orders\OrderGroupsTrait;
use Bookster\Services\Orders\OrderListDataTrait;

/**
 * Orders group bookings. Totals and statuses are derived from the bookings on every load; the
 * order row holds only who, where from, and its policy.
 *
 * Order-level writes run inside OrderGuardService::as_order() and must be called inside a DB
 * transaction (`exec_write`), so they are all-or-nothing.
 *
 * @method static OrdersService get_instance()
 */
class OrdersService extends BaseService {
    use SingletonTrait;
    use OrderGroupsTrait;
    use OrderListDataTrait;

    /** Set once the site has an order: its Orders page stays reachable after the add-on that made it goes. */
    public const HAS_ORDERS_OPTION = 'bookster_has_orders';
    /** @var BookingsService */
    private $bookings_service;
    /** @var AppointmentsService */
    private $appointments_service;
    /** @var TransactionsService */
    private $transactions_service;
    /** @var PaymentApplierService */
    private $payment_applier;
    /** @var OrderGuardService */
    private $order_guard;
    /** @var BookingEventService */
    private $booking_event_service;

    protected function __construct() {
        $this->bookings_service      = BookingsService::get_instance();
        $this->appointments_service  = AppointmentsService::get_instance();
        $this->transactions_service  = TransactionsService::get_instance();
        $this->payment_applier       = PaymentApplierService::get_instance();
        $this->order_guard           = OrderGuardService::get_instance();
        $this->booking_event_service = BookingEventService::get_instance();
    }

    /**
     * Insert the order row. Callers attach bookings (insert with `order_id` inside as_order()) and
     * then fire `fire_order_created`.
     *
     * @param array $attributes customer_id, source, kind, policy (registered; default `bookster_order_policy` for the kind).
     */
    public function create( array $attributes ): OrderModel {
        $kind = (string) ( $attributes['kind'] ?? '' );
        /**
         * The policy a new order of this kind gets, e.g. one whose bookings staff may reprice.
         *
         * @param string $policy
         * @param string $kind
         */
        $policy = $attributes['policy'] ?? apply_filters( 'bookster_order_policy', OrderPolicy::NEW_ORDER, $kind );
        if ( ! array_key_exists( $policy, $this->order_guard->policies() ) ) {
            throw new InvalidArgumentException( esc_html( "Unknown order policy: $policy" ) );
        }

        $order = OrderModel::insert(
            OrderModel::prepare_saved_data(
                [
                    'customer_id' => $attributes['customer_id'] ?? null,
                    'source'      => (string) ( $attributes['source'] ?? '' ),
                    'policy'      => $policy,
                    'kind'        => $kind,
                ]
            )
        );
        if ( null === $order ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Order: ' . $wpdb->last_error ) );
        }
        RecordRefsService::get_instance()->ensure( RecordTypes::ORDER, (int) $order->order_id );
        if ( ! get_option( self::HAS_ORDERS_OPTION ) ) {
            update_option( self::HAS_ORDERS_OPTION, 1 );
        }
        return $this->get_order( (int) $order->order_id );
    }

    public function get_order( int $order_id ): OrderModel {
        $order = OrderModel::find( $order_id );
        if ( ! $order ) {
            throw new NotFoundException( 'Order Not Found', ObjectTypeEnum::ORDER, $order_id );
        }
        return $order;
    }

    /**
     * @param array $args customer_id, source, kind (one or several), limit, offset, order_by, order. Newest first by default.
     * @return array[] OrderInfo arrays.
     */
    public function query( array $args ): array {
        $args = $this->prepare_where_args( OrderKinds::where_args( $args ) );
        if ( ! isset( $args['order_by'] ) ) {
            $args['order_by'] = 'order_id';
            $args['order']    = 'DESC';
        }
        $rows = OrderModel::create_where_builder( $args )->get();
        $this->validate_wpdb_query();

        $orders = array_map( [ OrderModel::class, 'init_from_data' ], $rows );
        return $this->to_infos( $orders );
    }

    public function count( array $args ): int {
        $count = OrderModel::count( $this->prepare_count_args( OrderKinds::where_args( $args ) ) );
        $this->validate_wpdb_query();
        return $count;
    }

    /**
     * @param int $order_id
     * @return array OrderDetails: OrderInfo plus the order's payments.
     */
    public function get_details( int $order_id ): array {
        $order = $this->get_order( $order_id );
        $info  = $this->to_infos( [ $order ] )[0];

        $booking_ids          = array_column( $info['bookings'], 'booking_id' );
        $info['transactions'] = array_map(
            function ( TransactionModel $transaction ) {
                return $transaction->to_client_array();
            },
            $this->get_transactions( $order_id, $booking_ids )
        );
        return $info;
    }

    /**
     * Staff record the remaining balance as paid: one manual transaction, allocated to the bookings.
     *
     * @param int   $order_id
     * @param array $context  trigger_by.
     */
    public function complete_payment( int $order_id, array $context ): array {
        $order = $this->get_order( $order_id );
        // Locked before reading the balance, so two clicks cannot both record it.
        $bookings = $this->payment_applier->lock_bookings(
            array_map(
                function ( $booking ) {
                    return (int) $booking->booking_id;
                },
                $this->get_bookings( $order_id )
            )
        );

        $rows = array_map(
            function ( $booking ) {
                return $booking->to_array();
            },
            $bookings
        );
        $open = false;
        foreach ( $rows as $row ) {
            $open = $open || OrderStatus::is_open( (string) $row['book_status'], (string) $row['payment_status'] );
        }
        $due = self::due_minor( $rows );
        if ( ! $open ) {
            throw new InvalidArgumentException( esc_html__( 'This order has no open booking to pay for.', 'bookster' ) );
        }
        if ( $due <= 0 ) {
            throw new InvalidArgumentException( esc_html__( 'This order is already paid.', 'bookster' ) );
        }

        $transaction = $this->transactions_service->insert(
            [
                'order_id'            => $order_id,
                'customer_id'         => $order->customer_id,
                'payment_gateway'     => PaymentGatewayEnum::MANUAL,
                'amount'              => Decimal::from_minor_units( $due )->to_string(),
                'transaction_status'  => TransactionStatusEnum::CREATED,
                'transaction_message' => 'Completed by staff',
                'transaction_meta'    => [ 'trigger_by' => $context['trigger_by'] ?? null ],
            ]
        );

        $old_appointments = $this->load_appointments( $bookings );
        $changes          = $this->payment_applier->apply( $transaction, new OrderPayable( $order, $bookings ) );
        $this->fire_booking_events( array_keys( $changes ), $bookings, $old_appointments, $context );
        $this->booking_event_service->fire_order_updated( $order, $context + [ 'action' => 'complete_payment' ] );

        return $this->get_details( $order_id );
    }

    /**
     * Approve every pending booking, or cancel every booking that is not canceled.
     *
     * @param int    $order_id
     * @param string $book_status   approved | canceled.
     * @param array  $context       trigger_by.
     * @param bool   $upcoming_only Leave bookings that already started (a customer cancel).
     */
    public function set_book_status( int $order_id, string $book_status, array $context, bool $upcoming_only = false ): array {
        if ( ! in_array( $book_status, [ BookStatusEnum::APPROVED, BookStatusEnum::CANCELED ], true ) ) {
            throw new InvalidArgumentException( esc_html( "Invalid book status: $book_status" ) );
        }
        $order    = $this->get_order( $order_id );
        $bookings = $this->get_bookings( $order_id );

        $from             = BookStatusEnum::APPROVED === $book_status ? [ BookStatusEnum::PENDING ] : [ BookStatusEnum::PENDING, BookStatusEnum::APPROVED ];
        $targets          = array_values(
            array_filter(
                $bookings,
                function ( $booking ) use ( $from ) {
                    return in_array( $booking->book_status, $from, true );
                }
            )
        );
        $old_appointments = $this->load_appointments( $targets );
        if ( $upcoming_only ) {
            $now     = wp_date( 'Y-m-d H:i:s' );
            $targets = array_values(
                array_filter(
                    $targets,
                    function ( $booking ) use ( $old_appointments, $now ) {
                        $appointment = $old_appointments[ (int) $booking->appointment_id ] ?? null;
                        return $appointment && $appointment->upcoming_until() >= $now;
                    }
                )
            );
        }
        if ( empty( $targets ) ) {
            return $this->get_details( $order_id );
        }

        $this->order_guard->as_order(
            function () use ( $targets, $book_status ) {
                foreach ( $targets as $booking ) {
                    $this->bookings_service->update( (int) $booking->booking_id, [ 'book_status' => $book_status ] );
                }
            }
        );

        $changed_ids = array_map(
            function ( $booking ) {
                return (int) $booking->booking_id;
            },
            $targets
        );
        TriggerService::get_instance()->within_order(
            $order_id,
            BookStatusEnum::APPROVED === $book_status ? TriggerCatalog::ORDER_APPROVED : TriggerCatalog::ORDER_CANCELED,
            function () use ( $changed_ids, $targets, $old_appointments, $context, $order, $book_status ) {
                $this->fire_booking_events( $changed_ids, $targets, $old_appointments, $context );
                $this->booking_event_service->fire_order_updated( $order, $context + [ 'action' => 'book_status_' . $book_status ] );
            }
        );

        return $this->get_details( $order_id );
    }

    /**
     * After bookings are deleted: remove orders left without bookings, with their metas. Their payments stay:
     * money rows outlive what they paid for, detached from the deleted ids.
     *
     * @param int[]|null $order_ids Orders that may have emptied; null checks every order (raw cascades).
     */
    public function delete_empty_orders( ?array $order_ids = null ) {
        if ( is_array( $order_ids ) && empty( $order_ids ) ) {
            $this->transactions_service->detach_orphans();
            return;
        }
        global $wpdb;
        $orders      = OrderModel::get_tablename();
        $order_metas = OrderMetaModel::get_tablename();
        $bookings    = BookingModel::get_tablename();

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $this->exec_wpdb_query(
            "DELETE ord, ord_meta
            FROM $orders AS ord
            LEFT JOIN $order_metas AS ord_meta ON ord_meta.order_id = ord.order_id
            WHERE NOT EXISTS ( SELECT 1 FROM $bookings AS booking WHERE booking.order_id = ord.order_id )"
            . ( is_array( $order_ids ) ? ' AND ' . OrderModel::build_in_query( array_map( 'intval', $order_ids ), '%d', 'order_id', 'ord' ) : '' ),
            'Deleting Empty Orders'
        );
        // phpcs:enable
        $this->transactions_service->detach_orphans();
        /** After empty orders were deleted, so rows filed under them can go too. */
        do_action( 'bookster_orders_deleted' );
    }

    /**
     * @param int $order_id
     * @return BookingModel[] The order's bookings, in booking order.
     */
    public function get_bookings( int $order_id ): array {
        $rows = BookingModel::create_where_builder(
            [
                'order_id' => $order_id,
                'order_by' => 'booking_id',
                'order'    => 'ASC',
            ]
        )->get();
        $this->validate_wpdb_query();
        return array_map( [ BookingModel::class, 'init_from_data' ], $rows );
    }

    /**
     * Per touched appointment: appointment_updated plus booking events, as a staff edit of that
     * appointment would fire them.
     *
     * @param int[]                        $changed_booking_ids
     * @param BookingModel[]               $bookings
     * @param array<int, AppointmentModel> $old_appointments
     * @param array                        $context
     */
    private function fire_booking_events( array $changed_booking_ids, array $bookings, array $old_appointments, array $context ) {
        if ( empty( $changed_booking_ids ) ) {
            return;
        }
        $touched = [];
        foreach ( $bookings as $booking ) {
            if ( in_array( (int) $booking->booking_id, $changed_booking_ids, true ) ) {
                $touched[ (int) $booking->appointment_id ] = true;
            }
        }
        foreach ( array_keys( $touched ) as $appointment_id ) {
            if ( ! isset( $old_appointments[ $appointment_id ] ) ) {
                continue;
            }
            $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
            $this->booking_event_service->fire_appointment_updated_and_booking_events( $appointment, $old_appointments[ $appointment_id ], $context );
        }
    }
}
