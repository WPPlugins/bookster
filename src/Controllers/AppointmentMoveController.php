<?php
namespace Bookster\Controllers;

use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\AppointmentsService;
use Bookster\Services\BookingEventService;
use Bookster\Services\AppointmentMoveService;

/** @method static AppointmentMoveController get_instance() */
class AppointmentMoveController extends BaseRestController {
    use SingletonTrait;

    /** @var AppointmentMoveService */
    private $appointment_move_service;
    /** @var AppointmentsService */
    private $appointments_service;
    /** @var BookingEventService */
    private $booking_event_service;

    protected function __construct() {
        $this->appointment_move_service = AppointmentMoveService::get_instance();
        $this->appointments_service     = AppointmentsService::get_instance();
        $this->booking_event_service    = BookingEventService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        register_rest_route(
            self::REST_NAMESPACE,
            '/appointments/(?P<appointment_id>\d+)/move',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_move_appointment' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => [
                        'appointment_id' => [
                            'type'     => 'integer',
                            'required' => true,
                        ],
                        'datetime_start' => [
                            'type'     => 'string',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );
    }

    public function move_appointment( \WP_REST_Request $request ) {
        $appointment_id = (int) $request->get_param( 'appointment_id' );
        $payload        = $request->get_json_params();
        $datetime_start = $payload['datetime_start'];
        $agent_id       = isset( $payload['agent_id'] ) ? (int) $payload['agent_id'] : null;

        if ( ! isset( $payload['acknowledged'] ) ) {
            return $this->appointment_move_service->check( $appointment_id, $datetime_start, $agent_id );
        }

        $acknowledged    = is_array( $payload['acknowledged'] ) ? $payload['acknowledged'] : [];
        $old_appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        $appointment     = $this->appointment_move_service->commit( $appointment_id, $datetime_start, $agent_id, $acknowledged );
        $this->booking_event_service->fire_appointment_updated( $appointment, $old_appointment, [ 'trigger_by' => [ 'bookster', 'manager' ] ] );
        do_action( 'bookster_manager_update_appointment', $appointment, $old_appointment );
        return $appointment->to_array();
    }

    public function exec_move_appointment( \WP_REST_Request $request ) {
        $payload = $request->get_json_params();

        if ( ! isset( $payload['acknowledged'] ) ) {
            return $this->exec_read( [ $this, 'move_appointment' ], $request );
        }

        return $this->exec_write( [ $this, 'move_appointment' ], $request );
    }
}
