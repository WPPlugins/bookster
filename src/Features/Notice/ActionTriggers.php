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
        $roots       = [];
        $order_roots = [];
        $seen        = [];

        // An edit that moves a booking and changes its status is one action: the status trigger says it,
        // as booking_trigger_of() lets a status change win over the time. A booking made or deleted in
        // this action has no `updated` beside it.
        $status_changed = [];
        $made_or_gone   = [];
        foreach ( $events as $event ) {
            $trigger = $event['trigger'] ?? null;
            if ( ! empty( $trigger ) && ! in_array( $trigger, [ TriggerCatalog::BOOKING_MOVED, TriggerCatalog::BOOKING_UPDATED ], true ) ) {
                $status_changed[ (int) $event['booking_id'] ] = true;
            }
            if ( in_array( $trigger, [ TriggerCatalog::BOOKING_CREATED, TriggerCatalog::BOOKING_DELETED ], true ) ) {
                $made_or_gone[ (int) $event['booking_id'] ] = true;
            }
        }

        foreach ( $events as $event ) {
            if ( empty( $event['trigger'] ) ) {
                continue;
            }
            if ( TriggerCatalog::BOOKING_MOVED === $event['trigger'] && isset( $status_changed[ (int) $event['booking_id'] ] ) ) {
                continue;
            }
            if ( TriggerCatalog::BOOKING_UPDATED === $event['trigger'] && isset( $made_or_gone[ (int) $event['booking_id'] ] ) ) {
                continue;
            }
            $booking_id = (int) $event['booking_id'];
            $order_id   = isset( $event['order_id'] ) ? (int) $event['order_id'] : null;

            $order_trigger = self::order_trigger_of( $event['trigger'], $order_id, $scope );
            if ( null !== $order_trigger ) {
                if ( ! isset( $order_roots[ $order_trigger ] ) ) {
                    $order_roots[ $order_trigger ] = count( $roots );
                    $roots[]                       = [
                        'trigger'     => $order_trigger,
                        'order_id'    => $order_id,
                        'booking_ids' => [],
                    ];
                }
                $index = $order_roots[ $order_trigger ];
                if ( ! in_array( $booking_id, $roots[ $index ]['booking_ids'], true ) ) {
                    $roots[ $index ]['booking_ids'][] = $booking_id;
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
     * The order trigger a booking event of the scope's order joins: the scope's own for the scope's action
     * (booking.canceled in order.canceled), order.updated for its catch-all; null for any other event.
     *
     * @param string     $trigger  Booking trigger of the event.
     * @param int|null   $order_id Order of the event's booking.
     * @param array|null $scope    See roots_of().
     */
    private static function order_trigger_of( string $trigger, ?int $order_id, ?array $scope ): ?string {
        if ( null === $scope || null === $order_id || (int) $scope['order_id'] !== $order_id ) {
            return null;
        }
        if ( TriggerCatalog::BOOKING_UPDATED === $trigger ) {
            return TriggerCatalog::ORDER_UPDATED;
        }
        return TriggerCatalog::action_of( $trigger ) === TriggerCatalog::action_of( $scope['trigger'] ) ? $scope['trigger'] : null;
    }
}
