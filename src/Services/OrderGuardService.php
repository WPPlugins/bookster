<?php
namespace Bookster\Services;

use Bookster\Features\Errors\OrderLinkedException;
use Bookster\Features\Logger;
use Bookster\Features\Order\OrderPolicy;
use Bookster\Features\Order\OrderWriteDiff;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\BookingModel;
use Bookster\Models\OrderModel;

/**
 * Applies each order's policy to writes on its bookings and appointments.
 *
 * Writes from OrdersService (and payment allocation) run inside `as_order()` and skip the checks.
 * Everything else — manager, agent, customer, external API — is checked: `child` scope passes,
 * `order` and `blocked` throw OrderLinkedException (409). The actor is staff unless a caller
 * wraps the request in `with_actor()`.
 *
 * @method static OrderGuardService get_instance()
 */
class OrderGuardService extends BaseService {
    use SingletonTrait;

    /** @var int */
    private $bypass_depth = 0;
    /** @var string */
    private $actor = OrderPolicy::ACTOR_STAFF;
    /** @var array|null */
    private $policies = null;
    /** @var array<int, true> Orders whose unknown policy was already logged this request. */
    private $logged_fallbacks = [];

    protected function __construct() {
    }

    /**
     * Run order-level writes without the guard.
     *
     * @param callable $callback
     * @return mixed
     */
    public function as_order( callable $callback ) {
        ++$this->bypass_depth;
        try {
            return $callback();
        } finally {
            --$this->bypass_depth;
        }
    }

    /**
     * @param string   $actor OrderPolicy actor.
     * @param callable $callback
     * @return mixed
     */
    public function with_actor( string $actor, callable $callback ) {
        $previous    = $this->actor;
        $this->actor = $actor;
        try {
            return $callback();
        } finally {
            $this->actor = $previous;
        }
    }

    public function get_actor(): string {
        return $this->actor;
    }

    /** Core policies plus those registered by addons; `linked` always keeps its core meaning. */
    public function policies(): array {
        if ( null === $this->policies ) {
            $core           = OrderPolicy::core_policies();
            $policies       = apply_filters( 'bookster_order_policies', $core );
            $policies       = is_array( $policies ) ? $policies : [];
            $this->policies = array_merge( $policies, [ OrderPolicy::LINKED => $core[ OrderPolicy::LINKED ] ] );
        }
        return $this->policies;
    }

    /**
     * @param OrderModel  $order
     * @param string      $action OrderPolicy action.
     * @param string|null $actor  Defaults to the current actor.
     * @return string child | order | blocked.
     */
    public function resolve( OrderModel $order, string $action, ?string $actor = null ): string {
        $policies = $this->policies();
        if ( OrderPolicy::resolve_policy( $order->policy, $policies ) !== $order->policy && ! isset( $this->logged_fallbacks[ $order->order_id ] ) ) {
            $this->logged_fallbacks[ $order->order_id ] = true;
            Logger::log_warning(
                "Order #{$order->order_id} has unregistered policy \"{$order->policy}\"; using linked.",
                [
                    'order_id' => $order->order_id,
                    'policy'   => $order->policy,
                ]
            );
        }
        return OrderPolicy::resolve_child_action( $order->policy, $action, $actor ?? $this->actor, $policies );
    }

    /**
     * Booking insert: only order code sets order_id.
     *
     * @param array $attributes
     */
    public function filter_booking_insert( array $attributes ): array {
        if ( $this->bypass_depth > 0 ) {
            return $attributes;
        }
        unset( $attributes['order_id'] );
        return $attributes;
    }

    /**
     * Booking update: drops fields only order code may write, then rejects policy-controlled changes.
     *
     * @param BookingModel $old
     * @param array        $attributes
     * @return array Attributes to save.
     */
    public function filter_booking_update( BookingModel $old, array $attributes ): array {
        if ( $this->bypass_depth > 0 ) {
            return $attributes;
        }
        unset( $attributes['order_id'] );
        $order_id = self::order_id_of( $old );
        if ( 0 === $order_id ) {
            return $attributes;
        }

        $attributes = OrderWriteDiff::strip_ignored( $attributes );
        $order      = OrderModel::find( $order_id );
        if ( ! $order ) {
            return $attributes;
        }
        $stored = $old->to_array();
        foreach ( OrderWriteDiff::booking_actions( $stored, $attributes ) as $action ) {
            $this->assert_child( $order, $action, $old->booking_id, $old->appointment_id );
        }
        $payment_status = OrderWriteDiff::repriced_payment_status( $stored, $attributes );
        if ( null !== $payment_status ) {
            $attributes['payment_status'] = $payment_status;
        }
        return $attributes;
    }

    /**
     * One booking leaves its appointment for another time (split or join). Moves of the whole
     * appointment are checked on the appointment update.
     *
     * @param BookingModel $booking
     */
    public function check_booking_move( BookingModel $booking ) {
        $order_id = self::order_id_of( $booking );
        if ( $this->bypass_depth > 0 || 0 === $order_id ) {
            return;
        }
        $order = OrderModel::find( $order_id );
        if ( $order ) {
            $this->assert_child( $order, OrderPolicy::ACTION_MOVE, $booking->booking_id, $booking->appointment_id );
        }
    }

    public function check_booking_delete( BookingModel $old ) {
        $order_id = self::order_id_of( $old );
        if ( $this->bypass_depth > 0 || 0 === $order_id ) {
            return;
        }
        $order = OrderModel::find( $order_id );
        if ( $order ) {
            $this->assert_child( $order, OrderPolicy::ACTION_DELETE, $old->booking_id, $old->appointment_id );
        }
    }

    /**
     * Appointment write: a time, location or agent change is a move; a service or length change is an edit.
     *
     * @param int   $appointment_id
     * @param array $data
     */
    public function check_appointment_update( int $appointment_id, array $data ) {
        if ( $this->bypass_depth > 0 ) {
            return;
        }
        $orders = $this->orders_in_appointment( $appointment_id );
        if ( empty( $orders ) ) {
            return;
        }

        $old     = AppointmentsService::get_instance()->find_by_id_with_info( $appointment_id );
        $actions = OrderWriteDiff::appointment_actions( $old->to_array(), $data );
        foreach ( $orders as $order ) {
            foreach ( $actions as $action ) {
                $this->assert_child( $order, $action, null, $appointment_id );
            }
        }
    }

    /**
     * A whole-order move: the order's own policy may block it, and another order with a booking
     * in a moved appointment is checked as a move of its child.
     *
     * @param OrderModel $order
     * @param int[]      $appointment_ids
     */
    public function check_order_move( OrderModel $order, array $appointment_ids ) {
        if ( OrderPolicy::SCOPE_BLOCKED === $this->resolve( $order, OrderPolicy::ACTION_MOVE ) ) {
            throw new OrderLinkedException( $order->order_id, OrderPolicy::ACTION_MOVE, $this->actor, OrderPolicy::SCOPE_BLOCKED, [ 'policy' => $order->policy ] );
        }
        foreach ( $appointment_ids as $appointment_id ) {
            foreach ( $this->orders_in_appointment( $appointment_id ) as $other ) {
                if ( (int) $other->order_id !== (int) $order->order_id ) {
                    $this->assert_child( $other, OrderPolicy::ACTION_MOVE, null, $appointment_id );
                }
            }
        }
    }

    public function check_appointment_delete( int $appointment_id ) {
        if ( $this->bypass_depth > 0 ) {
            return;
        }
        foreach ( $this->orders_in_appointment( $appointment_id ) as $order ) {
            $this->assert_child( $order, OrderPolicy::ACTION_DELETE, null, $appointment_id );
        }
    }

    /**
     * @param int $appointment_id
     * @return OrderModel[] Orders with a booking in this appointment.
     */
    public function orders_in_appointment( int $appointment_id ): array {
        global $wpdb;
        $order_ids = $wpdb->get_col(
            $wpdb->prepare(
                'SELECT DISTINCT order_id FROM ' . BookingModel::get_tablename() . ' WHERE appointment_id = %d AND order_id IS NOT NULL', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $appointment_id
            )
        );
        $this->validate_wpdb_query();
        if ( empty( $order_ids ) ) {
            return [];
        }
        return array_values( array_filter( array_map( [ OrderModel::class, 'find' ], array_map( 'intval', $order_ids ) ) ) );
    }

    private function assert_child( OrderModel $order, string $action, ?int $booking_id, ?int $appointment_id ) {
        $scope = $this->resolve( $order, $action );
        if ( OrderPolicy::SCOPE_CHILD === $scope ) {
            return;
        }
        throw new OrderLinkedException(
            $order->order_id,
            $action,
            $this->actor,
            $scope,
            [
                'booking_id'     => $booking_id,
                'appointment_id' => $appointment_id,
                'policy'         => $order->policy,
            ]
        );
    }

    /**
     * DataModel has no __isset, so empty() on an attribute is always true; read the value instead.
     *
     * @param BookingModel $booking
     */
    private static function order_id_of( BookingModel $booking ): int {
        return (int) $booking->order_id;
    }
}
