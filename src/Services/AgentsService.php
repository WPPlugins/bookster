<?php
namespace Bookster\Services;

use Bookster\Features\Auth\Roles;
use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Models\AgentModel;
use Bookster\Models\AgentMetaModel;
use Bookster\Models\BaseDataModel;
use Bookster\Models\AvailableAgentServiceModel;
use Bookster\Models\AppointmentAgentModel;
use Bookster\Models\AppointmentCustomerModel;
use Bookster\Models\AppointmentModel;
use Bookster\Models\AppointmentMetaModel;
use Bookster\Models\TransactionModel;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Utils\DatabaseUtils;
use TenQuality\WP\Database\QueryBuilder;

/**
 * Service Service
 *
 * @method static AgentsService get_instance()
 */
class AgentsService extends BaseService {
    use SingletonTrait;

    /** @var SettingsService */
    private $settings_service;
    /** @var WPUsersService */
    private $wp_users_service;
    /** @var AvailableAgentServiceService */
    private $available_agent_service_service;

    protected function __construct() {
        $this->settings_service                = SettingsService::get_instance();
        $this->wp_users_service                = WPUsersService::get_instance();
        $this->available_agent_service_service = AvailableAgentServiceService::get_instance();
    }

    public function find_where( array $args ): array {
        $agents = AgentModel::where( $this->prepare_where_args( $args ) );
        $this->validate_wpdb_query();

        return array_map( [ BaseDataModel::class, 'cast_attributes' ], $agents );
    }

    public function count_where( array $args ): int {
        $count = AgentModel::count( $this->prepare_count_args( $args ) );
        $this->validate_wpdb_query();

        return $count;
    }

    public function find_where_with_info( array $args ): array {
        $builder = $this->create_builder_find_where_with_info( $this->prepare_where_args( $args ) );
        DatabaseUtils::extend_group_concat();
        $agents = $builder->get( ARRAY_A );
        $this->validate_wpdb_query();

        return array_map( [ $this, 'map_model_with_info' ], $agents );
    }

    /**
     * @param array $args
     * @return AgentModel|null
     */
    public function find_one_with_info( array $args ) {
        $agents_models = $this->find_where_with_info( $args );
        return ! empty( $agents_models ) ? $agents_models[0] : null;
    }

    public function find_by_id( int $agent_id ): AgentModel {
        $agent = AgentModel::find( $agent_id );
        if ( ! $agent ) {
            throw new NotFoundException( 'Agent Not Found', ObjectTypeEnum::AGENT, $agent_id );
        }
        return $agent;
    }

    public function find_by_id_with_info( int $agent_id ): AgentModel {
        $builder = $this->create_builder_find_where_with_info( [ 'a.agent_id' => $agent_id ] );
        DatabaseUtils::extend_group_concat();
        $attributes = $builder->first();
        $this->validate_wpdb_query();

        if ( ! $attributes ) {
            throw new NotFoundException( 'Agent Not Found', ObjectTypeEnum::AGENT, $agent_id );
        }
        return $this->map_model_with_info( (array) $attributes );
    }

    public function insert( array $attributes ): AgentModel {
        if ( $this->is_auto_link_wp_users() ) {
            $attributes['wp_user_id'] = $this->connect(
                $attributes['email'],
                $attributes['first_name'],
                $attributes['last_name']
            );
        }

        $agent = AgentModel::insert( AgentModel::prepare_saved_data( $attributes ) );
        if ( is_null( $agent ) ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Agent: ' . $wpdb->last_error ) );
        }

        if ( ! empty( $attributes['available_agent_services'] ) ) {
            $this->available_agent_service_service->updateByAgent( $agent->agent_id, $attributes['available_agent_services'] );
        }

        return $this->find_by_id_with_info( $agent->agent_id );
    }

    public function update( int $agent_id, array $data ): AgentModel {
        $agent = AgentModel::find( $agent_id );
        if ( ! $agent ) {
            throw new NotFoundException( 'Agent Not Found', ObjectTypeEnum::AGENT, $agent_id );
        }

        $success = $agent->update( AgentModel::prepare_saved_data( $data ) );
        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Agent: ' . $wpdb->last_error ) );
        }

        if ( ! empty( $data['available_agent_services'] ) ) {
            $this->available_agent_service_service->updateByAgent( $agent_id, $data['available_agent_services'] );
        }

        return $this->find_by_id_with_info( $agent->agent_id );
    }

    public function connect( string $email, string $first_name, string $last_name ): int {
        return $this->wp_users_service->maybe_generate_wp_user(
            $email,
            $first_name,
            $last_name,
            Roles::AGENT_ROLE
        );
    }

    public function delete( int $agent_id ): bool {
        $agent = AgentModel::find( $agent_id );
        if ( ! $agent ) {
            throw new NotFoundException( 'Agent Not Found', ObjectTypeEnum::AGENT, $agent_id );
        }

        $agent_table                   = AgentModel::get_tablename();
        $agent_meta_table              = AgentMetaModel::get_tablename();
        $available_agent_service_table = AvailableAgentServiceModel::get_tablename();

        $appointment_agent_table    = AppointmentAgentModel::get_tablename();
        $appointment_table          = AppointmentModel::get_tablename();
        $appointment_customer_table = AppointmentCustomerModel::get_tablename();
        $appointment_meta_table     = AppointmentMetaModel::get_tablename();
        $transaction_table          = TransactionModel::get_tablename();

        global $wpdb;
        $query = $wpdb->prepare(
            "DELETE agent, agent_meta, available_agent_service,
                appointment, appointment_agent_of_appointment, appointment_customer_of_appointment, appointment_meta_of_appointment, transaction_of_appointment
            FROM $agent_table as agent
            LEFT JOIN $agent_meta_table as agent_meta ON agent_meta.agent_id = agent.agent_id
            LEFT JOIN $available_agent_service_table as available_agent_service ON available_agent_service.agent_id = agent.agent_id

            LEFT JOIN $appointment_agent_table as appointment_agent ON appointment_agent.agent_id = agent.agent_id
            LEFT JOIN $appointment_table as appointment ON appointment.appointment_id = appointment_agent.appointment_id

            LEFT JOIN $appointment_agent_table as appointment_agent_of_appointment ON appointment_agent_of_appointment.appointment_id = appointment.appointment_id
            LEFT JOIN $appointment_customer_table as appointment_customer_of_appointment ON appointment_customer_of_appointment.appointment_id = appointment.appointment_id
            LEFT JOIN $appointment_meta_table as appointment_meta_of_appointment ON appointment_meta_of_appointment.appointment_id = appointment.appointment_id
            LEFT JOIN $transaction_table as transaction_of_appointment ON transaction_of_appointment.appointment_id = appointment.appointment_id
            WHERE agent.agent_id=%d",
            $agent_id
        );
        return $this->exec_wpdb_query( $query, 'Deleting Agent' );
    }

    public function is_auto_link_wp_users(): bool {
        $permissions_settings = $this->settings_service->get_manager_data()['permissionsSettings'];
        return 'auto' === $permissions_settings['agents_link_wp_users'];
    }

    private function create_builder_find_where_with_info( array $args ): QueryBuilder {
        global $wpdb;
        $builder = AgentModel::create_where_builder( $this->prepare_where_args( $args ), 'a' );

        $builder->select( 'a.*' )
            ->select( "users.`display_name` as 'wp_user_display_name'" )
            ->select(
                "CONCAT('[', GROUP_CONCAT(
                    CONCAT('{',
                        '\"available_agent_service_id\":', avai_agent_service.`available_agent_service_id`, ',',
                        '\"agent_id\":', avai_agent_service.`agent_id`, ',',
                        '\"service_id\":', avai_agent_service.`service_id`, ',',
                        '\"available\":', avai_agent_service.`available`, ',',
                        '\"meta\":', IF(
                            ISNULL(avai_agent_service.`meta`), 'null',
                            CONCAT ('\"', avai_agent_service.`meta`, '\"')
                        ),
                    '}')
                ), ']') AS '_available_agent_services'"
            )
            ->join(
                AvailableAgentServiceModel::TABLE . ' as `avai_agent_service`',
                [ [ 'raw' => 'a.agent_id = avai_agent_service.agent_id' ] ],
                'LEFT'
            )
            ->join(
                "$wpdb->users as `users`",
                [ [ 'raw' => 'a.wp_user_id = users.ID' ] ],
                'LEFT',
                false
            )
            ->group_by( 'a.agent_id' );

        if ( ! isset( $args['order_by'] ) ) {
            $builder->order_by( 'activated', 'DESC' );
            $builder->order_by( 'priority', 'ASC' );
            $builder->order_by( 'visibility', 'DESC' );
            $builder->order_by( 'agent_id', 'DESC' );
        }
        return $builder;
    }

    public function map_model_with_info( array $attributes ): AgentModel {
        $agent = new AgentModel( $attributes );
        $agent = BaseDataModel::cast_attributes( $agent );

        return $agent;
    }

    public function preload_transient_attachment_posts( $agents ) {
        if ( empty( $agents ) ) {
            return;
        }

        $avatar_id_list = [];
        foreach ( $agents as $agent ) {
            $avatar_id = $agent->avatar_id;
            if ( ! empty( $avatar_id ) ) {
                $avatar_id_list[] = $avatar_id;
            }
        }

        if ( $avatar_id_list ) {
            get_posts(
                [
                    'include'   => array_unique( $avatar_id_list ),
                    'post_type' => 'attachment',
                ]
            );
        }
    }
}
