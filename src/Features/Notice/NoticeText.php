<?php
namespace Bookster\Features\Notice;

use Bookster\Features\Order\BookingDates;

/**
 * Date text for a notice about one or several bookings — no WP calls, no DB access. One booking keeps
 * the text it has today, so saved templates render byte-identical.
 *
 * @parity none — server-only text.
 */
class NoticeText {

    /**
     * {appt_datetime}: the first booking's date and time; "Nov 2 – Nov 6 · 5 days" for a stay;
     * "<first> (+4 more)" for a series.
     *
     * @param array|null $dates       BookingDates::dates_of().
     * @param string     $first_text  The earliest booking's date and time, as a single-booking notice shows it.
     * @param callable   $format_date fn( string $site_time ): string — a date in the site date format.
     */
    public static function appt_datetime( ?array $dates, string $first_text, callable $format_date ): string {
        if ( null === $dates || BookingDates::ONE === $dates['kind'] ) {
            return $first_text;
        }
        if ( BookingDates::STAY === $dates['kind'] ) {
            return self::stay_text( $dates, $format_date );
        }
        /* translators: 1: first appointment date and time, 2: number of other appointments */
        return sprintf( __( '%1$s (+%2$d more)', 'bookster' ), $first_text, $dates['count'] - 1 );
    }

    /**
     * {booking_list} in an SMS: "3 bookings, first <first>"; a stay reads as its date range.
     *
     * @param array|null $dates       BookingDates::dates_of().
     * @param string     $first_text  The first booking's date and time.
     * @param callable   $format_date fn( string $site_time ): string.
     */
    public static function short_list( ?array $dates, string $first_text, callable $format_date ): string {
        if ( null === $dates || BookingDates::ONE === $dates['kind'] ) {
            return $first_text;
        }
        if ( BookingDates::STAY === $dates['kind'] ) {
            return self::stay_text( $dates, $format_date );
        }
        /* translators: 1: number of bookings, 2: first booking date and time */
        return sprintf( _n( '%1$d booking, first %2$s', '%1$d bookings, first %2$s', $dates['count'], 'bookster' ), $dates['count'], $first_text );
    }

    private static function stay_text( array $dates, callable $format_date ): string {
        /* translators: 1: first day, 2: last day, 3: number of days, e.g. "5 days" */
        return sprintf( __( '%1$s – %2$s · %3$s', 'bookster' ), $format_date( $dates['first'] ), $format_date( $dates['last'] ), $dates['count_label'] );
    }
}
