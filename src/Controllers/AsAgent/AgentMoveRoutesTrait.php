<?php
namespace Bookster\Controllers\AsAgent;

use Bookster\Features\Auth\AgentPermissions;
use Bookster\Features\Auth\Caps;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Errors\SlotUnavailableException;
use Bookster\Features\Order\OrderMoveItems;
use Bookster\Features\Slot\PlacementCore;
use Bookster\Models\AppointmentModel;
use Bookster\Services\OrderMoveService;
use Bookster\Services\SlotEnforcementService;

/**
 * The agent moves an appointment, a booking or a whole order.
 */
trait AgentMoveRoutesTrait {

    /**
     * Without `acknowledged`: check only. With it: write the move. Agents never override.
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function move_appointment( \WP_REST_Request $request ) {
        $agent_id       = (int) $request->get_url_params()['agent_id'];
        $appointment_id = (int) $request->get_url_params()['appointment_id'];
        [ $datetime_start, $target_agent_id, $acknowledged ] = $this->move_payload( $request );

        $this->require_agent_is_current_user( $agent_id );
        $old_appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        $this->require_appointment_assign_to_agent( $old_appointment, $agent_id );
        $this->deny_if( AgentPermissions::move_denial( Caps::current_agent_appointment_caps(), $agent_id, $target_agent_id, $acknowledged ) );

        $check = $this->appointment_move_service->check( $appointment_id, $datetime_start, $target_agent_id );
        if ( null === $acknowledged ) {
            return $check;
        }
        $this->reject_enforced( $check, $old_appointment, $agent_id, $datetime_start, $acknowledged );

        $appointment = $this->appointment_move_service->apply_move( $appointment_id, $datetime_start, $target_agent_id, AgentPermissions::move_replaces( $agent_id, $target_agent_id, null ) );
        do_action( 'bookster_agent_update_appointment', $appointment, $old_appointment );
        $this->booking_event_service->fire_appointment_updated( $appointment, $old_appointment, [ 'trigger_by' => [ 'bookster', 'agent' ] ] );
        return $appointment->to_array();
    }

    /**
     * Move one booking: split into a new appointment or join a group. Same check / commit
     * contract as the manager route.
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function move_booking( \WP_REST_Request $request ) {
        $agent_id   = (int) $request->get_url_params()['agent_id'];
        $booking_id = (int) $request->get_url_params()['booking_id'];
        [ $datetime_start, $target_agent_id, $acknowledged ] = $this->move_payload( $request );

        $this->require_agent_is_current_user( $agent_id );
        $booking     = $this->bookings_service->get_booking( $booking_id );
        $appointment = $this->appointments_service->find_by_id_with_info( (int) $booking->appointment_id );
        $this->require_appointment_assign_to_agent( $appointment, $agent_id );
        $this->deny_if( AgentPermissions::move_denial( Caps::current_agent_appointment_caps(), $agent_id, $target_agent_id, $acknowledged ) );

        $check = $this->booking_placement_service->check( $booking_id, $datetime_start, $target_agent_id );
        if ( null === $acknowledged ) {
            unset( $check['new_capacity'] );
            return $check;
        }
        $this->reject_enforced( $check, $appointment, $agent_id, $datetime_start, $acknowledged );

        return $this->booking_placement_service
            ->apply( $booking_id, $datetime_start, $target_agent_id, $check, [ 'bookster', 'agent' ] )
            ->to_array();
    }

    /**
     * Move several appointments of one order, all or none. Every appointment must be the agent's;
     * enforced conflicts reject the whole move, and agents never override.
     *
     * @param \WP_REST_Request $request
     * @param int[]|null       $locked  Agents the write holds; null for a check.
     * @return array
     */
    public function move_order( \WP_REST_Request $request, ?array $locked = null ) {
        $order_id = (int) $request->get_url_params()['order_id'];
        $payload  = (array) $request->get_json_params();
        $items    = $this->authorize_order_move( $request );

        $loaded  = $this->order_move_service->load( $order_id, $items, $locked );
        $checked = $this->order_move_service->check( $loaded );
        if ( null === $locked ) {
            return [ 'items' => $checked ];
        }
        $this->order_move_service->reject_unacknowledged(
            $checked,
            OrderMoveService::acknowledged( $payload['acknowledged'] ),
            false,
            [
                'order_id'   => $order_id,
                'agent_id'   => (int) $request->get_url_params()['agent_id'],
                'trigger_by' => 'agent',
            ]
        );
        return $this->order_move_service->apply( $loaded );
    }

    /**
     * The agent may move every appointment the items name, to the agents they name. Runs before
     * anything else is read about the order, and before any lock is taken.
     *
     * @param \WP_REST_Request $request
     * @return array[] The items, each taking over the agent's own place unless it names another.
     */
    private function authorize_order_move( \WP_REST_Request $request ): array {
        $agent_id = (int) $request->get_url_params()['agent_id'];
        $payload  = (array) $request->get_json_params();
        $ack      = isset( $payload['acknowledged'] ) ? OrderMoveService::acknowledged( $payload['acknowledged'] ) : null;

        $this->require_agent_is_current_user( $agent_id );
        $items = OrderMoveItems::parse( $payload['items'] ?? null );
        foreach ( $items as &$item ) {
            $item['replaces_agent_id'] = AgentPermissions::move_replaces( $agent_id, $item['agent_id'], $item['replaces_agent_id'] );
            $this->require_appointment_assign_to_agent( $this->appointments_service->find_by_id_with_info( $item['appointment_id'] ), $agent_id );
            $this->deny_if( AgentPermissions::move_denial( Caps::current_agent_appointment_caps(), $agent_id, $item['agent_id'], $ack, $item['replaces_agent_id'] ) );
        }
        unset( $item );
        return $items;
    }

    /**
     * The agent's own appointments of the order that may still move.
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function get_movable( \WP_REST_Request $request ) {
        $agent_id = (int) $request->get_url_params()['agent_id'];
        $this->require_agent_is_current_user( $agent_id );
        $this->require_agent_cap( Caps::AGENT_MOVE_APPOINTMENT_CAP );
        $movable = $this->order_move_service->movable( (int) $request->get_url_params()['order_id'], $agent_id );
        return [ 'appointments' => array_map( static fn( $appointment ) => $appointment->to_array(), $movable ) ];
    }

    /**
     * @param \WP_REST_Request $request
     * @return array{0: string, 1: int|null, 2: string[]|null} Start, target agent, acknowledged codes (null = check only).
     */
    private function move_payload( \WP_REST_Request $request ): array {
        $payload = (array) $request->get_json_params();
        return [
            sanitize_text_field( (string) ( $payload['datetime_start'] ?? '' ) ),
            isset( $payload['agent_id'] ) ? (int) $payload['agent_id'] : null,
            isset( $payload['acknowledged'] )
                ? ( is_array( $payload['acknowledged'] ) ? array_map( 'sanitize_text_field', $payload['acknowledged'] ) : [] )
                : null,
        ];
    }

    /**
     * Staff may acknowledge enforced conflicts; agents may not. Every other conflict must be acknowledged.
     *
     * @param array            $check          check() result with conflicts and policy.
     * @param AppointmentModel $appointment    Source appointment.
     * @param int              $agent_id       Requesting agent.
     * @param string           $datetime_start Requested start.
     * @param string[]         $acknowledged   Acknowledged conflict codes.
     * @throws SlotUnavailableException When the policy enforces a conflict.
     * @throws InvalidArgumentException When a conflict is not acknowledged.
     */
    private function reject_enforced( array $check, AppointmentModel $appointment, int $agent_id, string $datetime_start, array $acknowledged ): void {
        $log_detail = [
            'service_id'     => $appointment->service_id,
            'agent_id'       => $agent_id,
            'appointment_id' => $appointment->appointment_id,
            'datetime_start' => $datetime_start,
        ];
        SlotEnforcementService::reject_customer_canceled( $check['conflicts'], 'staff', $log_detail );
        $placement = [
            'result' => [ 'conflicts' => $check['conflicts'] ],
            'policy' => $check['policy'],
        ];
        if ( ! SlotEnforcementService::must_reject( $placement ) ) {
            $missing = PlacementCore::acknowledgement_missing( $check['conflicts'], $acknowledged, false );
            if ( ! empty( $missing ) ) {
                throw new InvalidArgumentException( 'Conflicts must be acknowledged before moving: ' . implode( ', ', $missing ) );
            }
            return;
        }
        throw new SlotUnavailableException(
            __( 'This time is not available. Please pick another slot.', 'bookster' ),
            $check['conflicts'][0]['code'] ?? 'busy',
            $log_detail + [ 'conflicts' => array_column( $check['conflicts'], 'code' ) ]
        );
    }

    public function exec_move_appointment( \WP_REST_Request $request ) {
        $payload = $request->get_json_params();
        return isset( $payload['acknowledged'] )
            ? $this->exec_write( [ $this, 'move_appointment' ], $request )
            : $this->exec_read( [ $this, 'move_appointment' ], $request );
    }

    public function exec_move_booking( \WP_REST_Request $request ) {
        $payload = $request->get_json_params();
        return isset( $payload['acknowledged'] )
            ? $this->exec_write( [ $this, 'move_booking' ], $request )
            : $this->exec_read( [ $this, 'move_booking' ], $request );
    }

    public function exec_get_movable( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'get_movable' ], $request );
    }

    public function exec_move_order( \WP_REST_Request $request ) {
        $payload = (array) $request->get_json_params();
        if ( ! isset( $payload['acknowledged'] ) ) {
            return $this->exec_read( [ $this, 'move_order' ], $request );
        }

        // Authorize before locking: an agent must not hold other agents' locks.
        $denied = $this->exec_read(
            function ( $request ) {
                $this->authorize_order_move( $request );
                return [];
            },
            $request
        );
        if ( is_wp_error( $denied ) ) {
            return $denied;
        }

        $response = $this->exec_locked_write(
            $this->order_move_service->agents_to_lock( $payload['items'] ?? null ),
            [ $this, 'move_order' ],
            [ OrderMoveService::class, 'to_response' ],
            $request,
            $moved
        );
        // After COMMIT, so a listener never sees rows a rollback removes.
        foreach ( $moved ?? [] as $pair ) {
            do_action( 'bookster_agent_update_appointment', $pair['new'], $pair['old'] );
            $this->booking_event_service->fire_appointment_updated( $pair['new'], $pair['old'], [ 'trigger_by' => [ 'bookster', 'agent' ] ] );
        }
        return rest_ensure_response( $response );
    }
}
