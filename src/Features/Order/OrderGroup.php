<?php
namespace Bookster\Features\Order;

use Bookster\Features\Slot\PlacementCore;

/**
 * What a list row needs to show an order as one booking: every booking of the order in date order,
 * canceled ones too, so a stay with a canceled night still reads as a stay.
 *
 * @parity none — a response shape; the client reads it in packages/booking/src/order/orderGroup.ts.
 */
class OrderGroup {

    /**
     * @param int                $order_id
     * @param string             $kind
     * @param array[]            $children OrdersService children: booking fields + `appointment`.
     * @param int[]              $shared   Appointments that also hold bookings outside this order (a group day):
     *                                     a status change on the row must not reach them.
     * @param array<int, string> $agent_names Agent id => name, for each booking's `agent_names`.
     * @param array<int, string> $service_names Service id => name, deactivated ones too: page globals list active ones only.
     * @return array{order_id: int, kind: string, all_day: bool, bookings: array[]}
     */
    public static function of( int $order_id, string $kind, array $children, array $shared = [], array $agent_names = [], array $service_names = [] ): array {
        usort(
            $children,
            function ( $a, $b ) {
                return [ $a['appointment']['datetime_start'], (int) $a['booking_id'] ] <=> [ $b['appointment']['datetime_start'], (int) $b['booking_id'] ];
            }
        );
        $all_day = ! empty( $children );
        foreach ( $children as $child ) {
            $all_day = $all_day && PlacementCore::is_all_day( $child['appointment'] );
        }

        return [
            'order_id' => $order_id,
            'kind'     => $kind,
            'all_day'  => $all_day,
            'bookings' => array_map(
                function ( $child ) use ( $shared, $agent_names, $service_names ) {
                    $agent_ids  = $child['appointment']['agent_ids'] ?? [];
                    $service_id = (int) ( $child['appointment']['service_id'] ?? 0 );
                    return [
                        'booking_id'      => (int) $child['booking_id'],
                        'appointment_id'  => (int) $child['appointment']['appointment_id'],
                        'service_id'      => $service_id,
                        'service_name'    => $service_names[ $service_id ] ?? '',
                        'agent_ids'       => $agent_ids,
                        'agent_names'     => array_values(
                            array_filter( array_map( fn( $id ) => $agent_names[ (int) $id ] ?? null, $agent_ids ) )
                        ),
                        'datetime_start'  => $child['appointment']['datetime_start'],
                        'datetime_end'    => $child['appointment']['datetime_end'],
                        'abs_min_start'   => (int) ( $child['appointment']['abs_min_start'] ?? 0 ),
                        'abs_min_end'     => (int) ( $child['appointment']['abs_min_end'] ?? 0 ),
                        'book_status'     => $child['book_status'],
                        'payment_status'  => $child['payment_status'],
                        'total_amount'    => (string) $child['total_amount'],
                        'paid_amount'     => (string) $child['paid_amount'],
                        'refunded_amount' => (string) ( $child['refunded_amount'] ?? '0' ),
                        'shared'          => in_array( (int) $child['appointment']['appointment_id'], $shared, true ),
                    ];
                },
                $children
            ),
        ];
    }
}
