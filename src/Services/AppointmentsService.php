<?php
namespace Bookster\Services;

use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Models\AppointmentModel;
use Bookster\Models\AppointmentAgentModel;
use Bookster\Models\AppointmentCustomerModel;
use Bookster\Models\ServiceModel;
use Bookster\Models\CustomerModel;
use Bookster\Models\AgentModel;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Utils\DatabaseUtils;
use Bookster\Models\AppointmentMetaModel;
use Bookster\Models\BaseDataModel;
use Bookster\Models\DTOs\BookedAppointmentDTO;
use TenQuality\WP\Database\QueryBuilder;

/**
 * Appointment Service
 *
 * @method static AppointmentsService get_instance()
 */
class AppointmentsService extends BaseService {
    use SingletonTrait;

    /** @var AppointmentAgentsService */
    private $appointment_agents_service;
    /** @var AppointmentCustomersService */
    private $appointment_customers_service;
    /** @var AppointmentMetasService */
    private $appointment_metas_service;
    /** @var TransactionsService */
    private $transactions_service;


    protected function __construct() {
        $this->appointment_agents_service    = AppointmentAgentsService::get_instance();
        $this->appointment_customers_service = AppointmentCustomersService::get_instance();
        $this->appointment_metas_service     = AppointmentMetasService::get_instance();
        $this->transactions_service          = TransactionsService::get_instance();
    }

    public function query_where_with_info( array $args ): array {
        $builder = $this->create_builder_find_where_with_info( $this->prepare_where_args( $args ) );
        $builder = $this->add_query_clauses( $builder );
        DatabaseUtils::extend_group_concat();
        $appointments = $builder->get( ARRAY_A );
        $this->validate_wpdb_query();

        return array_map( [ $this, 'map_model_with_info' ], $appointments );
    }

    /**
     * Query booked appointments, select only columns needed to check Available.
     *
     * @param array $args
     */
    public function query_booked_appts_with_info( array $args ): array {
        $builder      = $this->create_builder_find_where_with_info( $this->prepare_where_args( $args ) );
        $builder      = $this->add_booked_clauses( $builder );
        $appointments = $builder->get( ARRAY_A );
        $this->validate_wpdb_query();

        return array_map( [ $this, 'map_booked_model' ], $appointments );
    }

    public function count_where_with_info( array $args ): int {
        $builder = $this->create_builder_find_where_with_info( $this->prepare_count_args( $args ) );
        $builder = $this->add_query_select_count_clause( $builder );
        $count   = (int) $builder->value();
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

    public function find_by_id_with_info( int $appointment_id ): AppointmentModel {
        $builder = $this->create_builder_find_where_with_info( [ AppointmentModel::TABLE . '.appointment_id' => $appointment_id ] );
        $builder = $this->add_query_clauses( $builder );
        DatabaseUtils::extend_group_concat();
        $attributes = $builder->first();
        $this->validate_wpdb_query();

        if ( ! $attributes ) {
            throw new NotFoundException( 'Appointment Not Found', ObjectTypeEnum::APPOINTMENT, $appointment_id );
        }
        return $this->map_model_with_info( (array) $attributes );
    }

    public function insert( array $attributes ): AppointmentModel {
        $appointment = AppointmentModel::insert( AppointmentModel::prepare_saved_data( $attributes ) );
        if ( is_null( $appointment ) ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Appointment: ' . $wpdb->last_error ) );
        }

        $this->appointment_agents_service->update( $appointment->appointment_id, $attributes['agent_ids'] );
        $this->appointment_customers_service->update( $appointment->appointment_id, $attributes['customer_ids'] );
        return $this->find_by_id_with_info( $appointment->appointment_id );
    }

    public function update( int $appointment_id, array $data ) {
        $appointment = AppointmentModel::find( $appointment_id );
        if ( ! $appointment ) {
            throw new NotFoundException( 'Appointment Not Found', ObjectTypeEnum::APPOINTMENT, $appointment_id );
        }

        $success = $appointment->update( AppointmentModel::prepare_saved_data( $data ) );
        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Appointment: ' . $wpdb->last_error ) );
        }
        if ( isset( $data['agent_ids'] ) ) {
            $this->appointment_agents_service->update( $appointment->appointment_id, $data['agent_ids'] );
        }
        if ( isset( $data['customer_ids'] ) ) {
            $this->appointment_customers_service->update( $appointment->appointment_id, $data['customer_ids'] );
        }
    }

    public function delete( int $appointment_id ): bool {
        $appointment = AppointmentModel::find( $appointment_id );
        if ( ! $appointment ) {
            throw new NotFoundException( 'Appointment Not Found', ObjectTypeEnum::APPOINTMENT, $appointment_id );
        }

        $this->appointment_agents_service->delete_by_appt_id( $appointment_id );
        $this->appointment_customers_service->delete_by_appt_id( $appointment_id );
        $this->appointment_metas_service->delete_by_appt_id( $appointment_id );
        $this->transactions_service->delete_by_appt_id( $appointment_id );
        $success = $appointment->delete();

        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Deleting Appointment: ' . $wpdb->last_error ) );
        }
        return $success;
    }

    private function create_builder_find_where_with_info( array $args ): QueryBuilder {
        $builder = AppointmentModel::create_where_builder( $args );

        $builder->join(
            ServiceModel::TABLE . ' as `s`',
            [ [ 'raw' => AppointmentModel::TABLE . '.service_id = s.service_id' ] ],
            'LEFT'
        )

        ->join(
            AppointmentAgentModel::TABLE . ' as `appt_agent`',
            [ [ 'raw' => AppointmentModel::TABLE . '.appointment_id = appt_agent.appointment_id' ] ],
            'LEFT'
        )
        ->join(
            AgentModel::TABLE . ' as `a`',
            [ [ 'raw' => 'appt_agent.agent_id = a.agent_id' ] ],
            'LEFT'
        )

        ->join(
            AppointmentCustomerModel::TABLE . ' as `appt_customer`',
            [ [ 'raw' => AppointmentModel::TABLE . '.appointment_id = appt_customer.appointment_id' ] ],
            'LEFT'
        )
        ->join(
            CustomerModel::TABLE . ' as `c`',
            [ [ 'raw' => 'appt_customer.customer_id = c.customer_id' ] ],
            'LEFT'
        );

        if ( ! isset( $args['order_by'] ) ) {
            $builder->order_by( 'datetime_start', 'DESC' );
        }

        return $builder;
    }

    private function add_query_select_count_clause( $builder ) {
        $builder->select( 'COUNT(' . AppointmentModel::TABLE . '.appointment_id)' );
        return $builder;
    }

    private function add_query_clauses( $builder ) {
        $builder->select( AppointmentModel::TABLE . '.*' )
        ->select(
            "CONCAT('{',
                '\"service_id\":', s.`service_id`, ',',
                '\"service_category_id\":', s.`service_category_id`, ',',
                '\"theme_color\":', '\"', s.`theme_color`, '\"', ',',
                '\"name\":', '\"', s.`name`, '\"', ',',
                '\"price\":', '\"', s.`price`, '\"',
            '}') AS 'service'"
        )

        ->select(
            "CONCAT('[', GROUP_CONCAT( DISTINCT
                CONCAT('{',
                    '\"agent_id\":', a.`agent_id`, ',',
                    '\"avatar_id\":', IFNULL( a.`avatar_id`, 'null' ), ',',
                    '\"first_name\":', '\"', a.`first_name`, '\"', ',',
                    '\"last_name\":', '\"', a.`last_name`, '\"', ',',
                    '\"email\":', '\"', a.`email`, '\"', ',',
                    '\"phone\":', '\"', a.`phone`, '\"',
                '}')
            ), ']') AS '_agents'"
        )
        ->select(
            "CONCAT('[', GROUP_CONCAT( DISTINCT a.`agent_id` ), ']') AS 'agent_ids'"
        )

        ->select(
            "CONCAT('[', GROUP_CONCAT( DISTINCT
                CONCAT('{',
                    '\"customer_id\":', c.`customer_id`, ',',
                    '\"avatar_id\":', IFNULL( c.`avatar_id`, 'null' ), ',',
                    '\"first_name\":', '\"', c.`first_name`, '\"', ',',
                    '\"last_name\":', '\"', c.`last_name`, '\"', ',',
                    '\"email\":', '\"', c.`email`, '\"', ',',
                    '\"phone\":', '\"', c.`phone`, '\"',
                '}')
            ), ']') AS '_customers'"
        )
        ->select(
            "CONCAT('[', GROUP_CONCAT( DISTINCT c.`customer_id` ), ']') AS 'customer_ids'"
        )
        ->select( 'details_am.`meta_value` AS `bookingDetails`' )

        ->join(
            AppointmentMetaModel::TABLE . ' as `details_am`',
            [ [ 'raw' => AppointmentModel::TABLE . ".appointment_id = details_am.appointment_id AND details_am.meta_key = 'bookingDetails'" ] ],
            'LEFT'
        );

        $builder->group_by( AppointmentModel::TABLE . '.appointment_id' );

        $builder = apply_filters( 'bookster_appointment_info_query_builder', $builder );

        return $builder;
    }

    private function add_booked_clauses( $builder ) {

        $builder->select( AppointmentModel::TABLE . '.appointment_id' )
        ->select( AppointmentModel::TABLE . '.service_id' )
        ->select( AppointmentModel::TABLE . '.location_id' )
        ->select( AppointmentModel::TABLE . '.book_status' )
        ->select( AppointmentModel::TABLE . '.payment_status' )
        ->select( AppointmentModel::TABLE . '.datetime_start' )
        ->select( AppointmentModel::TABLE . '.datetime_end' )
        ->select( AppointmentModel::TABLE . '.utc_datetime_start' )
        ->select( AppointmentModel::TABLE . '.abs_min_start' )
        ->select( AppointmentModel::TABLE . '.abs_min_end' )
        ->select( AppointmentModel::TABLE . '.buffer_before' )
        ->select( AppointmentModel::TABLE . '.buffer_after' )
        ->select( AppointmentModel::TABLE . '.busy_abs_min_start' )
        ->select( AppointmentModel::TABLE . '.busy_abs_min_end' )
        ->select( AppointmentModel::TABLE . '.busy_datetime_start' )
        ->select( AppointmentModel::TABLE . '.busy_datetime_end' )

        ->select(
            "CONCAT('[', GROUP_CONCAT( DISTINCT a.`agent_id` ), ']') AS 'agent_ids'"
        )
        ->select(
            "CONCAT('[', GROUP_CONCAT( DISTINCT c.`customer_id` ), ']') AS 'customer_ids'"
        );

        $builder->group_by( AppointmentModel::TABLE . '.appointment_id' );

        $builder = apply_filters( 'bookster_appointment_booked_query_builder', $builder );

        return $builder;
    }

    public function map_model_with_info( array $attributes ): AppointmentModel {
        $appt = new AppointmentModel( $attributes );

        $appt = apply_filters( 'data_model_' . AppointmentModel::TABLE, $appt );

        return $appt;
    }

    public function map_booked_model( array $attributes ): BookedAppointmentDTO {
        $appt = new BookedAppointmentDTO( $attributes );
        $appt = BaseDataModel::cast_attributes( $appt );

        return $appt;
    }
}
