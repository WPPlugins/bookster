<?php
namespace Bookster\Features\Order;

/**
 * What a customer reads about the dates of an order's bookings: one date, a series, or consecutive full
 * days (a stay) — no WP calls, no DB access. Starts and ends stay in site time.
 */
class BookingDates {

    public const ONE    = 'one';
    public const SERIES = 'series';
    public const STAY   = 'stay';

    /**
     * @param string[] $starts  Site-time starts ('Y-m-d H:i:s'), in date order.
     * @param bool     $all_day Full-day bookings.
     * @return array|null kind, count, starts, first, last, all_day, count_label; null for no starts.
     */
    public static function dates_of( array $starts, bool $all_day ): ?array {
        if ( empty( $starts ) ) {
            return null;
        }
        $starts = array_values( $starts );
        $count  = count( $starts );
        $kind   = 1 === $count ? self::ONE : ( $all_day && self::is_consecutive( $starts ) ? self::STAY : self::SERIES );

        return [
            'kind'        => $kind,
            'count'       => $count,
            'starts'      => $starts,
            'first'       => $starts[0],
            'last'        => $starts[ $count - 1 ],
            'all_day'     => $all_day,
            'count_label' => self::STAY === $kind
                /* translators: %d: number of days */
                ? sprintf( _n( '%d day', '%d days', $count, 'bookster' ), $count )
                /* translators: %d: number of appointments */
                : sprintf( _n( '%d appointment', '%d appointments', $count, 'bookster' ), $count ),
        ];
    }

    private static function is_consecutive( array $starts ): bool {
        for ( $i = 1, $n = count( $starts ); $i < $n; $i++ ) {
            $previous = new \DateTimeImmutable( substr( $starts[ $i - 1 ], 0, 10 ), new \DateTimeZone( 'UTC' ) );
            $current  = new \DateTimeImmutable( substr( $starts[ $i ], 0, 10 ), new \DateTimeZone( 'UTC' ) );
            if ( '+1' !== $previous->diff( $current )->format( '%R%a' ) ) {
                return false;
            }
        }
        return true;
    }
}
