<?php
namespace Bookster\Services;

use Bookster\Features\Errors\OrderLinkedException;
use Bookster\Features\Logger;
use Bookster\Features\Order\OrderKinds;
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
    /**
     * Series dates whose service the current request swaps, by appointment: the booking's base line is
     * repriced when it is saved, and the swap is refused when it isn't.
     *
     * @var array<int, array{order_id: int, booking_id: int, service_id: int, advanced_duration_id: mixed, saved: bool}>
     */
    private $swaps = [];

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

    /** Core policies plus those registered by addons; core values always keep their core meaning. */
    public function policies(): array {
        if ( null === $this->policies ) {
            $core           = OrderPolicy::core_policies();
            $policies       = apply_filters( 'bookster_order_policies', $core );
            $policies       = is_array( $policies ) ? $policies : [];
            $this->policies = array_merge( $policies, $core );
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
        $swap   = $this->swaps[ (int) $old->appointment_id ] ?? null;
        if ( null !== $swap && (int) $swap['booking_id'] === (int) $old->booking_id ) {
            [ $stored, $attributes ]                            = $this->with_swapped_service( $stored, $attributes, $swap );
            $this->swaps[ (int) $old->appointment_id ]['saved'] = true;
        }
        $actions = OrderWriteDiff::booking_actions( $stored, $attributes );
        if ( in_array( OrderPolicy::ACTION_ADD, $actions, true ) && OrderPolicy::SCOPE_CHILD !== $this->resolve( $order, OrderPolicy::ACTION_ADD ) ) {
            $actions = OrderWriteDiff::booking_actions( $stored, $attributes, false );
        }
        foreach ( $actions as $action ) {
            $this->assert_child( $order, $action, $old->booking_id, $old->appointment_id );
        }
        $payment_status = OrderWriteDiff::repriced_payment_status( $old->to_array(), $attributes );
        if ( null !== $payment_status ) {
            $attributes['payment_status'] = $payment_status;
        }
        return $attributes;
    }

    /**
     * A swapped series date is priced by the server: its service line becomes the new service's, its
     * extras and adjustment lines stay. The stored side gets the same line, so what the write adds on
     * top is still checked as an addition.
     *
     * @param array $stored     Stored booking (to_array shape).
     * @param array $attributes Booking write payload, after strip_ignored.
     * @param array $swap       An entry of $this->swaps.
     * @return array{0: array, 1: array} The stored booking and the payload, both with the new line.
     */
    private function with_swapped_service( array $stored, array $attributes, array $swap ): array {
        $service = ServicesService::get_instance()->find_by_id( (int) $swap['service_id'] );
        $line    = BookingRequestService::get_instance()->service_line( $service, $swap['advanced_duration_id'] );
        $json    = $line->to_json() + [ 'meta' => $line->meta ];

        [ $stored['booking_details'], $stored['total_amount'] ] = OrderWriteDiff::with_service_line( $stored['booking_details'] ?? null, $stored['total_amount'] ?? 0, $json );
        $sent = $attributes['booking_details'] ?? $stored['booking_details'];
        [ $attributes['booking_details'], $attributes['total_amount'] ] = OrderWriteDiff::with_service_line( $sent, $attributes['total_amount'] ?? $stored['total_amount'], $json );
        return [ $stored, $attributes ];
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
     * Given the bookings saved with it, two edits are additions instead: a longer visit when its order's
     * bookings add extras, and a series date's service swap (see require_swaps_saved()).
     *
     * @param int        $appointment_id
     * @param array      $data
     * @param array|null $bookings_input The bookings the same request saves; null when it saves none.
     */
    public function check_appointment_update( int $appointment_id, array $data, ?array $bookings_input = null ) {
        unset( $this->swaps[ $appointment_id ] );
        if ( $this->bypass_depth > 0 ) {
            return;
        }
        $orders = $this->orders_in_appointment( $appointment_id );
        if ( empty( $orders ) ) {
            return;
        }

        $old     = AppointmentsService::get_instance()->find_by_id_with_info( $appointment_id );
        $actions = OrderWriteDiff::appointment_actions( $old->to_array(), $data );
        $kind    = in_array( OrderPolicy::ACTION_EDIT, $actions, true ) && null !== $bookings_input
            ? OrderWriteDiff::edit_kind( $old->to_array(), $data )
            : null;
        foreach ( $orders as $order ) {
            $order_actions = $actions;
            if ( null !== $kind && $this->edit_is_addition( $order, $old, $data, (array) $bookings_input, $kind ) ) {
                $order_actions = array_map( fn( $action ) => OrderPolicy::ACTION_EDIT === $action ? OrderPolicy::ACTION_ADD : $action, $actions );
            }
            foreach ( $order_actions as $action ) {
                $this->assert_child( $order, $action, null, $appointment_id );
            }
        }
    }

    /**
     * Throws when a series date's service swap was checked but its booking wasn't saved with it: the
     * date would keep the old service's price. Callers run it after saving the bookings.
     */
    public function require_swaps_saved() {
        $swaps       = $this->swaps;
        $this->swaps = [];
        foreach ( $swaps as $appointment_id => $swap ) {
            if ( ! $swap['saved'] ) {
                throw new OrderLinkedException(
                    $swap['order_id'],
                    OrderPolicy::ACTION_EDIT,
                    $this->actor,
                    OrderPolicy::SCOPE_BLOCKED,
                    [
                        'booking_id'     => $swap['booking_id'],
                        'appointment_id' => $appointment_id,
                    ]
                );
            }
        }
    }

    /**
     * Whether an order's part in an appointment edit is an addition: a longer visit whose bookings of the
     * order each add extras, or a new service on the one booking of a repeating order's date (one seat;
     * no other booking shares the appointment). A swap is noted for filter_booking_update().
     *
     * @param OrderModel       $order
     * @param AppointmentModel $old
     * @param array            $data
     * @param array            $bookings_input
     * @param string           $kind           OrderWriteDiff::edit_kind().
     */
    private function edit_is_addition( OrderModel $order, $old, array $data, array $bookings_input, string $kind ): bool {
        if ( OrderPolicy::SCOPE_CHILD !== $this->resolve( $order, OrderPolicy::ACTION_ADD ) ) {
            return false;
        }
        $inputs = [];
        foreach ( $bookings_input as $input ) {
            if ( is_array( $input ) && isset( $input['booking_id'] ) ) {
                $inputs[ (int) $input['booking_id'] ] = $input;
            }
        }
        $own = array_values( array_filter( (array) $old->bookings, fn( $booking ) => (int) $booking->order_id === (int) $order->order_id ) );
        if ( empty( $own ) ) {
            return false;
        }

        $service = ServicesService::get_instance()->find_by_id( (int) ( $data['service_id'] ?? $old->service_id ) );
        if ( ! $service ) {
            return false;
        }
        $length = OrderWriteDiff::length_minutes( $data['datetime_start'] ?? $old->datetime_start, $data['datetime_end'] ?? $old->datetime_end );

        if ( 'longer' === $kind ) {
            $growth = $length - OrderWriteDiff::length_minutes( $old->datetime_start, $old->datetime_end );
            foreach ( $own as $booking ) {
                $input = $inputs[ (int) $booking->booking_id ] ?? null;
                $added = null === $input ? [] : OrderWriteDiff::added_extras( $booking->to_array(), OrderWriteDiff::strip_ignored( $input ) );
                if ( [] === $added || $growth > $this->extras_minutes( $service, $added ) ) {
                    return false;
                }
            }
            return true;
        }

        $kinds = OrderKinds::registered();
        if ( OrderKinds::VISITS_EACH_BOOKING !== ( $kinds[ (string) $order->kind ]['visits'] ?? null )
            || 1 !== count( (array) $old->bookings ) || (int) $own[0]->seats > 1 || ! isset( $inputs[ (int) $own[0]->booking_id ] )
        ) {
            return false;
        }
        $extras  = OrderWriteDiff::strip_ignored( $inputs[ (int) $own[0]->booking_id ] )['extraBookingItems'] ?? $own[0]->to_array()['extraBookingItems'] ?? [];
        $longest = BookingRequestService::get_instance()->booking_duration( $service, $data['advanced_duration_id'] ?? null, [] )['duration']
            + $this->extras_minutes( $service, $extras );
        if ( $length > $longest ) {
            return false;
        }
        $this->swaps[ (int) $old->appointment_id ] = [
            'order_id'             => (int) $order->order_id,
            'booking_id'           => (int) $own[0]->booking_id,
            'service_id'           => (int) $data['service_id'],
            'advanced_duration_id' => $data['advanced_duration_id'] ?? null,
            'saved'                => false,
        ];
        return true;
    }

    /**
     * Minutes the given extras add to a visit of this service, as a booking request would count them.
     *
     * @param \Bookster\Models\ServiceModel $service
     * @param array|string                  $extras  extraBookingItems, or its JSON.
     */
    private function extras_minutes( $service, $extras ): int {
        $extras = is_string( $extras ) ? json_decode( $extras, true ) : $extras;
        $none   = [
            'duration'      => 0,
            'buffer_before' => 0,
            'buffer_after'  => 0,
        ];
        $input  = [ 'bookingMetaInput' => [ 'extraBookingItems' => is_array( $extras ) ? array_values( $extras ) : [] ] ];
        return (int) apply_filters( 'bookster_booking_duration', $none, $input, $service )['duration'];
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
