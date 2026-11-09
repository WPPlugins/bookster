<?php

namespace Bookster\Features\Slot;

/**
 * Customer booking window and reschedule cutoff — no WP calls, no DB access, no clock.
 * PHP mirror of packages/booking/src/slot/bookingWindow.ts; the TS semantics are the reference.
 *
 * Parity fixture: packages/booking/src/slot/__fixtures__/bookingWindow.cases.json.
 */
class BookingWindow {

    /**
     * Earliest = now + X (start of day for day, month and year units; month ends clamp).
     * No restriction: earliest = now. $grace_minutes moves a minute, hour or unrestricted
     * earliest back so a slot shown in the browser is still accepted when the form is sent.
     * Latest is compared with the slot end; day units end at minute 1440.
     *
     * @param array $now           ['date' => 'Y-m-d', 'minute' => int] in site time.
     * @param array $settings      ['earliest' => [unit, ?int], 'latest' => [unit, ?int]].
     * @param int   $grace_minutes
     * @return array{earliest: array, latest: array|null}
     */
    public static function booking_window( array $now, array $settings, int $grace_minutes ): array {
        $point = self::restriction_point( $now, $settings['earliest'], 0 );
        $unit  = $settings['earliest'][0];
        if ( null === $point ) {
            $earliest = self::add_minutes( $now, -$grace_minutes );
        } elseif ( 'minutes' === $unit || 'hours' === $unit ) {
            $earliest = self::add_minutes( $point, -$grace_minutes );
        } else {
            $earliest = $point;
        }

        return [
            'earliest' => $earliest,
            'latest'   => self::restriction_point( $now, $settings['latest'], PlacementCore::DAY_MINUTES ),
        ];
    }

    /**
     * A booking can be rescheduled only when it starts strictly after now + min hours.
     *
     * @param array $start     ['date' => 'Y-m-d', 'minute' => int].
     * @param array $now       ['date' => 'Y-m-d', 'minute' => int].
     * @param int   $min_hours
     * @return bool
     */
    public static function reschedule_allowed( array $start, array $now, int $min_hours ): bool {
        $minutes_ahead = DateMath::days_between( $now['date'], $start['date'] ) * PlacementCore::DAY_MINUTES + $start['minute'] - $now['minute'];

        return $minutes_ahead > $min_hours * 60;
    }

    /**
     * Now + restriction; null when unrestricted. Minute and hour units are exact; day, month
     * and year units land on $day_edge_minute of the target date (0 for earliest, 1440 for latest).
     *
     * @param array $now
     * @param array $restriction     [unit, amount]; amount may be a numeric string from WP options.
     * @param int   $day_edge_minute
     * @return array|null
     */
    private static function restriction_point( array $now, array $restriction, int $day_edge_minute ): ?array {
        $unit   = $restriction[0];
        $amount = (int) (float) ( $restriction[1] ?? 0 );
        if ( 'no_restriction' === $unit || 0 === $amount ) {
            return null;
        }
        if ( 'minutes' === $unit ) {
            return self::add_minutes( $now, $amount );
        }
        if ( 'hours' === $unit ) {
            return self::add_minutes( $now, $amount * 60 );
        }

        return [
            'date'   => self::add_date_units( $now['date'], $unit, $amount ),
            'minute' => $day_edge_minute,
        ];
    }

    /**
     * Wall-clock minutes added to a { date, minute } point, rolling over days.
     *
     * @param array $point
     * @param int   $minutes May be negative.
     */
    private static function add_minutes( array $point, int $minutes ): array {
        $total = $point['minute'] + $minutes;
        $days  = (int) floor( $total / PlacementCore::DAY_MINUTES );

        return [
            'date'   => DateMath::add_days_iso( $point['date'], $days ),
            'minute' => $total - $days * PlacementCore::DAY_MINUTES,
        ];
    }

    /**
     * Month and year steps clamp to the month's last day (Jan 31 + 1 month → Feb 28).
     *
     * @param string $date_iso
     * @param string $unit     'days', 'months' or 'years'.
     * @param int    $amount
     */
    private static function add_date_units( string $date_iso, string $unit, int $amount ): string {
        if ( 'days' === $unit ) {
            return DateMath::add_days_iso( $date_iso, $amount );
        }

        return DateMath::add_months_iso( $date_iso, 'months' === $unit ? $amount : $amount * 12 );
    }
}
