<?php
namespace Bookster\Features\Notice;

/**
 * The root triggers of one user action, from the booking events it fired — no WP calls, no DB access.
 * Inside an order action its bookings make one order trigger; every other booking event is its own
 * booking trigger, so a single edit on an order booking stays a booking notice.
 *
 * @parity none — server-only rule.
 */
class ActionTriggers {

    /**
     * @param array[]    $events booking_id, order_id (or null), trigger (TriggerCatalog booking trigger or null).
     * @param array|null $scope  order_id, trigger (TriggerCatalog order trigger); null outside an order action.
     * @return array[] trigger, order_id (or null), booking_ids — in first-event order.
     */
    public static function roots_of( array $events, ?array $scope ): array {
        $roots      = [];
        $order_root = null;
        $seen       = [];

        foreach ( $events as $event ) {
            if ( empty( $event['trigger'] ) ) {
                continue;
            }
            $booking_id = (int) $event['booking_id'];
            $order_id   = isset( $event['order_id'] ) ? (int) $event['order_id'] : null;

            if ( self::is_scope_event( $event['trigger'], $order_id, $scope ) ) {
                if ( null === $order_root ) {
                    $order_root = count( $roots );
                    $roots[]    = [
                        'trigger'     => $scope['trigger'],
                        'order_id'    => $order_id,
                        'booking_ids' => [],
                    ];
                }
                if ( ! in_array( $booking_id, $roots[ $order_root ]['booking_ids'], true ) ) {
                    $roots[ $order_root ]['booking_ids'][] = $booking_id;
                }
                continue;
            }

            $key = $event['trigger'] . ':' . $booking_id;
            if ( isset( $seen[ $key ] ) ) {
                continue;
            }
            $seen[ $key ] = true;
            $roots[]      = [
                'trigger'     => $event['trigger'],
                'order_id'    => $order_id,
                'booking_ids' => [ $booking_id ],
            ];
        }//end foreach

        return $roots;
    }

    /**
     * A booking event of the scope's order doing the scope's action, e.g. booking.canceled in order.canceled.
     *
     * @param string     $trigger  Booking trigger of the event.
     * @param int|null   $order_id Order of the event's booking.
     * @param array|null $scope    See roots_of().
     */
    private static function is_scope_event( string $trigger, ?int $order_id, ?array $scope ): bool {
        return null !== $scope
            && null !== $order_id
            && (int) $scope['order_id'] === $order_id
            && TriggerCatalog::action_of( $trigger ) === TriggerCatalog::action_of( $scope['trigger'] );
    }
}
