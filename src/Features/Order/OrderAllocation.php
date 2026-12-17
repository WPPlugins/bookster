<?php

namespace Bookster\Features\Order;

use Bookster\Features\Payment\PaymentStatusRule;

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
     * booking is skipped, the first booking takes the whole payment. A booking owes its total less what it
     * received: a refund never makes money owed.
     *
     * @param array $children List of ['booking_id', 'total', 'paid', 'book_status', 'payment_status'], and
     *                        'refunded' (0 when left out).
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
            $take = min( max( 0, $child['total'] - $child['paid'] - ( $child['refunded'] ?? 0 ) ), $remaining );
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
            $add      = $added[ $child['booking_id'] ];
            $paid     = $child['paid'] + $add;
            $refunded = $child['refunded'] ?? 0;
            $lines[]  = [
                'booking_id'     => $child['booking_id'],
                'amount'         => $add,
                'paid'           => $paid,
                'payment_status' => PaymentStatusRule::from_amounts( $paid + $refunded, $child['total'], $refunded ),
            ];
        }
        return $lines;
    }

    /**
     * Moves what one booking received over its total to the order's other bookings that still owe, in the
     * order given (date order), each up to what it owes, as a payment would be spread. What no booking
     * takes stays on the booking, for the order's refund. A booking never gives more than it holds as paid.
     *
     * @param array $children As allocate_payment(), in date order.
     * @param int   $from     booking_id of the booking that received too much.
     * @return array List of ['booking_id', 'amount', 'paid', 'payment_status'], one per booking that
     *               changes, in input order; the amounts add up to 0. Empty when nothing moves.
     */
    public static function move_excess( array $children, int $from ): array {
        $source = null;
        foreach ( $children as $child ) {
            if ( $child['booking_id'] === $from ) {
                $source = $child;
            }
        }
        if ( null === $source ) {
            return [];
        }
        $refunded  = $source['refunded'] ?? 0;
        $remaining = min( $source['paid'], max( 0, $source['paid'] + $refunded - $source['total'] ) );

        $added = [];
        foreach ( $children as $child ) {
            if ( $remaining <= 0 ) {
                break;
            }
            if ( $child['booking_id'] === $from || 'canceled' === $child['book_status'] || 'refunded' === $child['payment_status'] ) {
                continue;
            }
            $take = min( max( 0, $child['total'] - $child['paid'] - ( $child['refunded'] ?? 0 ) ), $remaining );
            if ( $take > 0 ) {
                $added[ $child['booking_id'] ] = $take;
                $remaining                    -= $take;
            }
        }
        if ( empty( $added ) ) {
            return [];
        }
        $added[ $from ] = -array_sum( $added );

        $lines = [];
        foreach ( $children as $child ) {
            if ( ! isset( $added[ $child['booking_id'] ] ) ) {
                continue;
            }
            $paid     = $child['paid'] + $added[ $child['booking_id'] ];
            $refunded = $child['refunded'] ?? 0;
            $lines[]  = [
                'booking_id'     => $child['booking_id'],
                'amount'         => $added[ $child['booking_id'] ],
                'paid'           => $paid,
                'payment_status' => PaymentStatusRule::from_amounts( $paid + $refunded, $child['total'], $refunded ),
            ];
        }
        return $lines;
    }
}
