<?php
namespace Bookster\Controllers\AsAgent;

/**
 * The agent reads and edits their own profile, schedule and availability.
 */
trait AgentProfileRoutesTrait {

    public function get_agent( \WP_REST_Request $request ) {
        $agent_id = $request->get_param( 'agent_id' );
        $agent    = $this->require_agent_is_current_user( $agent_id );

        return $agent->to_array();
    }

    public function patch_profile( \WP_REST_Request $request ) {
        $agent_id = $request->get_param( 'agent_id' );
        $this->require_agent_is_current_user( $agent_id );

        $args = $request->get_json_params();
        $this->validate_arguments(
            array_keys( $args ),
            [ 'first_name', 'last_name', 'avatar_id', 'phone', 'bio' ]
        );

        $agent = $this->agents_service->update( $request->get_param( 'agent_id' ), $args );
        return $agent->to_array();
    }

    public function patch_schedule( \WP_REST_Request $request ) {
        $agent_id = $request->get_param( 'agent_id' );
        $this->require_agent_is_current_user( $agent_id );

        $args = $request->get_json_params();
        $this->validate_arguments(
            array_keys( $args ),
            [ 'weekly_schedule_enabled', 'weekly_schedule', 'dayoff_schedule_enabled', 'dayoff_schedule' ]
        );

        $agent = $this->agents_service->update( $request->get_param( 'agent_id' ), $args );
        return $agent->to_array();
    }

    public function patch_available( \WP_REST_Request $request ) {
        $agent_id = $request->get_param( 'agent_id' );
        $this->require_agent_is_current_user( $agent_id );

        $args = $request->get_json_params();
        $this->validate_arguments(
            array_keys( $args ),
            [ 'available_agent_services' ]
        );

        $agent = $this->agents_service->update( $request->get_param( 'agent_id' ), $args );
        return $agent->to_array();
    }

    public function exec_get_agent( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'get_agent' ], $request );
    }

    public function exec_patch_profile( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'patch_profile' ], $request );
    }

    public function exec_patch_schedule( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'patch_schedule' ], $request );
    }

    public function exec_patch_available( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'patch_available' ], $request );
    }
}
