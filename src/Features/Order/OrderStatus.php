<?php

namespace Bookster\Features\Order;

/**
 * Order status derived from its bookings — no WP, no DB. Nothing here is stored on the order.
 *
 * @parity none — the server sends derived values; the client does not recompute them.
 */
class OrderStatus {

    /**
     * Canceled bookings follow the rest: all canceled → canceled; any open booking pending → pending;
     * otherwise approved.
     *
     * @param string[] $book_statuses
     */
    public static function book_status( array $book_statuses ): string {
        $open = array_values(
            array_filter(
                $book_statuses,
                function ( $status ) {
                    return 'canceled' !== $status;
                }
            )
        );
        if ( empty( $open ) ) {
            return 'canceled';
        }
        return in_array( 'pending', $open, true ) ? 'pending' : 'approved';
    }

    /**
     * Refunded bookings are left out: all refunded → refunded; all complete → complete;
     * all unpaid → unpaid; otherwise incomplete.
     *
     * @param string[] $payment_statuses
     */
    public static function payment_status( array $payment_statuses ): string {
        $counted = array_values(
            array_filter(
                $payment_statuses,
                function ( $status ) {
                    return 'refunded' !== $status;
                }
            )
        );
        if ( empty( $counted ) ) {
            return 'refunded';
        }
        foreach ( [ 'complete', 'unpaid' ] as $uniform ) {
            if ( count( array_unique( $counted ) ) === 1 && $counted[0] === $uniform ) {
                return $uniform;
            }
        }
        return 'incomplete';
    }

    /**
     * A booking that can still take money: not canceled, not refunded.
     *
     * @param string $book_status
     * @param string $payment_status
     */
    public static function is_open( string $book_status, string $payment_status ): bool {
        return 'canceled' !== $book_status && 'refunded' !== $payment_status;
    }
}
