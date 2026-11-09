<?php

namespace Bookster\Features\Slot;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Calendar-date-only math: every input here is a plain 'YYYY-MM-DD'
 * string, never a real moment. Mirrors
 * packages/booking/src/slot/dateMath.ts — proven identical by
 * the fixtures under packages/booking/src/slot/__fixtures__.
 *
 * A calendar date's weekday, or the days between two calendar dates,
 * doesn't depend on timezone, so a fixed UTC `DateTimeZone` is used here
 * rather than `wp_timezone()` (also keeps this plain-PHPUnit-testable
 * without a WP bootstrap). Resolving a real moment ("now") into a date
 * key/abs-minute is the caller's job, using `wp_timezone()`.
 */
class DateMath {

    /**
     * 'YYYY-MM-DD' -> weekday, 0 (Sunday) - 6 (Saturday).
     *
     * @param string $date_iso Date key, 'YYYY-MM-DD'.
     */
    public static function get_weekday_of( string $date_iso ): int {
        return (int) self::to_utc_date( $date_iso )->format( 'w' );
    }

    /**
     * Whole calendar days from $from_iso to $to_iso (may be negative).
     *
     * @param string $from_iso Date key, 'YYYY-MM-DD'.
     * @param string $to_iso   Date key, 'YYYY-MM-DD'.
     */
    public static function days_between( string $from_iso, string $to_iso ): int {
        $from = self::to_utc_date( $from_iso );
        $to   = self::to_utc_date( $to_iso );
        $diff = $from->diff( $to );

        return (int) $diff->format( '%r%a' );
    }

    /**
     * Add $days (may be negative) to a 'YYYY-MM-DD' key.
     *
     * @param string $date_iso Date key, 'YYYY-MM-DD'.
     * @param int    $days     Number of days to add, may be negative.
     */
    public static function add_days_iso( string $date_iso, int $days ): string {
        return self::to_utc_date( $date_iso )->modify( "{$days} days" )->format( 'Y-m-d' );
    }

    /**
     * 'YYYY-MM-DD' -> 'YYYY' year key used by holiday/dayoff schedules.
     *
     * @param string $date_iso Date key, 'YYYY-MM-DD'.
     */
    public static function get_year_key( string $date_iso ): string {
        return substr( $date_iso, 0, 4 );
    }

    /**
     * 'YYYY-MM-DD' -> 'MM-DD' day key used by holiday/dayoff schedules.
     *
     * @param string $date_iso Date key, 'YYYY-MM-DD'.
     */
    public static function get_month_day_key( string $date_iso ): string {
        return substr( $date_iso, 5, 5 );
    }

    /**
     * Number of days in the month containing $date_iso (any day-of-month works).
     *
     * @param string $date_iso Date key, 'YYYY-MM-DD'.
     */
    public static function get_days_in_month( string $date_iso ): int {
        return (int) self::to_utc_date( $date_iso )->format( 't' );
    }

    /**
     * First day of the month containing $date_iso, as 'YYYY-MM-DD'.
     *
     * @param string $date_iso Date key, 'YYYY-MM-DD'.
     */
    public static function start_of_month_iso( string $date_iso ): string {
        return substr( $date_iso, 0, 7 ) . '-01';
    }

    /**
     * @param string $date_iso Date key, 'YYYY-MM-DD'.
     */
    private static function to_utc_date( string $date_iso ): DateTimeImmutable {
        return new DateTimeImmutable( $date_iso, new DateTimeZone( 'UTC' ) );
    }

    /**
     * Add calendar months; the day clamps to the target month's last day (Jan 31 + 1 → Feb 28),
     * unlike DateInterval, which overflows into the next month.
     *
     * @param string $date_iso Date key, 'YYYY-MM-DD'.
     * @param int    $months   Months to add, may be negative.
     */
    public static function add_months_iso( string $date_iso, int $months ): string {
        [ $year, $month, $day ] = array_map( 'intval', explode( '-', $date_iso ) );
        $index                  = $year * 12 + ( $month - 1 ) + $months;
        $target_year            = (int) floor( $index / 12 );
        $month_start            = sprintf( '%04d-%02d-01', $target_year, $index - $target_year * 12 + 1 );

        return substr( $month_start, 0, 8 ) . sprintf( '%02d', min( $day, self::get_days_in_month( $month_start ) ) );
    }
}
