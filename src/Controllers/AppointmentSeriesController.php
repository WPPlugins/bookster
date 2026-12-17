<?php
namespace Bookster\Controllers;

use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Booking\BookingContact;
use Bookster\Features\Order\SeriesItems;
use Bookster\Features\Utils\AgentLock;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\BookingEventService;
use Bookster\Services\BookingsService;
use Bookster\Services\OrderCreatorService;
use Bookster\Services\TriggerService;
use Bookster\Features\Notice\TriggerCatalog;

/**
 * Staff create a series: several appointments for one customer as one order.
 * Without `acknowledged` the route only checks; with it, it creates.
 *
 * @method static AppointmentSeriesController get_instance()
 */
class AppointmentSeriesController extends BaseRestController {
    use SingletonTrait;

    /** @var OrderCreatorService */
    private $order_creator_service;
    /** @var BookingEventService */
    private $booking_event_service;

    protected function __construct() {
        $this->order_creator_service = OrderCreatorService::get_instance();
        $this->booking_event_service = BookingEventService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        register_rest_route(
            self::REST_NAMESPACE,
            '/appointments/series',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_post_series' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                ],
            ]
        );
    }

    public function check_series( \WP_REST_Request $request ) {
        [ $appt_input, $bookings_input, $items ] = $this->read_payload( $request );
        return $this->order_creator_service->check_staff_series( $appt_input, $bookings_input, $items );
    }

    /**
     * @param \WP_REST_Request $request
     * @return array{order: \Bookster\Models\OrderModel, appointments: \Bookster\Models\AppointmentModel[]}
     */
    public function create_series( \WP_REST_Request $request ): array {
        [ $appt_input, $bookings_input, $items ] = $this->read_payload( $request );
        $acknowledged                            = $request->get_json_params()['acknowledged'];
        return $this->order_creator_service->create_staff_series(
            $appt_input,
            BookingsService::get_instance()->staff_contacts( $bookings_input ),
            $items,
            is_array( $acknowledged ) ? $acknowledged : []
        );
    }

    public function exec_post_series( \WP_REST_Request $request ) {
        $payload = $request->get_json_params();
        if ( ! isset( $payload['acknowledged'] ) ) {
            return $this->exec_read( [ $this, 'check_series' ], $request );
        }

        $created  = null;
        $response = AgentLock::run(
            $this->agents_to_lock( $payload ),
            // A closure, not an arrow function: an arrow function captures $created by value.
            function () use ( $request, &$created ) {
                return $this->exec_write(
                    function ( $request ) use ( &$created ) {
                        $created = $this->create_series( $request );
                        return [
                            'order_id'     => (int) $created['order']->order_id,
                            'appointments' => array_map( static fn( $appointment ) => $appointment->to_array(), $created['appointments'] ),
                        ];
                    },
                    $request
                );
            }
        );

        // After COMMIT, so a listener never sees rows a rollback removes. $created is set before
        // COMMIT, so an error response means it was rolled back.
        if ( null !== $created && ! is_wp_error( $response ) ) {
            $context = [ 'trigger_by' => [ 'bookster', 'manager' ] ];
            TriggerService::get_instance()->within_order(
                (int) $created['order']->order_id,
                TriggerCatalog::ORDER_CREATED,
                function () use ( $created, $context ) {
                    foreach ( $created['appointments'] as $appointment ) {
                        do_action( 'bookster_manager_create_appointment', $appointment );
                        $this->booking_event_service->fire_appointment_created( $appointment, $context );
                    }
                    $this->booking_event_service->fire_order_created( $created['order'], $context );
                }
            );
        }

        return rest_ensure_response( $response );
    }

    /**
     * @param \WP_REST_Request $request
     * @return array{0: array, 1: array, 2: mixed}
     */
    private function read_payload( \WP_REST_Request $request ): array {
        $payload = $request->get_json_params();
        return [
            is_array( $payload['apptInput'] ?? null ) ? $payload['apptInput'] : [],
            BookingContact::normalize_bookings_input( $payload['bookingsInput'] ?? [] ),
            $payload['items'] ?? null,
        ];
    }

    /**
     * Agents the payload names, read before validation so the lock is taken first.
     *
     * @param mixed $payload
     * @return int[]
     */
    private function agents_to_lock( $payload ): array {
        $inputs = [ $payload['apptInput'] ?? [] ];
        foreach ( is_array( $payload['items'] ?? null ) ? $payload['items'] : [] as $item ) {
            $inputs[] = $item;
        }
        return SeriesItems::agent_ids( array_values( array_filter( $inputs, 'is_array' ) ) );
    }
}
