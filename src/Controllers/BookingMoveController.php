<?php
namespace Bookster\Controllers;

use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\BookingPlacementService;

/** @method static BookingMoveController get_instance() */
class BookingMoveController extends BaseRestController {
    use SingletonTrait;

    /** @var BookingPlacementService */
    private $booking_placement_service;

    protected function __construct() {
        $this->booking_placement_service = BookingPlacementService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        register_rest_route(
            self::REST_NAMESPACE,
            '/bookings/(?P<booking_id>\d+)/move',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_move_booking' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => [
                        'booking_id'     => [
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

    /**
     * Without `acknowledged`: check only (conflicts, policy, outcome, target appointment).
     * With it: write the move and return the appointment the booking is now in.
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function move_booking( \WP_REST_Request $request ) {
        $booking_id     = (int) $request->get_param( 'booking_id' );
        $payload        = $request->get_json_params();
        $datetime_start = sanitize_text_field( $payload['datetime_start'] );
        $agent_id       = isset( $payload['agent_id'] ) ? (int) $payload['agent_id'] : null;

        if ( ! isset( $payload['acknowledged'] ) ) {
            $check = $this->booking_placement_service->check( $booking_id, $datetime_start, $agent_id );
            unset( $check['new_capacity'] );
            return $check;
        }

        $acknowledged = is_array( $payload['acknowledged'] ) ? array_map( 'sanitize_text_field', $payload['acknowledged'] ) : [];
        return $this->booking_placement_service
            ->commit( $booking_id, $datetime_start, $agent_id, $acknowledged, [ 'bookster', 'manager' ] )
            ->to_array();
    }

    public function exec_move_booking( \WP_REST_Request $request ) {
        $payload = $request->get_json_params();

        if ( ! isset( $payload['acknowledged'] ) ) {
            return $this->exec_read( [ $this, 'move_booking' ], $request );
        }

        return $this->exec_write( [ $this, 'move_booking' ], $request );
    }
}
