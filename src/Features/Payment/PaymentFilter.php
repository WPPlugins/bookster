<?php
namespace Bookster\Features\Payment;

use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Enums\PaymentStatusEnum;

/**
 * A list's payment criterion on bookings. "Not fully paid" (`incomplete`) also takes the old name `unpaid`,
 * and leaves canceled bookings out: nothing is owed on them. The Filter menu and the quick filter send the
 * same criterion, so they count alike.
 *
 * @parity none
 */
class PaymentFilter {

    private const STATUSES = [ PaymentStatusEnum::INCOMPLETE, PaymentStatusEnum::COMPLETE, PaymentStatusEnum::REFUNDED ];

    /**
     * Takes `in_args.payment_status` on the `booking` alias out of the args, as a where clause.
     *
     * @param array $args List query args, already cleaned (no `raw`).
     * @return array{0: array, 1: string|null} The args without it, and the clause; null when there is none.
     */
    public static function split( array $args ): array {
        $criterion = $args['in_args']['payment_status'] ?? null;
        if ( ! is_array( $criterion ) || 'booking' !== ( $criterion['alias'] ?? null ) ) {
            return [ $args, null ];
        }
        unset( $args['in_args']['payment_status'] );

        $values = array_map(
            fn( $value ) => PaymentStatusEnum::UNPAID === $value ? PaymentStatusEnum::INCOMPLETE : $value,
            (array) ( $criterion['values'] ?? [] )
        );
        $values = array_values( array_intersect( self::STATUSES, $values ) );
        if ( empty( $values ) ) {
            return [ $args, '1 = 0' ];
        }

        // Only enum constants reach the SQL.
        $parts  = [];
        $others = array_diff( $values, [ PaymentStatusEnum::INCOMPLETE ] );
        if ( $others ) {
            $parts[] = "booking.payment_status IN ( '" . implode( "', '", $others ) . "' )";
        }
        if ( in_array( PaymentStatusEnum::INCOMPLETE, $values, true ) ) {
            $parts[] = "( booking.payment_status IN ( '" . PaymentStatusEnum::INCOMPLETE . "', '" . PaymentStatusEnum::UNPAID . "' )"
                . " AND COALESCE( booking.book_status, '' ) <> '" . BookStatusEnum::CANCELED . "' )";
        }
        return [ $args, '( ' . implode( ' OR ', $parts ) . ' )' ];
    }
}
