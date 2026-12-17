<?php
namespace Bookster\Services;

use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Models\ServiceModel;
use Bookster\Models\ServiceMetaModel;
use Bookster\Models\AvailableAgentServiceModel;
use Bookster\Models\AssignmentModel;
use Bookster\Models\AssignmentMetaModel;
use Bookster\Models\BookingModel;
use Bookster\Models\BookingMetaModel;
use Bookster\Models\AppointmentModel;
use Bookster\Models\AppointmentMetaModel;
use Bookster\Features\License\ProFeatures;
use Bookster\Features\Slot\ServiceLength;
use Bookster\Features\Slot\ServiceRows;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Models\Database\QueryBuilder;

/**
 * Service Service
 *
 * @method static ServicesService get_instance()
 */
class ServicesService extends BaseService {
    use SingletonTrait;

    /** @var AvailableAgentServiceService */
    private $available_agent_service_service;

    protected function __construct() {
        $this->available_agent_service_service = AvailableAgentServiceService::get_instance();
    }

    public function find_where( array $args ): array {
        $services = ServiceModel::where( $this->prepare_where_args( $args ) );
        $this->validate_wpdb_query();

        return $services;
    }

    /**
     * @param mixed[] $args
     * @return ServiceModel[]
     */
    public function find_where_with_info( array $args ): array {
        $builder  = $this->create_builder_find_where_with_info( $args );
        $services = $builder->get();
        $this->validate_wpdb_query();

        return array_map( [ ServiceModel::class, 'init_from_data' ], $this->attach_relations( $services ) );
    }

    public function count_where( array $args ): int {
        $count = ServiceModel::count( $this->prepare_count_args( $args ) );
        $this->validate_wpdb_query();

        return $count;
    }

    public function find_by_id( int $service_id ): ServiceModel {
        $service = ServiceModel::find( $service_id );
        if ( ! $service ) {
            throw new NotFoundException( 'Service Not Found', ObjectTypeEnum::SERVICE, $service_id );
        }
        return $service;
    }

    public function find_by_id_with_info( int $service_id ): ServiceModel {
        $builder    = $this->create_builder_find_where_with_info( [ 'service.service_id' => $service_id ] );
        $attributes = $builder->first();
        $this->validate_wpdb_query();

        if ( ! $attributes ) {
            throw new NotFoundException( 'Service Not Found', ObjectTypeEnum::SERVICE, $service_id );
        }
        return ServiceModel::init_from_data( $this->attach_relations( [ $attributes ] )[0] );
    }

    public function insert( array $attributes ): ServiceModel {
        global $wpdb;
        ProFeatures::require_for_service_save( $attributes, null );
        $tablename                  = ServiceModel::get_tablename();
        $attributes                 = ServiceModel::prepare_saved_data( self::empty_compare_at_to_null( ServiceRows::for_save( $attributes, null, ProFeatures::on() ) ) );
        $attributes['booking_unit'] = $attributes['booking_unit'] ?? ServiceLength::UNIT_SLOT;

        $this->exec_wpdb_query(
            $wpdb->prepare(
                "UPDATE $tablename 
                SET position = position + 1
                WHERE service_category_id = %d
                ORDER BY position DESC",
                $attributes['service_category_id']
            )
        );

        $service = ServiceModel::insert( ServiceModel::pick_properties( array_merge( $attributes, [ 'position' => 1 ] ) ) );
        if ( is_null( $service ) ) {
            throw new \Exception( esc_html( 'Error Saving Service: ' . $wpdb->last_error ) );
        }
        $service_id = $service->service_id;

        if ( ! empty( $attributes['available_agent_services'] ) ) {
            $this->available_agent_service_service->update_by_service( $service_id, $attributes['available_agent_services'] );
        }

        $this->invalidate_records_cache();
        $service = $this->find_by_id_with_info( $service_id );
        do_action( 'bookster_after_insert_service', $service );
        return $service;
    }

    public function find_and_update_position( int $service_id, int $service_category_id, int $position ) {
        $service = $this->find_by_id( $service_id );

        $this->update_position(
            $service_id,
            $service->service_category_id,
            $service->position,
            $service_category_id,
            $position
        );
        return $this->find_by_id_with_info( $service->service_id );
    }

    public function move_all_to_another_category( int $from_service_category_id, int $to_service_category_id ): void {
        if ( $from_service_category_id === $to_service_category_id ) {
            return;
        }

        $services             = $this->find_where(
            [
                'service_category_id' => $from_service_category_id,
                'order_by'            => 'position',
                'order'               => 'ASC',
            ]
        );
        $to_category_services = $this->find_where(
            [ 'service_category_id' => $to_service_category_id ]
        );

        $positions    = array_map(
            function ( $service ) {
                return (int) $service->position;
            },
            $to_category_services
        );
        $max_position = empty( $positions ) ? 0 : max( $positions );

        foreach ( $services as $service ) {
            ++$max_position;
            $current = $this->find_by_id( $service->service_id );
            $this->update_position(
                $current->service_id,
                $current->service_category_id,
                $current->position,
                $to_service_category_id,
                $max_position
            );
        }
    }

    private function update_position(
        int $service_id,
        int $old_service_category_id,
        int $old_position,
        int $new_service_category_id,
        int $new_position
    ) {

        global $wpdb;
        $service_table = ServiceModel::get_tablename();
        if ( $old_service_category_id === $new_service_category_id
            && $old_position < $new_position ) {
            // Adjust new position to account for Closing the gap

            ++$new_position;
        }

        // Make space for the new position
        $this->exec_wpdb_query(
            $wpdb->prepare(
                "UPDATE $service_table
                SET position = position + 1
                WHERE service_category_id = %d AND position >= %d
                ORDER BY position DESC",
                $new_service_category_id,
                $new_position
            )
        );

        // Update the service
        $this->exec_wpdb_query(
            $wpdb->prepare(
                "UPDATE $service_table,
                (SELECT IFNULL(max(position),0) + 1 as max_position FROM $service_table WHERE service_category_id = %d) as max_position
                SET service_category_id = %d, position = LEAST(%d, max_position.max_position)
                WHERE service_id = %d",
                $new_service_category_id,
                $new_service_category_id,
                $new_position,
                $service_id
            )
        );

        // Close the gap
        $this->exec_wpdb_query(
            $wpdb->prepare(
                "UPDATE $service_table
                SET position = position - 1
                WHERE service_category_id = %d AND position > %d
                ORDER BY position ASC",
                $old_service_category_id,
                $old_position
            )
        );

        $this->invalidate_records_cache();
    }

    public function update( int $service_id, array $data ): ServiceModel {
        $service = $this->find_by_id( $service_id );
        ProFeatures::require_for_service_save( $data, $service );
        $data = ServiceRows::for_save(
            $data,
            [
                'price'             => $service->price,
                'duration'          => $service->duration,
                'booking_unit'      => $service->booking_unit,
                'advanced_duration' => $service->advanced_duration,
            ],
            ProFeatures::on()
        );

        if ( isset( $data['service_category_id'] ) && $service->service_category_id !== $data['service_category_id'] ) {
            $this->update_position(
                $service_id,
                $service->service_category_id,
                $service->position,
                $data['service_category_id'],
                PHP_INT_MAX
            );
        }
        unset( $data['service_category_id'] );
        unset( $data['position'] );

        $success = $service->update( ServiceModel::prepare_saved_data( self::empty_compare_at_to_null( $data ) ) );
        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Service: ' . $wpdb->last_error ) );
        }

        if ( ! empty( $data['available_agent_services'] ) ) {
            $this->available_agent_service_service->update_by_service( $service_id, $data['available_agent_services'] );
        }

        $service = $this->find_by_id_with_info( $service->service_id );
        do_action( 'bookster_after_update_service', $service );
        return $service;
    }

    public function delete( int $service_id ): bool {
        $service = $this->find_by_id( $service_id );

        $service_table                 = ServiceModel::get_tablename();
        $service_meta_table            = ServiceMetaModel::get_tablename();
        $available_agent_service_table = AvailableAgentServiceModel::get_tablename();

        $appointment_table      = AppointmentModel::get_tablename();
        $appointment_meta_table = AppointmentMetaModel::get_tablename();
        $assignment_table       = AssignmentModel::get_tablename();
        $assignment_meta_table  = AssignmentMetaModel::get_tablename();
        $booking_table          = BookingModel::get_tablename();
        $booking_meta_table     = BookingMetaModel::get_tablename();

        global $wpdb;
        $booking_ids = array_map(
            'intval',
            $wpdb->get_col( // phpcs:ignore WordPress.DB
                $wpdb->prepare(
                    "SELECT booking.booking_id FROM $booking_table as booking
                    JOIN $appointment_table as appointment ON appointment.appointment_id = booking.appointment_id
                    WHERE appointment.service_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $service_id
                )
            )
        );
        /** This action is documented in AppointmentsService::delete(). */
        do_action( 'bookster_bookings_deleting', $booking_ids, 0 );
        $query  = $wpdb->prepare(
            "DELETE service, service_meta, available_agent_service,
                appointment, appointment_meta_of_appointment, assignment_of_appointment, assignment_meta_of_appointment, booking_of_appointment, booking_meta_of_appointment
            FROM $service_table as service
            LEFT JOIN $service_meta_table as service_meta ON service_meta.service_id = service.service_id
            LEFT JOIN $available_agent_service_table as available_agent_service ON available_agent_service.service_id = service.service_id

            LEFT JOIN $appointment_table as appointment ON appointment.service_id = service.service_id
            LEFT JOIN $appointment_meta_table as appointment_meta_of_appointment ON appointment_meta_of_appointment.appointment_id = appointment.appointment_id

            LEFT JOIN $assignment_table as assignment_of_appointment ON assignment_of_appointment.appointment_id = appointment.appointment_id
            LEFT JOIN $assignment_meta_table as assignment_meta_of_appointment ON assignment_meta_of_appointment.appointment_id = assignment_of_appointment.appointment_id

            LEFT JOIN $booking_table as booking_of_appointment ON booking_of_appointment.appointment_id = appointment.appointment_id
            LEFT JOIN $booking_meta_table as booking_meta_of_appointment ON booking_meta_of_appointment.appointment_id = appointment.appointment_id

            WHERE service.service_id=%d",
            $service_id
        );
        $result = $this->exec_wpdb_query( $query, 'Deleting Service' );
        OrdersService::get_instance()->delete_empty_orders();
        /** This action is documented in AppointmentsService::delete(). */
        do_action( 'bookster_bookings_deleted', $booking_ids, 0 );

        // Close the gap
        $this->exec_wpdb_query(
            $wpdb->prepare(
                "UPDATE $service_table
                SET position = position - 1
                WHERE service_category_id = %d AND position >= %d
                ORDER BY position ASC",
                $service->service_category_id,
                $service->position
            )
        );

        $this->invalidate_records_cache();
        do_action( 'bookster_after_delete_service', $service_id );
        return $result;
    }

    /**
     * Availability links for service rows from `create_builder_find_where_with_info()`.
     *
     * @param array[] $rows
     * @return array[]
     */
    public function attach_relations( array $rows ): array {
        return AvailableAgentServiceService::get_instance()->attach_to_rows( $rows, 'service_id' );
    }

    public function create_builder_find_where_with_info( array $args ): QueryBuilder {
        $builder = ServiceModel::create_where_builder( $this->prepare_where_args( $args ), 'service' );

        $builder->select( 'service.*' )
            ->group_by( 'service.service_id' );

        if ( ! isset( $args['order_by'] ) ) {
            $builder->order_by( 'service_category_id', 'ASC' );
            $builder->order_by( 'position', 'ASC' );
        }

        $builder = apply_filters( 'bookster_service_info_query_builder', $builder );
        return $builder;
    }

    /**
     * The form sends '' for a cleared compare-at price, which MySQL rejects for a decimal column.
     *
     * @param  array $data
     * @return array
     */
    private static function empty_compare_at_to_null( array $data ): array {
        if ( array_key_exists( 'compare_at_price', $data ) && '' === $data['compare_at_price'] ) {
            $data['compare_at_price'] = null;
        }
        return $data;
    }
}
