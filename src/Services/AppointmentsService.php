<?php
namespace Bookster\Services;

use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Features\License\ProFeatures;
use Bookster\Features\Order\OrderKinds;
use Bookster\Features\Slot\ServiceLength;
use Bookster\Models\AppointmentModel;
use Bookster\Models\AssignmentModel;
use Bookster\Models\ServiceModel;
use Bookster\Models\CustomerModel;
use Bookster\Models\AgentModel;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Models\BookingModel;
use Bookster\Models\OrderModel;
use Bookster\Models\Database\ChildRows;
use Bookster\Models\Database\QueryBuilder;
use Bookster\Models\DTOs\BookedAppointmentDTO;

/**
 * Appointment Service
 *
 * @method static AppointmentsService get_instance()
 */
class AppointmentsService extends BaseService {

    /** Customer columns nested in each appointment booking. */
    private const BOOKING_CUSTOMER_FIELDS = [ 'customer_id', 'avatar_id', 'wp_user_id', 'first_name', 'last_name', 'email', 'phone' ];
    use SingletonTrait;

    /** @var AssignmentsService */
    private $assignments_service;
    /** @var BookingsService */
    private $bookings_service;
    /** @var AppointmentMetasService */
    private $appointment_metas_service;
    /** @var BookingMetasService */
    private $booking_metas_service;
    /** @var TransactionsService */
    private $transactions_service;
    /** @var OrderGuardService */
    private $order_guard;

    protected function __construct() {
        $this->assignments_service       = AssignmentsService::get_instance();
        $this->bookings_service          = BookingsService::get_instance();
        $this->appointment_metas_service = AppointmentMetasService::get_instance();
        $this->booking_metas_service     = BookingMetasService::get_instance();
        $this->transactions_service      = TransactionsService::get_instance();
        $this->order_guard               = OrderGuardService::get_instance();
    }

    /**
     * Query appointments with included info from joined tables.
     *
     * @param array    $args       Query arguments.
     * @param int|null $customer_id Optional customer ID to filter bookings.
     * @return AppointmentModel[]
     */
    public function query_where_with_info( array $args, $customer_id = null ): array {
        $builder      = $this->create_builder_find_where_with_info( $this->prepare_where_args( $args ) );
        $builder      = $this->add_query_clauses( $builder );
        $appointments = $builder->get();
        $this->validate_wpdb_query();

        return array_map( [ AppointmentModel::class, 'init_from_data' ], $this->attach_relations( $appointments, $customer_id ) );
    }

    /**
     * Query booked appointments, select only columns needed to check Available.
     *
     * @param array $args
     * @param bool  $with_customer_ids Include each booking's customer_id. Off for public responses,
     *                                 which must not reveal other customers.
     */
    public function query_booked_appts_with_info( array $args, bool $with_customer_ids = false ): array {
        $builder      = $this->create_builder_find_where_with_info( $this->prepare_where_args( $args ) );
        $builder      = $this->add_booked_clauses( $builder );
        $appointments = $builder->get();
        $this->validate_wpdb_query();

        return array_map( [ BookedAppointmentDTO::class, 'init_from_data' ], $this->attach_booked_relations( $appointments, $with_customer_ids ) );
    }

    public function count_where_with_info( array $args ): int {
        $builder = $this->create_builder_find_where_with_info( $this->prepare_count_args( $args ) );
        $builder = $this->add_query_select_count_clause( $builder );
        $count   = (int) $builder->value();
        $this->validate_wpdb_query();

        return $count;
    }

    /**
     * A list page and its total count. With `$group_orders`, an order of a grouped kind is one row.
     *
     * @param array $args
     * @param bool  $group_orders
     * @return array{0: AppointmentModel[], 1: int}
     */
    public function query_list_page( array $args, bool $group_orders ): array {
        $kinds = $group_orders ? OrderKinds::grouped() : [];
        if ( empty( $kinds ) ) {
            return [ $this->query_where_with_info( $args ), $this->count_where_with_info( $args ) ];
        }
        return [ $this->query_grouped_with_info( $args, $kinds ), $this->count_grouped_with_info( $args, $kinds ) ];
    }

    /**
     * A list page where an order of a grouped kind is one row: paging and the total count groups, not
     * appointments. A group shows when any of its appointments matches the filters, and its row is its
     * earliest match (a bundle opens on its first part), whatever the list's direction. Always sorted by date.
     *
     * @param array    $args  Query args, as for query_where_with_info().
     * @param string[] $kinds OrderKinds::grouped(), not empty.
     * @return AppointmentModel[]
     */
    public function query_grouped_with_info( array $args, array $kinds ): array {
        global $wpdb;
        $direction = 'ASC' === strtoupper( (string) ( $args['order'] ?? 'DESC' ) ) ? 'ASC' : 'DESC';
        $page      = isset( $args['limit'] ) ? ' LIMIT ' . (int) $args['limit'] . ' OFFSET ' . (int) ( $args['offset'] ?? 0 ) : '';

        // The first id of a group's ordered list survives a group_concat_max_len cut. The outer
        // select orders by it: MariaDB refuses an aggregate alias inside an ORDER BY expression.
        $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- parts are prepared or cast below
            "SELECT first_id, group_start FROM (
                SELECT SUBSTRING_INDEX( GROUP_CONCAT( g.appointment_id ORDER BY g.datetime_start ASC, g.appointment_id ASC ), ',', 1 ) AS first_id,
                    MIN( g.datetime_start ) AS group_start
                FROM ( {$this->grouped_rows_sql( $args, $kinds )} ) AS g
                GROUP BY g.group_key
            ) AS grp
            ORDER BY group_start $direction, CAST( first_id AS UNSIGNED ) $direction$page",
            ARRAY_A
        );
        $this->validate_wpdb_query();

        $ids = array_map( 'intval', array_column( (array) $rows, 'first_id' ) );
        if ( empty( $ids ) ) {
            return [];
        }
        $appointments = $this->find_by_ids_with_info( $ids );
        $position     = array_flip( $ids );
        usort( $appointments, fn( $a, $b ) => $position[ (int) $a->appointment_id ] <=> $position[ (int) $b->appointment_id ] );
        return $appointments;
    }

    /**
     * @param array    $args
     * @param string[] $kinds OrderKinds::grouped(), not empty.
     */
    public function count_grouped_with_info( array $args, array $kinds ): int {
        global $wpdb;
        $count = (int) $wpdb->get_var( "SELECT COUNT( DISTINCT g.group_key ) FROM ( {$this->grouped_rows_sql( $args, $kinds )} ) AS g" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $this->validate_wpdb_query();
        return $count;
    }

    /**
     * One row per appointment that matches the filters, with its group key: `o<order_id>` when every booking
     * of the appointment is in one order of a grouped kind, else `a<appointment_id>`. An appointment shared
     * by several orders (a group class) stays its own row.
     *
     * @param array    $args
     * @param string[] $kinds
     */
    private function grouped_rows_sql( array $args, array $kinds ): string {
        global $wpdb;
        $bookings = BookingModel::get_tablename();
        $orders   = OrderModel::get_tablename();
        $in_kinds = $wpdb->prepare( implode( ', ', array_fill( 0, count( $kinds ), '%s' ) ), $kinds ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

        $builder = $this->create_builder_find_where_with_info( $this->prepare_count_args( $args ) )
            ->select( 'appt.appointment_id' )
            ->select( 'MIN( appt.datetime_start ) AS datetime_start' )
            ->select(
                "(SELECT CASE WHEN COUNT(*) = COUNT( _b.order_id ) AND COUNT( DISTINCT _b.order_id ) = 1 THEN MIN( _b.order_id ) END
                FROM $bookings AS _b WHERE _b.appointment_id = appt.appointment_id) AS sole_order_id"
            )
            ->group_by( 'appt.appointment_id' );

        return "SELECT r.appointment_id, r.datetime_start,
                CASE WHEN _o.kind IN ( $in_kinds ) THEN CONCAT( 'o', _o.order_id ) ELSE CONCAT( 'a', r.appointment_id ) END AS group_key
            FROM ( {$builder->build_subquery()} ) AS r
            LEFT JOIN $orders AS _o ON _o.order_id = r.sole_order_id";
    }

    public function find_by_id( int $appointment_id ): AppointmentModel {
        $appointment = AppointmentModel::find( $appointment_id );
        if ( ! $appointment ) {
            throw new NotFoundException( 'Appointment Not Found', ObjectTypeEnum::APPOINTMENT, $appointment_id );
        }
        return $appointment;
    }

    /**
     * Find an appointment by ID with included info from joined tables.
     *
     * @param int      $appointment_id
     * @param int|null $customer_id Optional customer ID to filter bookings.
     * @return AppointmentModel The appointment model
     */
    public function find_by_id_with_info( int $appointment_id, $customer_id = null ): AppointmentModel {
        $builder    = $this->create_builder_find_where_with_info( [ 'appt.appointment_id' => $appointment_id ] );
        $builder    = $this->add_query_clauses( $builder );
        $attributes = $builder->first();
        $this->validate_wpdb_query();

        if ( ! $attributes ) {
            throw new NotFoundException( 'Appointment Not Found', ObjectTypeEnum::APPOINTMENT, $appointment_id );
        }
        return AppointmentModel::init_from_data( $this->attach_relations( [ $attributes ], $customer_id )[0] );
    }

    /**
     * Query appointments with included info from joined tables.
     *
     * @param array    $appointment_ids       List of appointment IDs to query.
     * @param int|null $customer_id Optional customer ID to filter bookings.
     * @return AppointmentModel[]
     */
    public function find_by_ids_with_info( array $appointment_ids, $customer_id = null ): array {
        return $this->query_where_with_info(
            [
                'in_args' => [
                    'appointment_id' => [
                        'values'      => $appointment_ids ,
                        'placeholder' => '%s',
                        'alias'       => 'appt',
                    ],
                ],
            ],
            $customer_id
        );
    }

    /**
     * @param array $appt_attrs
     * @param array $bookings_attrs
     * @return AppointmentModel
     */
    public function insert( $appt_attrs, $bookings_attrs = null ): AppointmentModel {
        $appointment = AppointmentModel::insert( AppointmentModel::prepare_saved_data( $appt_attrs ) );
        if ( is_null( $appointment ) ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Appointment: ' . $wpdb->last_error ) );
        }

        $this->assignments_service->update( $appointment->appointment_id, $appt_attrs['agent_ids'] );

        if ( $bookings_attrs ) {
            foreach ( $bookings_attrs as $booking_attrs ) {
                $booking_attrs['appointment_id'] = $appointment->appointment_id;
                $this->bookings_service->insert( $booking_attrs );
            }
        }
        return $this->find_by_id_with_info( $appointment->appointment_id );
    }

    /**
     * A new appointment from staff or the external API. The service's Pro unit is checked. A day
     * service always takes the whole date; a slot service keeps staff times when sent, otherwise
     * its length gives them.
     *
     * @param array      $appt_attrs
     * @param array|null $bookings_attrs
     */
    public function create_new( array $appt_attrs, $bookings_attrs = null ): AppointmentModel {
        $service = ServicesService::get_instance()->find_by_id( (int) $appt_attrs['service_id'] );
        ProFeatures::require_for_new_booking( $service );

        $length                             = ServiceLength::for_service( $service, $appt_attrs['advanced_duration_id'] ?? null, ProFeatures::on() )['length'];
        $appt_attrs['advanced_duration_id'] = $length['advanced_duration_id'];
        $whole_day                          = ServiceLength::UNIT_DAY === $length['unit'];
        if ( isset( $appt_attrs['datetime_start'] ) && ( $whole_day || ! isset( $appt_attrs['datetime_end'] ) ) ) {
            $appt_attrs['buffer_before'] = $length['buffer_before'];
            $appt_attrs['buffer_after']  = $length['buffer_after'];
            $appt_attrs                  = array_merge(
                $appt_attrs,
                PlacementService::get_instance()->time_fields( (string) $appt_attrs['datetime_start'], $length['duration'], $length['buffer_before'], $length['buffer_after'] )
            );
        }

        return $this->insert( $appt_attrs, $bookings_attrs );
    }

    public function update( int $appointment_id, array $data ) {
        $appointment = AppointmentModel::find( $appointment_id );
        if ( ! $appointment ) {
            throw new NotFoundException( 'Appointment Not Found', ObjectTypeEnum::APPOINTMENT, $appointment_id );
        }

        if ( isset( $data['service_id'] ) && (int) $data['service_id'] !== (int) $appointment->service_id ) {
            // Switching to another service is a new booking of it.
            ProFeatures::require_for_new_booking( ServicesService::get_instance()->find_by_id( (int) $data['service_id'] ) );
        }
        $this->order_guard->check_appointment_update( $appointment_id, $data );
        $saved = AppointmentModel::prepare_saved_data( $data );
        // agent_ids has no column; an update with no column left is invalid SQL.
        $success = empty( array_diff_key( $saved, [ 'agent_ids' => true ] ) ) ? true : $appointment->update( $saved );
        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Appointment: ' . $wpdb->last_error ) );
        }
        if ( isset( $data['agent_ids'] ) ) {
            $this->assignments_service->update( $appointment->appointment_id, $data['agent_ids'] );
        }
    }

    public function delete( int $appointment_id ): bool {
        $appointment = AppointmentModel::find( $appointment_id );
        if ( ! $appointment ) {
            throw new NotFoundException( 'Appointment Not Found', ObjectTypeEnum::APPOINTMENT, $appointment_id );
        }

        $this->order_guard->check_appointment_delete( $appointment_id );
        $order_ids = array_map(
            function ( $order ) {
                return (int) $order->order_id;
            },
            $this->order_guard->orders_in_appointment( $appointment_id )
        );
        $this->assignments_service->delete_by_appt_id( $appointment_id );
        $this->appointment_metas_service->delete_by_appt_id( $appointment_id );
        $this->bookings_service->delete_by_appt_id( $appointment_id );
        $this->booking_metas_service->delete_by_appt_id( $appointment_id );
        $this->transactions_service->delete_by_appt_id( $appointment_id );
        $success = $appointment->delete();

        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Deleting Appointment: ' . $wpdb->last_error ) );
        }
        OrdersService::get_instance()->delete_empty_orders( $order_ids );
        return $success;
    }

    public function update_many( array $ids, array $data ) {
        $affected_rows = AppointmentModel::update_where(
            AppointmentModel::prepare_saved_data( $data ),
            [
                'raw' => AppointmentModel::build_in_query( $ids, '%d', 'appointment_id' ),
            ]
        );

        if ( false === $affected_rows ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Appointment: ' . $wpdb->last_error ) );
        }
        return $affected_rows;
    }

    private function create_builder_find_where_with_info( array $args ): QueryBuilder {
        $builder = AppointmentModel::create_where_builder( $args, 'appt' );

        $builder->join(
            AssignmentModel::TABLE . ' as `assignment`',
            [ [ 'raw' => 'appt.appointment_id = assignment.appointment_id' ] ],
            'LEFT'
        )
        ->join(
            BookingModel::TABLE . ' as `booking`',
            [ [ 'raw' => 'appt.appointment_id = booking.appointment_id' ] ],
            'LEFT'
        );

        if ( ! isset( $args['order_by'] ) ) {
            $builder->order_by( 'datetime_start', 'DESC' );
        }

        $builder = apply_filters( 'bookster_appointments_info_query_builder', $builder );

        return $builder;
    }

    private function add_query_select_count_clause( $builder ) {
        $builder->select( 'COUNT(DISTINCT appt.appointment_id)' );
        return $builder;
    }

    /**
     * @param QueryBuilder $builder
     * @return QueryBuilder
     */
    private function add_query_clauses( $builder ) {
        $builder->select( 'appt.appointment_id' )
        ->select( 'appt.service_id' )
        ->select( 'appt.advanced_duration_id' )
        ->select( 'appt.location_id' )
        ->select( 'appt.datetime_start' )
        ->select( 'appt.datetime_end' )
        ->select( 'appt.utc_datetime_start' )
        ->select( 'appt.abs_min_start' )
        ->select( 'appt.abs_min_end' )
        ->select( 'appt.buffer_before' )
        ->select( 'appt.buffer_after' )
        ->select( 'appt.busy_abs_min_start' )
        ->select( 'appt.busy_abs_min_end' )
        ->select( 'appt.busy_datetime_start' )
        ->select( 'appt.busy_datetime_end' )
        ->select( 'appt.staff_note' )
        ->select( 'appt.updated_at' )
        ->select(
            "(SELECT JSON_OBJECT(
                'service_id', _serv.`service_id`,
                'description', _serv.`description`,
                'service_category_id', _serv.`service_category_id`,
                'name', _serv.`name`,
                'price', _serv.`price`,
                'booking_unit', _serv.`booking_unit`
            )
            FROM " . ServiceModel::get_tablename() . " AS _serv
            WHERE _serv.service_id = appt.service_id
            ) AS '_service'"
        )

        ->group_by( 'appt.appointment_id' );

        $builder = apply_filters( 'bookster_appointment_info_query_builder', $builder );
        return $builder;
    }

    /**
     * @param QueryBuilder $builder
     * @return QueryBuilder
     */
    private function add_booked_clauses( $builder ) {
        $builder->select( 'appt.appointment_id' )
        ->select( 'appt.service_id' )
        ->select( 'appt.location_id' )
        ->select( 'appt.capacity' )
        ->select( 'appt.datetime_start' )
        ->select( 'appt.datetime_end' )
        ->select( 'appt.utc_datetime_start' )
        ->select( 'appt.abs_min_start' )
        ->select( 'appt.abs_min_end' )
        ->select( 'appt.buffer_before' )
        ->select( 'appt.buffer_after' )
        ->select( 'appt.busy_abs_min_start' )
        ->select( 'appt.busy_abs_min_end' )
        ->select( 'appt.busy_datetime_start' )
        ->select( 'appt.busy_datetime_end' )
        ->group_by( 'appt.appointment_id' );

        $builder = apply_filters( 'bookster_appointment_booked_query_builder', $builder );
        return $builder;
    }

    /**
     * Agents and bookings for appointment rows, attached before the models are built.
     *
     * @param array[]  $rows
     * @param int|null $customer_id Only this customer's bookings.
     * @return array[]
     */
    private function attach_relations( array $rows, $customer_id = null ): array {
        $appt_ids    = array_column( $rows, 'appointment_id' );
        $assignments = $this->load_assignments( $appt_ids, true );
        $bookings    = $this->load_bookings( $appt_ids, $customer_id );

        foreach ( $rows as &$row ) {
            $appt_id  = (int) $row['appointment_id'];
            $assigned = $assignments[ $appt_id ] ?? [];

            $row['agent_ids'] = self::agent_ids( $assigned );
            // A deleted agent keeps its assignment row; it is left out of `_agents`.
            $agents           = array_values( array_filter( $assigned, fn( $a ) => null !== $a['agent_id'] ) );
            $row['_agents']   = $agents ? array_map(
                fn( $a ) => array_diff_key(
                    $a,
                    [
                        'appointment_id'    => 1,
                        'assigned_agent_id' => 1,
                    ]
                ),
                $agents
            ) : null;
            $row['_bookings'] = $bookings[ $appt_id ] ?? null;
        }
        unset( $row );
        return $rows;
    }

    /**
     * Assigned agent ids, deleted agents included; null without any, so REST leaves the key out.
     *
     * @param array[] $assigned Rows from `load_assignments()`.
     * @return int[]|null
     */
    private static function agent_ids( array $assigned ): ?array {
        return $assigned ? array_map( fn( $a ) => (int) $a['assigned_agent_id'], $assigned ) : null;
    }

    /**
     * Agent ids and slim bookings for availability checks.
     *
     * @param array[] $rows
     * @param bool    $with_customer_ids
     * @return array[]
     */
    private function attach_booked_relations( array $rows, bool $with_customer_ids ): array {
        $appt_ids    = array_column( $rows, 'appointment_id' );
        $assignments = $this->load_assignments( $appt_ids, false );
        $bookings    = [];

        $in = ChildRows::in( $appt_ids, 'appointment_id' );
        if ( null !== $in ) {
            $builder = new QueryBuilder( BookingModel::TABLE . '_booked_children' );
            $builder->from( BookingModel::TABLE )
                ->select( 'appointment_id' )
                ->select( 'booking_id' )
                ->select( 'customer_id' )
                ->select( 'book_status' )
                ->select( 'seats' )
                ->where( [ 'raw' => $in ] )
                ->order_by( 'appointment_id' )
                ->order_by( 'customer_id' )
                ->order_by( 'booking_id' );
            $booking_rows = $builder->get();
            $this->validate_wpdb_query();
            $bookings = ChildRows::group( $booking_rows, 'appointment_id' );
        }

        foreach ( $rows as &$row ) {
            $appt_id  = (int) $row['appointment_id'];
            $assigned = $assignments[ $appt_id ] ?? [];

            $row['agent_ids'] = self::agent_ids( $assigned );
            $row['_bookings'] = isset( $bookings[ $appt_id ] ) ? array_map(
                function ( $booking ) use ( $with_customer_ids ) {
                    $slim = [
                        'book_status' => $booking['book_status'],
                        'booking_id'  => (int) $booking['booking_id'],
                        'seats'       => (int) $booking['seats'],
                    ];
                    if ( $with_customer_ids ) {
                        $slim['customer_id'] = null === $booking['customer_id'] ? null : (int) $booking['customer_id'];
                    }
                    return $slim;
                },
                $bookings[ $appt_id ]
            ) : null;
        }
        unset( $row );
        return $rows;
    }

    /**
     * Assignment rows by appointment id, ordered by agent id. With `$with_agents`, each row also
     * carries the agent's info; `agent_id` is null when the agent was deleted.
     *
     * @param array $appt_ids
     * @param bool  $with_agents
     * @return array<int, array[]>
     */
    private function load_assignments( array $appt_ids, bool $with_agents ): array {
        $in = ChildRows::in( $appt_ids, '_assg.appointment_id' );
        if ( null === $in ) {
            return [];
        }

        $builder = new QueryBuilder( AssignmentModel::TABLE . '_children' );
        $builder->from( AssignmentModel::TABLE . ' AS _assg' )
            ->select( '_assg.appointment_id' )
            ->select( '_assg.agent_id AS assigned_agent_id' );
        if ( $with_agents ) {
            $builder->join(
                AgentModel::TABLE . ' as `_a`',
                [ [ 'raw' => '_assg.agent_id = _a.agent_id' ] ],
                'LEFT'
            )
            ->select( '_a.agent_id' )
            ->select( '_a.avatar_id' )
            ->select( '_a.first_name' )
            ->select( '_a.last_name' )
            ->select( '_a.email' )
            ->select( '_a.phone' );
        }
        $builder->where( [ 'raw' => $in ] )
            ->order_by( '_assg.appointment_id' )
            ->order_by( '_assg.agent_id' );

        $rows = $builder->get();
        $this->validate_wpdb_query();
        return ChildRows::group( $rows, 'appointment_id' );
    }

    /**
     * Booking rows by appointment id, in the shape the booking model reads. Add-ons attach
     * their data per page on `bookster_data_model_bookster_bookings_rows`.
     *
     * @param array    $appt_ids
     * @param int|null $customer_id
     * @return array<int, array[]>
     */
    private function load_bookings( array $appt_ids, $customer_id = null ): array {
        $in = ChildRows::in( $appt_ids, '_booking.appointment_id' );
        if ( null === $in ) {
            return [];
        }

        $builder = new QueryBuilder( BookingModel::TABLE . '_children' );
        $builder->from( BookingModel::TABLE . ' AS _booking' )
            ->join(
                CustomerModel::TABLE . ' as `_cust`',
                [ [ 'raw' => '_booking.customer_id = _cust.customer_id' ] ],
                'LEFT'
            )
            ->join(
                OrderModel::TABLE . ' as `_ord`',
                [ [ 'raw' => '_booking.order_id = _ord.order_id' ] ],
                'LEFT'
            );
        foreach ( [ 'appointment_id', 'booking_id', 'customer_id', 'order_id', 'book_status', 'seats', 'total_amount', 'paid_amount', 'payment_status', 'booking_details', 'customer_note', 'guest_info' ] as $column ) {
            $builder->select( "_booking.$column" );
        }
        $builder->select( '_ord.policy AS order_policy' );
        $builder->select( '_ord.kind AS order_kind' );
        foreach ( self::BOOKING_CUSTOMER_FIELDS as $column ) {
            $builder->select( "_cust.$column AS _cust_$column" );
        }
        $builder->where( [ 'raw' => $in ] );
        if ( null !== $customer_id ) {
            $builder->where( [ '_booking.customer_id' => $customer_id ] );
        }
        $builder->order_by( '_booking.appointment_id' )
            ->order_by( '_booking.customer_id' )
            ->order_by( '_booking.booking_id' );

        $rows = $builder->get();
        $this->validate_wpdb_query();

        foreach ( $rows as &$row ) {
            $customer = [];
            foreach ( self::BOOKING_CUSTOMER_FIELDS as $column ) {
                $customer[ $column ] = $row[ "_cust_$column" ];
                unset( $row[ "_cust_$column" ] );
            }
            $row['_customer'] = $customer;
        }
        unset( $row );

        $rows   = apply_filters( 'bookster_data_model_' . BookingModel::TABLE . '_rows', $rows );
        $groups = ChildRows::group( $rows, 'appointment_id' );
        foreach ( $groups as &$group ) {
            foreach ( $group as &$booking ) {
                unset( $booking['appointment_id'] );
            }
            unset( $booking );
        }
        unset( $group );
        return $groups;
    }
}
