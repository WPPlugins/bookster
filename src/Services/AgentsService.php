<?php
namespace Bookster\Services;

use Bookster\Features\Auth\AgentPermissions;
use Bookster\Features\Auth\Roles;
use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Models\AgentModel;
use Bookster\Models\AgentMetaModel;
use Bookster\Models\AvailableAgentServiceModel;
use Bookster\Models\AssignmentModel;
use Bookster\Models\AssignmentMetaModel;
use Bookster\Models\BookingModel;
use Bookster\Models\BookingMetaModel;
use Bookster\Models\AppointmentModel;
use Bookster\Models\AppointmentMetaModel;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Errors\ForbiddenException;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Models\Database\QueryBuilder;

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

    /**
     * @param array $args
     * @return AgentModel[]
     */
    public function find_where( array $args ): array {
        $agents = AgentModel::where( $this->prepare_where_args( $args ) );
        $this->validate_wpdb_query();

        return $agents;
    }

    /**
     * @param array $args
     * @return int
     */
    public function count_where( array $args ): int {
        $count = AgentModel::count( $this->prepare_count_args( $args ) );
        $this->validate_wpdb_query();

        return $count;
    }

    /**
     * @param array $args
     * @return AgentModel[]
     */
    public function find_where_with_info( array $args ): array {
        $builder = $this->create_builder_find_where_with_info( $this->prepare_where_args( $args ) );
        $agents  = $builder->get();
        $this->validate_wpdb_query();

        return array_map( [ AgentModel::class, 'init_from_data' ], $this->attach_relations( $agents ) );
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

    /**
     * @param AgentModel $agent
     * @param \WP_User   $wp_user
     */
    public function user_may_act_as( AgentModel $agent, \WP_User $wp_user ): bool {
        return AgentPermissions::is_agents_user( $agent->wp_user_id, (int) $wp_user->ID );
    }

    /**
     * The agent, when the logged-in user is that agent: `as-agent` routes take any agent id with the agent cap.
     *
     * @param int $agent_id
     * @throws ForbiddenException For another agent's id.
     */
    public function require_current_user_agent( int $agent_id ): AgentModel {
        $agent = $this->find_by_id_with_info( $agent_id );
        if ( ! $this->user_may_act_as( $agent, wp_get_current_user() ) ) {
            throw new ForbiddenException( "You don't have Permisson to do this !!" );
        }
        return $agent;
    }

    public function find_by_id_with_info( int $agent_id ): AgentModel {
        $builder    = $this->create_builder_find_where_with_info( [ 'agent.agent_id' => $agent_id ] );
        $attributes = $builder->first();
        $this->validate_wpdb_query();

        if ( ! $attributes ) {
            throw new NotFoundException( 'Agent Not Found', ObjectTypeEnum::AGENT, $agent_id );
        }
        return AgentModel::init_from_data( $this->attach_relations( [ $attributes ] )[0] );
    }

    public function insert( array $attributes, bool $skip_wp_user_connection = false ): AgentModel {
        if ( ! $skip_wp_user_connection && $this->is_auto_link_wp_users() ) {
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
            $this->available_agent_service_service->update_by_agent( $agent->agent_id, $attributes['available_agent_services'] );
        }

        $agent = $this->find_by_id_with_info( $agent->agent_id );
        do_action( 'bookster_after_insert_agent', $agent );
        return $agent;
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
            $this->available_agent_service_service->update_by_agent( $agent_id, $data['available_agent_services'] );
        }

        $agent = $this->find_by_id_with_info( $agent->agent_id );
        do_action( 'bookster_after_update_agent', $agent );
        return $agent;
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
                    "SELECT DISTINCT booking.booking_id FROM $booking_table as booking
                    JOIN $assignment_table as assignment ON assignment.appointment_id = booking.appointment_id
                    WHERE assignment.agent_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $agent_id
                )
            )
        );
        /** This action is documented in AppointmentsService::delete(). */
        do_action( 'bookster_bookings_deleting', $booking_ids, 0 );
        $query  = $wpdb->prepare(
            "DELETE agent, agent_meta, available_agent_service, assignment,
                appointment, appointment_meta_of_appointment, assignment_of_appointment, assignment_meta_of_appointment, booking_of_appointment, booking_meta_of_appointment
            FROM $agent_table as agent
            LEFT JOIN $agent_meta_table as agent_meta ON agent_meta.agent_id = agent.agent_id
            LEFT JOIN $available_agent_service_table as available_agent_service ON available_agent_service.agent_id = agent.agent_id

            LEFT JOIN $assignment_table as assignment ON assignment.agent_id = agent.agent_id
            LEFT JOIN $appointment_table as appointment ON appointment.appointment_id = assignment.appointment_id
            LEFT JOIN $appointment_meta_table as appointment_meta_of_appointment ON appointment_meta_of_appointment.appointment_id = appointment.appointment_id

            LEFT JOIN $assignment_table as assignment_of_appointment ON assignment_of_appointment.appointment_id = appointment.appointment_id
            LEFT JOIN $assignment_meta_table as assignment_meta_of_appointment ON assignment_meta_of_appointment.appointment_id = assignment_of_appointment.appointment_id

            LEFT JOIN $booking_table as booking_of_appointment ON booking_of_appointment.appointment_id = appointment.appointment_id
            LEFT JOIN $booking_meta_table as booking_meta_of_appointment ON booking_meta_of_appointment.appointment_id = appointment.appointment_id

            WHERE agent.agent_id=%d",
            $agent_id
        );
        $result = $this->exec_wpdb_query( $query, 'Deleting Agent' );
        OrdersService::get_instance()->delete_empty_orders();
        /** This action is documented in AppointmentsService::delete(). */
        do_action( 'bookster_bookings_deleted', $booking_ids, 0 );
        $this->invalidate_records_cache();
        do_action( 'bookster_after_delete_agent', $agent_id );
        return $result;
    }

    public function update_many( array $ids, array $data ) {
        $affected_rows = AgentModel::update_where(
            AgentModel::prepare_saved_data( $data ),
            [
                'raw' => AgentModel::build_in_query( $ids, '%d', 'agent_id' ),
            ]
        );

        if ( false === $affected_rows ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Agent: ' . $wpdb->last_error ) );
        }

        $this->invalidate_records_cache();
        do_action( 'bookster_after_update_agents_bulk', $ids, $data );
        return $affected_rows;
    }

    public function is_auto_link_wp_users(): bool {
        $permissions_settings = $this->settings_service->get_manager_data()['permissionsSettings'];
        return 'auto' === $permissions_settings['agents_link_wp_users'];
    }

    /**
     * Availability links for agent rows from `create_builder_find_where_with_info()`.
     *
     * @param array[] $rows
     * @return array[]
     */
    public function attach_relations( array $rows ): array {
        return AvailableAgentServiceService::get_instance()->attach_to_rows( $rows, 'agent_id' );
    }

    public function create_builder_find_where_with_info( array $args ): QueryBuilder {
        global $wpdb;
        $builder = AgentModel::create_where_builder( $this->prepare_where_args( $args ), 'agent' );

        $builder->select( 'agent.*' )
            ->select( "users.`display_name` as 'wp_user_display_name'" )
            ->join(
                "$wpdb->users as `users`",
                [ [ 'raw' => 'agent.wp_user_id = users.ID' ] ],
                'LEFT',
                false
            )
            ->group_by( 'agent.agent_id' );

        if ( ! isset( $args['order_by'] ) ) {
            $builder->order_by( 'activated', 'DESC' );
            $builder->order_by( 'priority', 'ASC' );
            $builder->order_by( 'visibility', 'DESC' );
            $builder->order_by( 'agent_id', 'DESC' );
        }
        return $builder;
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
