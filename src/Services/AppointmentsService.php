<?php
namespace Bookster\Services;

use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Features\License\ProFeatures;
use Bookster\Features\Order\OrderKinds;
use Bookster\Features\Slot\ServiceLength;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Models\DTOs\BookedAppointmentDTO;
use Bookster\Services\Appointments\AppointmentQueryClausesTrait;
use Bookster\Services\Appointments\AppointmentRelationsTrait;
use Bookster\Services\Payments\PaymentSourcesService;

/**
 * Appointment Service
 *
 * @method static AppointmentsService get_instance()
 */
class AppointmentsService extends BaseService {
    use SingletonTrait;
    use AppointmentQueryClausesTrait;
    use AppointmentRelationsTrait;

    /** Customer columns nested in each appointment booking. */
    private const BOOKING_CUSTOMER_FIELDS = [ 'customer_id', 'avatar_id', 'wp_user_id', 'first_name', 'last_name', 'email', 'phone' ];
    /** @var AssignmentsService */
    private $assignments_service;
    /** @var BookingsService */
    private $bookings_service;
    /** @var AppointmentMetasService */
    private $appointment_metas_service;
    /** @var BookingMetasService */
    private $booking_metas_service;
    /** @var OrderGuardService */
    private $order_guard;

    protected function __construct() {
        $this->assignments_service       = AssignmentsService::get_instance();
        $this->bookings_service          = BookingsService::get_instance();
        $this->appointment_metas_service = AppointmentMetasService::get_instance();
        $this->booking_metas_service     = BookingMetasService::get_instance();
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
        $builder = $this->create_builder_find_where_with_info( $this->prepare_where_args( $args ) );
        $builder = $this->add_query_clauses( $builder );
        // Appointments often share a start time; without this a page boundary could repeat or skip one.
        $builder->order_by( 'appt.appointment_id', 'DESC' );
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
        self::require_one_date( $appt_attrs['datetime_start'] ?? null, $appt_attrs['datetime_end'] ?? null );
        $appointment = AppointmentModel::insert( AppointmentModel::prepare_saved_data( $appt_attrs ) );
        if ( is_null( $appointment ) ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Appointment: ' . $wpdb->last_error ) );
        }

        $this->assignments_service->update( $appointment->appointment_id, $appt_attrs['agent_ids'] );

        if ( $bookings_attrs ) {
            foreach ( $bookings_attrs as $booking_attrs ) {
                $booking_attrs['appointment_id'] = $appointment->appointment_id;
                $actor                           = [ 'trigger_by' => [ 'bookster', 'manager' ] ];
                PaymentSourcesService::get_instance()->insert_staff_booking(
                    (int) $appointment->service_id,
                    $booking_attrs,
                    fn( $attrs ) => $this->bookings_service->insert( $attrs, $actor ),
                    $actor
                );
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

        // Here, not in insert(): checkout and splits place first, so a field filled after placement was never checked.
        $appt_attrs = (array) apply_filters( 'bookster_new_appointment_attrs', $appt_attrs );
        return $this->insert( $appt_attrs, $bookings_attrs );
    }

    /**
     * @param int        $appointment_id
     * @param array      $data
     * @param array|null $bookings_input The bookings the caller saves next in the same request, for the order
     *                                   guard: with them an order's longer visit or series service swap can
     *                                   be an addition. Callers then run OrderGuardService::require_swaps_saved().
     */
    public function update( int $appointment_id, array $data, ?array $bookings_input = null ) {
        $appointment = AppointmentModel::find( $appointment_id );
        if ( ! $appointment ) {
            throw new NotFoundException( 'Appointment Not Found', ObjectTypeEnum::APPOINTMENT, $appointment_id );
        }

        if ( isset( $data['service_id'] ) && (int) $data['service_id'] !== (int) $appointment->service_id ) {
            // Switching to another service is a new booking of it.
            ProFeatures::require_for_new_booking( ServicesService::get_instance()->find_by_id( (int) $data['service_id'] ) );
        }
        self::require_one_date( $data['datetime_start'] ?? $appointment->datetime_start, $data['datetime_end'] ?? $appointment->datetime_end );
        $this->order_guard->check_appointment_update( $appointment_id, $data, $bookings_input );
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

    private static function require_one_date( $start, $end ): void {
        if ( $start && $end && ( new \DateTimeImmutable( $end, new \DateTimeZone( 'UTC' ) ) )->modify( '-1 second' )->format( 'Y-m-d' ) > substr( $start, 0, 10 ) ) {
            throw new InvalidArgumentException( __( 'Sorry. An appointment must end by midnight.', 'bookster' ) );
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
        global $wpdb;
        $booking_ids = array_map(
            'intval',
            $wpdb->get_col( $wpdb->prepare( 'SELECT booking_id FROM ' . BookingModel::get_tablename() . ' WHERE appointment_id = %d', $appointment_id ) ) // phpcs:ignore WordPress.DB
        );
        /**
         * Bookings are about to be deleted with their metas: an appointment, a group's removed guests, or
         * everything a customer, agent or service delete takes. The rows can still be read.
         *
         * @param int[] $booking_ids
         * @param int   $customer_id The customer being deleted, with their customer metas; 0 otherwise.
         */
        do_action( 'bookster_bookings_deleting', $booking_ids, 0 );
        $this->assignments_service->delete_by_appt_id( $appointment_id );
        $this->appointment_metas_service->delete_by_appt_id( $appointment_id );
        $this->bookings_service->delete_by_appt_id( $appointment_id );
        $this->booking_metas_service->delete_by_appt_id( $appointment_id );
        $success = $appointment->delete();

        if ( false === $success ) {
            throw new \Exception( esc_html( 'Error Deleting Appointment: ' . $wpdb->last_error ) );
        }
        OrdersService::get_instance()->delete_empty_orders( $order_ids );
        /**
         * The bookings of `bookster_bookings_deleting` are gone, in the same transaction. Work the database
         * can't take back goes through DbTransaction::after_commit().
         *
         * @param int[] $booking_ids
         * @param int   $customer_id
         */
        do_action( 'bookster_bookings_deleted', $booking_ids, 0 );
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
}
