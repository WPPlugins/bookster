<?php
namespace Bookster\Features\Order;

/**
 * A booking's place in the order it is booked in: which one it is, of how many, in what kind of
 * order, whether the whole order is one visit, and each booking's agent. Add-ons price by it, e.g.
 * an extra charged once per visit goes on the first booking of a one-visit order only.
 */
class OrderItem {

    /**
     * @param int                                  $index      0-based, in request order.
     * @param int                                  $count      Bookings in the request.
     * @param string                               $kind       The order's kind; empty when no add-on names it.
     * @param array<string, array{visits: string}> $registered OrderKinds::registered().
     * @param int[]                                $agent_ids  Each booking's first agent, in request order.
     * @return array{index: int, count: int, kind: string, visits: string, agent_ids: int[]}
     */
    public static function context( int $index, int $count, string $kind, array $registered, array $agent_ids = [] ): array {
        return [
            'index'     => $index,
            'count'     => $count,
            'kind'      => $kind,
            'visits'    => self::visits_of( $kind, $count, $registered ),
            'agent_ids' => array_values( array_map( 'intval', $agent_ids ) ),
        ];
    }

    /**
     * A single booking is one visit; several are one visit only when their kind says so.
     *
     * @param string                               $kind
     * @param int                                  $count
     * @param array<string, array{visits: string}> $registered
     */
    public static function visits_of( string $kind, int $count, array $registered ): string {
        if ( $count < 2 ) {
            return OrderKinds::VISITS_ONE;
        }
        return OrderKinds::VISITS_ONE === ( $registered[ $kind ]['visits'] ?? null ) ? OrderKinds::VISITS_ONE : OrderKinds::VISITS_EACH_BOOKING;
    }
}
