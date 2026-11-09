<?php
namespace Bookster\Services;

use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Enums\TransactionStatusEnum;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Order\OrderGroup;
use Bookster\Features\Order\OrderKinds;
use Bookster\Features\Order\OrderPolicy;
use Bookster\Features\Order\OrderStatus;
use Bookster\Features\Payment\OrderPayable;
use Bookster\Features\Utils\Decimal;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\Database\QueryBuilder;
use Bookster\Models\Database\ChildRows;
use Bookster\Models\AgentModel;
use Bookster\Models\AppointmentModel;
use Bookster\Models\AssignmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\CustomerModel;
use Bookster\Models\OrderMetaModel;
use Bookster\Models\OrderModel;
use Bookster\Models\TransactionModel;
use Bookster\Features\Notice\TriggerCatalog;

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

    /** Set once the site has an order: its Orders page stays reachable after the add-on that made it goes. */
    public const HAS_ORDERS_OPTION = 'bookster_has_orders';
    use SingletonTrait;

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
        $policy = $attributes['policy'] ?? apply_filters( 'bookster_order_policy', OrderPolicy::DEFAULT, $kind );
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
     * @param array $args customer_id, source, limit, offset, order_by, order. Newest first by default.
     * @return array[] OrderInfo arrays.
     */
    public function query( array $args ): array {
        $args = $this->prepare_where_args( $args );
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
        $count = OrderModel::count( $this->prepare_count_args( $args ) );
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
     * After bookings are deleted: remove orders left without bookings, with their metas and payments.
     *
     * @param int[]|null $order_ids Orders that may have emptied; null checks every order (raw cascades).
     */
    public function delete_empty_orders( ?array $order_ids = null ) {
        if ( is_array( $order_ids ) && empty( $order_ids ) ) {
            return;
        }
        global $wpdb;
        $orders       = OrderModel::get_tablename();
        $order_metas  = OrderMetaModel::get_tablename();
        $bookings     = BookingModel::get_tablename();
        $transactions = TransactionModel::get_tablename();

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $this->exec_wpdb_query(
            "DELETE ord, ord_meta, ord_transaction
            FROM $orders AS ord
            LEFT JOIN $order_metas AS ord_meta ON ord_meta.order_id = ord.order_id
            LEFT JOIN $transactions AS ord_transaction ON ord_transaction.order_id = ord.order_id
            WHERE NOT EXISTS ( SELECT 1 FROM $bookings AS booking WHERE booking.order_id = ord.order_id )"
            . ( is_array( $order_ids ) ? ' AND ' . OrderModel::build_in_query( array_map( 'intval', $order_ids ), '%d', 'order_id', 'ord' ) : '' ),
            'Deleting Empty Orders'
        );
        // phpcs:enable
    }

    /**
     * Names of these agents, so a grouped row can say who does each part.
     *
     * @param int[] $agent_ids
     * @return array<int, string> Agent id => "First Last".
     */
    private function agent_names( array $agent_ids ): array {
        $agent_ids = array_values( array_unique( array_map( 'intval', $agent_ids ) ) );
        if ( empty( $agent_ids ) ) {
            return [];
        }
        $rows = AgentModel::create_where_builder(
            [
                'in_args' => [
                    'agent_id' => [
                        'values'      => $agent_ids,
                        'placeholder' => '%d',
                    ],
                ],
            ]
        )->select( 'agent_id, first_name, last_name' )->get( ARRAY_A );
        $this->validate_wpdb_query();
        $names = [];
        foreach ( (array) $rows as $row ) {
            $names[ (int) $row['agent_id'] ] = trim( $row['first_name'] . ' ' . $row['last_name'] );
        }
        return $names;
    }

    /**
     * OrderGroup per order of a grouped kind; other orders are left out.
     *
     * @param int[] $order_ids
     * @param array $scope     `agent_id`: only that agent's appointments; `customer_id`: only that customer's bookings.
     * @return array<int, array> By order id.
     */
    public function groups_of( array $order_ids, array $scope = [] ): array {
        $kinds     = OrderKinds::grouped();
        $order_ids = array_values( array_unique( array_map( 'intval', $order_ids ) ) );
        if ( empty( $kinds ) || empty( $order_ids ) ) {
            return [];
        }
        $rows = OrderModel::create_where_builder(
            [
                'in_args' => [
                    'order_id' => [
                        'values'      => $order_ids,
                        'placeholder' => '%d',
                    ],
                    'kind'     => [
                        'values'      => $kinds,
                        'placeholder' => '%s',
                    ],
                ],
            ]
        )->get();
        $this->validate_wpdb_query();
        $kind_of = array_column( (array) $rows, 'kind', 'order_id' );
        if ( empty( $kind_of ) ) {
            return [];
        }

        $agent_id    = $scope['agent_id'] ?? null;
        $customer_id = $scope['customer_id'] ?? null;
        $children    = array_fill_keys( array_keys( $kind_of ), [] );
        foreach ( $this->query_children( array_keys( $kind_of ) ) as $child ) {
            if ( ( null === $agent_id || in_array( (int) $agent_id, $child['appointment']['agent_ids'], true ) )
                && ( null === $customer_id || (int) $customer_id === $child['customer_id'] ) ) {
                $children[ $child['order_id'] ][] = $child;
            }
        }
        $orders_of = $this->orders_by_appointment( array_merge( ...array_values( array_map( fn( $c ) => array_column( array_column( $c, 'appointment' ), 'appointment_id' ), $children ) ) ) );

        $agent_ids = [];
        foreach ( $children as $order_children ) {
            foreach ( $order_children as $child ) {
                $agent_ids = array_merge( $agent_ids, $child['appointment']['agent_ids'] ?? [] );
            }
        }
        $agent_names = $this->agent_names( $agent_ids );
        $groups      = [];
        $registered  = OrderKinds::registered();
        foreach ( $children as $order_id => $order_children ) {
            $shared = [];
            foreach ( $order_children as $child ) {
                $appt_id = (int) $child['appointment']['appointment_id'];
                if ( [ (int) $order_id ] !== ( $orders_of[ $appt_id ] ?? [] ) ) {
                    $shared[] = $appt_id;
                }
            }
            $groups[ $order_id ]           = OrderGroup::of( $order_id, (string) $kind_of[ $order_id ], $order_children, $shared, $agent_names );
            $groups[ $order_id ]['visits'] = $registered[ (string) $kind_of[ $order_id ] ]['visits'] ?? OrderKinds::VISITS_EACH_BOOKING;
        }

        /**
         * Orders shown as one list row, by order id. An add-on may give one a `name` (e.g. its
         * bundle's), which lists show in place of the service.
         *
         * @param array[] $groups
         */
        return (array) apply_filters( 'bookster_order_groups', $groups );
    }

    /**
     * Adds `order_group` to each list row whose bookings are all in one order of a grouped kind.
     *
     * @param array[] $rows  Appointment arrays (`bookings`), or a customer's (`booking`).
     * @param array   $scope See groups_of().
     * @return array[]
     */
    public function with_groups( array $rows, array $scope = [] ): array {
        $order_ids = array_map(
            function ( $row ) {
                $bookings = isset( $row['booking'] ) ? [ $row['booking'] ] : ( $row['bookings'] ?? [] );
                $ids      = array_values( array_unique( array_map( fn( $b ) => (int) ( $b['order_id'] ?? 0 ), $bookings ) ) );
                return 1 === count( $ids ) && $ids[0] > 0 ? $ids[0] : null;
            },
            $rows
        );
        $groups    = $this->groups_of( array_filter( $order_ids ), $scope );

        foreach ( $rows as $index => &$row ) {
            $order_id = $order_ids[ $index ];
            if ( null !== $order_id && isset( $groups[ $order_id ] ) ) {
                $row['order_group'] = $groups[ $order_id ];
            }
        }
        unset( $row );
        return $rows;
    }

    /**
     * Order ids of every booking per appointment, 0 for a booking outside an order.
     *
     * @param int[] $appointment_ids
     * @return array<int, int[]> Sorted, by appointment id.
     */
    private function orders_by_appointment( array $appointment_ids ): array {
        $in = ChildRows::in( $appointment_ids, 'appointment_id' );
        if ( null === $in ) {
            return [];
        }
        $builder = new QueryBuilder( BookingModel::TABLE . '_orders_by_appointment' );
        $builder->from( BookingModel::TABLE )
            ->select( 'appointment_id' )
            ->select( 'order_id' )
            ->where( [ 'raw' => $in ] );
        $rows = $builder->get();
        $this->validate_wpdb_query();

        $orders = [];
        foreach ( (array) $rows as $row ) {
            $orders[ (int) $row['appointment_id'] ][] = (int) $row['order_id'];
        }
        foreach ( $orders as &$ids ) {
            $ids = array_values( array_unique( $ids ) );
            sort( $ids );
        }
        unset( $ids );
        return $orders;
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
     * Order payments plus any payment made on one of its bookings.
     *
     * @param int   $order_id
     * @param int[] $booking_ids
     * @return TransactionModel[]
     */
    private function get_transactions( int $order_id, array $booking_ids ): array {
        global $wpdb;
        $table = TransactionModel::get_tablename();
        $where = $wpdb->prepare( 'order_id = %d', $order_id );
        if ( ! empty( $booking_ids ) ) {
            $where .= ' OR ' . TransactionModel::build_in_query( array_map( 'intval', $booking_ids ), '%d', 'booking_id' );
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( "SELECT * FROM $table WHERE $where ORDER BY transaction_id ASC", ARRAY_A );
        $this->validate_wpdb_query();
        return array_map( [ TransactionModel::class, 'init_from_data' ], is_array( $rows ) ? $rows : [] );
    }

    /**
     * One batched load for all orders: bookings with customer and appointment fields, then
     * derived totals and statuses.
     *
     * @param OrderModel[] $orders
     * @return array[]
     */
    private function to_infos( array $orders ): array {
        if ( empty( $orders ) ) {
            return [];
        }
        $order_ids = array_map(
            function ( $order ) {
                return (int) $order->order_id;
            },
            $orders
        );

        $children_by_order = array_fill_keys( $order_ids, [] );
        foreach ( $this->query_children( $order_ids ) as $child ) {
            $children_by_order[ (int) $child['order_id'] ][] = $child;
        }
        $customers = $this->query_customers( $orders );

        $infos = [];
        foreach ( $orders as $order ) {
            $children = $children_by_order[ (int) $order->order_id ];
            $infos[]  = array_merge(
                $order->to_array(),
                [
                    'customer_id' => null === $order->customer_id ? null : (int) $order->customer_id,
                    'customer'    => $customers[ (int) $order->customer_id ] ?? null,
                    'bookings'    => $children,
                ],
                $this->totals( $children )
            );
        }
        return $infos;
    }

    /**
     * Money and payment status count open bookings only (the same set Complete Payment settles).
     * An order with no open booking shows what its bookings held.
     *
     * @param array[] $children OrderChild arrays.
     */
    private function totals( array $children ): array {
        $open    = array_values(
            array_filter(
                $children,
                function ( $child ) {
                    return OrderStatus::is_open( (string) $child['book_status'], (string) $child['payment_status'] );
                }
            )
        );
        $counted = empty( $open ) ? $children : $open;

        $total = 0;
        $paid  = 0;
        foreach ( $counted as $child ) {
            $total += Decimal::from_string( (string) $child['total_amount'] )->to_minor_units();
            $paid  += Decimal::from_string( (string) $child['paid_amount'] )->to_minor_units();
        }
        return [
            'total_amount'   => Decimal::from_minor_units( $total )->to_string(),
            'paid_amount'    => Decimal::from_minor_units( $paid )->to_string(),
            'due_amount'     => Decimal::from_minor_units( self::due_minor( $children ) )->to_string(),
            'payment_status' => OrderStatus::payment_status( array_column( $counted, 'payment_status' ) ),
            'book_status'    => OrderStatus::book_status( array_column( $children, 'book_status' ) ),
        ];
    }

    /**
     * What Complete Payment records: each open booking that still owes, up to its total. An
     * overpaid booking does not offset another booking's balance.
     *
     * @param array[] $rows Booking arrays: book_status, payment_status, total_amount, paid_amount.
     * @return int Minor units.
     */
    private static function due_minor( array $rows ): int {
        $due = 0;
        foreach ( $rows as $row ) {
            if ( OrderStatus::is_open( (string) $row['book_status'], (string) $row['payment_status'] )
                && in_array( $row['payment_status'], [ 'unpaid', 'incomplete' ], true ) ) {
                $due += max( 0, Decimal::from_string( (string) $row['total_amount'] )->to_minor_units() - Decimal::from_string( (string) $row['paid_amount'] )->to_minor_units() );
            }
        }
        return $due;
    }

    /**
     * @param int[] $order_ids
     * @return array[] OrderChild arrays, in booking order.
     */
    private function query_children( array $order_ids ): array {
        $builder = BookingModel::create_where_builder( [], 'booking' );
        $builder->where( [ 'raw' => BookingModel::build_in_query( $order_ids, '%d', 'order_id', 'booking' ) ] )
            ->join(
                CustomerModel::TABLE . ' as `cust`',
                [ [ 'raw' => 'booking.customer_id = cust.customer_id' ] ],
                'LEFT'
            )
            ->join(
                AppointmentModel::TABLE . ' as `appt`',
                [ [ 'raw' => 'booking.appointment_id = appt.appointment_id' ] ],
                'LEFT'
            )
            ->select( 'booking.*' )
            ->select(
                "JSON_OBJECT(
                    'customer_id', cust.`customer_id`,
                    'avatar_id', cust.`avatar_id`,
                    'wp_user_id', cust.`wp_user_id`,
                    'first_name', cust.`first_name`,
                    'last_name', cust.`last_name`,
                    'email', cust.`email`,
                    'phone', cust.`phone`
                ) AS '_customer'"
            )
            ->select( 'appt.service_id AS _appt_service_id' )
            ->select( 'appt.datetime_start AS _appt_datetime_start' )
            ->select( 'appt.datetime_end AS _appt_datetime_end' )
            ->select( 'appt.abs_min_start AS _appt_abs_min_start' )
            ->select( 'appt.abs_min_end AS _appt_abs_min_end' )
            ->order_by( 'booking.booking_id', 'ASC' );

        $rows = $builder->get();
        $this->validate_wpdb_query();
        $rows = is_array( $rows ) ? $rows : [];

        $agent_ids_by_appt = [];
        $in                = ChildRows::in( array_column( $rows, 'appointment_id' ), 'appointment_id' );
        if ( null !== $in ) {
            $assignments = new QueryBuilder( AssignmentModel::TABLE . '_order_children' );
            $assignments->from( AssignmentModel::TABLE )
                ->select( 'appointment_id' )
                ->select( 'agent_id' )
                ->where( [ 'raw' => $in ] )
                ->order_by( 'appointment_id' )
                ->order_by( 'agent_id' );
            foreach ( ChildRows::group( $assignments->get(), 'appointment_id' ) as $appt_id => $assigned ) {
                $agent_ids_by_appt[ $appt_id ] = array_map( 'intval', array_column( $assigned, 'agent_id' ) );
            }
            $this->validate_wpdb_query();
        }

        return array_map(
            function ( $row ) use ( $agent_ids_by_appt ) {
                $child                = BookingModel::init_from_data( $row )->to_array();
                $child['order_id']    = (int) $row['order_id'];
                $child['customer_id'] = null === $row['customer_id'] ? null : (int) $row['customer_id'];
                $child['appointment'] = [
                    'appointment_id' => (int) $row['appointment_id'],
                    'service_id'     => (int) $row['_appt_service_id'],
                    'agent_ids'      => $agent_ids_by_appt[ (int) $row['appointment_id'] ] ?? [],
                    'datetime_start' => $row['_appt_datetime_start'],
                    'datetime_end'   => $row['_appt_datetime_end'],
                    'abs_min_start'  => (int) $row['_appt_abs_min_start'],
                    'abs_min_end'    => (int) $row['_appt_abs_min_end'],
                ];
                return $child;
            },
            $rows
        );
    }

    /**
     * @param OrderModel[] $orders
     * @return array<int, array> CustomerInfo by customer_id.
     */
    private function query_customers( array $orders ): array {
        $customer_ids = array_values(
            array_unique(
                array_filter(
                    array_map(
                        function ( $order ) {
                            return (int) $order->customer_id;
                        },
                        $orders
                    )
                )
            )
        );
        if ( empty( $customer_ids ) ) {
            return [];
        }
        $rows = CustomerModel::create_where_builder(
            [
                'in_args' => [
                    'customer_id' => [
                        'values'      => $customer_ids,
                        'placeholder' => '%d',
                    ],
                ],
            ]
        )->get();
        $this->validate_wpdb_query();

        $customers = [];
        foreach ( is_array( $rows ) ? $rows : [] as $row ) {
            $customer                               = CustomerModel::init_from_data( $row )->to_array();
            $customers[ (int) $row['customer_id'] ] = array_intersect_key(
                $customer,
                array_flip( [ 'customer_id', 'wp_user_id', 'avatar_id', 'first_name', 'last_name', 'email', 'phone', 'transient_avatar_url' ] )
            );
        }
        return $customers;
    }

    /**
     * @param BookingModel[] $bookings
     * @return array<int, AppointmentModel> Appointments with bookings loaded, by appointment_id.
     */
    private function load_appointments( array $bookings ): array {
        $appointment_ids = array_values(
            array_unique(
                array_map(
                    function ( $booking ) {
                        return (int) $booking->appointment_id;
                    },
                    $bookings
                )
            )
        );
        $appointments    = [];
        foreach ( $this->appointments_service->find_by_ids_with_info( $appointment_ids ) as $appointment ) {
            $appointments[ (int) $appointment->appointment_id ] = $appointment;
        }
        return $appointments;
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
