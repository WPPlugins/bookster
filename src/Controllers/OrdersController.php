<?php
namespace Bookster\Controllers;

use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\BookingEventService;
use Bookster\Services\OrderMoveService;
use Bookster\Services\OrdersService;
use Bookster\Services\TriggerService;
use Bookster\Features\Notice\TriggerCatalog;

/**
 * API Controller for Orders. Read plus the order-level safe actions; manager only.
 *
 * @method static OrdersController get_instance()
 */
class OrdersController extends BaseRestController {
    use SingletonTrait;

    const TRIGGER_BY = [ 'bookster', 'manager' ];

    /** @var OrdersService */
    private $orders_service;
    /** @var OrderMoveService */
    private $order_move_service;
    /** @var BookingEventService */
    private $booking_event_service;

    protected function __construct() {
        $this->orders_service        = OrdersService::get_instance();
        $this->order_move_service    = OrderMoveService::get_instance();
        $this->booking_event_service = BookingEventService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        register_rest_route(
            self::REST_NAMESPACE,
            '/orders/query',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_query_orders' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                ],
            ]
        );

        $order_id_args = [
            'order_id' => [
                'type'     => 'number',
                'required' => true,
            ],
        ];
        register_rest_route(
            self::REST_NAMESPACE,
            '/orders/(?P<order_id>\d+)',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_order' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => $order_id_args,
                ],
            ]
        );

        foreach ( [
            'complete-payment' => 'exec_complete_payment',
            'approve'          => 'exec_approve_order',
            'cancel'           => 'exec_cancel_order',
            'move'             => 'exec_move_order',
        ] as $action => $callback ) {
            register_rest_route(
                self::REST_NAMESPACE,
                '/orders/(?P<order_id>\d+)/' . $action,
                [
                    [
                        'methods'             => \WP_REST_Server::CREATABLE,
                        'callback'            => [ $this, $callback ],
                        'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                        'args'                => $order_id_args,
                    ],
                ]
            );
        }

        register_rest_route(
            self::REST_NAMESPACE,
            '/orders/(?P<order_id>\d+)/movable',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_movable' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => $order_id_args,
                ],
            ]
        );
    }

    public function get_movable( \WP_REST_Request $request ) {
        $now = gmdate( 'Y-m-d H:i:s' );
        return [
            'appointments' => array_map(
                static fn( $appointment ) => array_merge( $appointment->to_array(), [ 'started' => $appointment->utc_datetime_start <= $now ] ),
                $this->order_move_service->movable( (int) $request->get_param( 'order_id' ), null, true )
            ),
        ];
    }

    public function exec_get_movable( $request ) {
        return $this->exec_read( [ $this, 'get_movable' ], $request );
    }

    public function query_orders( \WP_REST_Request $request ) {
        $args = $request->get_json_params() ?? [];
        $args = array_intersect_key( $args, array_flip( [ 'customer_id', 'source', 'kind', 'policy', 'limit', 'offset', 'order_by', 'order' ] ) );
        if ( isset( $args['order_by'] ) && ! in_array( $args['order_by'], [ 'order_id', 'created_at', 'updated_at' ], true ) ) {
            unset( $args['order_by'] );
        }
        if ( isset( $args['order'] ) && ! in_array( strtoupper( (string) $args['order'] ), [ 'ASC', 'DESC' ], true ) ) {
            unset( $args['order'] );
        }

        return [
            'data'  => $this->orders_service->query( $args ),
            'total' => $this->orders_service->count( $args ),
        ];
    }

    public function get_order( \WP_REST_Request $request ) {
        return $this->orders_service->get_details( (int) $request->get_param( 'order_id' ) );
    }

    public function complete_payment( \WP_REST_Request $request ) {
        return $this->orders_service->complete_payment( (int) $request->get_param( 'order_id' ), [ 'trigger_by' => self::TRIGGER_BY ] );
    }

    public function approve_order( \WP_REST_Request $request ) {
        return $this->orders_service->set_book_status( (int) $request->get_param( 'order_id' ), BookStatusEnum::APPROVED, [ 'trigger_by' => self::TRIGGER_BY ] );
    }

    public function cancel_order( \WP_REST_Request $request ) {
        return $this->orders_service->set_book_status( (int) $request->get_param( 'order_id' ), BookStatusEnum::CANCELED, [ 'trigger_by' => self::TRIGGER_BY ] );
    }

    /**
     * Without `acknowledged`: the conflicts of every item. With it: move them all, or none.
     *
     * @param \WP_REST_Request $request
     * @param int[]|null       $locked  Agents the write holds; null for a check.
     * @return array
     */
    public function move_order( \WP_REST_Request $request, ?array $locked = null ) {
        $order_id = (int) $request->get_param( 'order_id' );
        $payload  = $request->get_json_params();
        $loaded   = $this->order_move_service->load( $order_id, $payload['items'] ?? null, $locked, true );
        $checked  = $this->order_move_service->check( $loaded );
        if ( null === $locked ) {
            return [ 'items' => $checked ];
        }

        $this->order_move_service->reject_unacknowledged(
            $checked,
            OrderMoveService::acknowledged( $payload['acknowledged'] ),
            true,
            [
                'order_id'   => $order_id,
                'trigger_by' => 'manager',
            ]
        );
        return $this->order_move_service->apply( $loaded );
    }

    public function exec_move_order( \WP_REST_Request $request ) {
        $payload = $request->get_json_params();
        if ( ! isset( $payload['acknowledged'] ) ) {
            return $this->exec_read( [ $this, 'move_order' ], $request );
        }

        $response = $this->exec_locked_write(
            $this->order_move_service->agents_to_lock( $payload['items'] ?? null ),
            [ $this, 'move_order' ],
            [ OrderMoveService::class, 'to_response' ],
            $request,
            $moved
        );
        // After COMMIT, so a listener never sees rows a rollback removes.
        if ( empty( $moved ) || is_wp_error( $response ) ) {
            return rest_ensure_response( $response );
        }
        TriggerService::get_instance()->within_order(
            (int) $request->get_param( 'order_id' ),
            TriggerCatalog::ORDER_MOVED,
            function () use ( $moved ) {
                foreach ( $moved as $pair ) {
                    $this->booking_event_service->fire_appointment_updated( $pair['new'], $pair['old'], [ 'trigger_by' => self::TRIGGER_BY ] );
                    do_action( 'bookster_manager_update_appointment', $pair['new'], $pair['old'] );
                }
            }
        );
        return rest_ensure_response( $response );
    }

    public function exec_query_orders( $request ) {
        return $this->exec_read( [ $this, 'query_orders' ], $request );
    }

    public function exec_get_order( $request ) {
        return $this->exec_read( [ $this, 'get_order' ], $request );
    }

    public function exec_complete_payment( $request ) {
        return $this->exec_write( [ $this, 'complete_payment' ], $request );
    }

    public function exec_approve_order( $request ) {
        return $this->exec_write( [ $this, 'approve_order' ], $request );
    }

    public function exec_cancel_order( $request ) {
        return $this->exec_write( [ $this, 'cancel_order' ], $request );
    }
}
