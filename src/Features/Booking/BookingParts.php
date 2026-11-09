<?php
namespace Bookster\Features\Booking;

use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Order\SeriesItems;

/**
 * Several services booked together as one order, e.g. a bundle's parts. Core books them only when
 * an add-on accepts them.
 *
 * @parity none — WP filters only.
 */
class BookingParts {

    /**
     * @param array[] $inputs Prepared items, in request order.
     * @throws InvalidArgumentException Unless an add-on accepts them, or when two overlap.
     */
    public static function require_accepted( array $inputs ): void {
        /**
         * Whether an add-on books these services together as one order. Several services are
         * refused unless one accepts them.
         *
         * @param bool    $accepted
         * @param array[] $inputs Prepared items, in request order.
         */
        if ( true !== apply_filters( 'bookster_accept_booking_parts', false, $inputs ) ) {
            throw new InvalidArgumentException( esc_html__( 'These services cannot be booked together.', 'bookster' ) );
        }
        // One customer, so no two parts at once; an agent's buffers may not overlap their own other part.
        SeriesItems::reject_overlaps( array_column( $inputs, 'apptInput' ) );
    }
}
