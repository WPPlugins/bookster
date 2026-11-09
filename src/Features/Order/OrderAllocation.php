<?php

namespace Bookster\Features\Order;

/**
 * Order payment allocation — no WP calls, no DB access.
 * PHP mirror of packages/booking/src/order/orderAllocation.ts; the TS semantics are the reference.
 *
 * Parity fixture: packages/booking/src/order/__fixtures__/orderAllocation.cases.json.
 *
 * Amounts are integer minor units (e.g. cents) so both languages split money exactly; callers
 * convert with Decimal's integer value.
 */
class OrderAllocation {

    /**
     * Splits one payment across an order's bookings, given in booking order.
     * Fills each open booking's due amount in turn; whatever is left (overpay) goes to the first open
     * booking. Canceled and refunded bookings are skipped and keep what they already paid; when every
     * booking is skipped, the first booking takes the whole payment.
     *
     * @param array $children List of ['booking_id', 'total', 'paid', 'book_status', 'payment_status'].
     * @param int   $amount
     * @return array List of ['booking_id', 'amount', 'paid', 'payment_status'], one per booking that
     *               receives money, in input order.
     */
    public static function allocate_payment( array $children, int $amount ): array {
        if ( $amount <= 0 || empty( $children ) ) {
            return [];
        }

        $open = array_values(
            array_filter(
                $children,
                function ( $child ) {
                    return 'canceled' !== $child['book_status'] && 'refunded' !== $child['payment_status'];
                }
            )
        );

        $added     = [];
        $remaining = $amount;
        foreach ( $open as $child ) {
            $take = min( max( 0, $child['total'] - $child['paid'] ), $remaining );
            if ( $take > 0 ) {
                $added[ $child['booking_id'] ] = $take;
                $remaining                    -= $take;
            }
        }
        if ( $remaining > 0 ) {
            $first           = ( $open[0] ?? $children[0] )['booking_id'];
            $added[ $first ] = ( $added[ $first ] ?? 0 ) + $remaining;
        }

        $lines = [];
        foreach ( $children as $child ) {
            if ( ! isset( $added[ $child['booking_id'] ] ) ) {
                continue;
            }
            $add     = $added[ $child['booking_id'] ];
            $paid    = $child['paid'] + $add;
            $lines[] = [
                'booking_id'     => $child['booking_id'],
                'amount'         => $add,
                'paid'           => $paid,
                'payment_status' => $paid >= $child['total'] ? 'complete' : 'incomplete',
            ];
        }
        return $lines;
    }
}
