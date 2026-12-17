<?php

namespace Bookster\Features\Slot;

/**
 * PHP mirror of `getDayPeriods()` in
 * packages/booking/src/slot/dayPeriods.helper.ts —
 * keep both in sync, proven identical by the fixtures under
 * packages/booking/src/slot/__fixtures__/daySchedule.cases.json.
 *
 * Schedule data here is the plain array shape decoded from the
 * AgentSchedule JSON (weekly / weeklyPattern / holiday / dayoff).
 */
class DaySchedule {

    /**
     * Same priority order as `getDayPeriods()`:
     *
     * 1. Agent's day-off entry for this exact date
     * 2. Site holiday settings for this exact date
     * 3. Weekly pattern (if enabled)
     * 4. Plain weekly schedule
     *
     * `dayOffLabel` always mirrors the JS side's label (e.g. "Working Day"
     * on an ordinary working day, not just on an actual day off).
     *
     * @param string $date_iso Date key, 'YYYY-MM-DD'.
     * @param array  $schedule AgentSchedule array: weekly / weeklyPattern / holiday / dayoff.
     * @return array{isDayOff: bool, dayOffLabel?: string, periods: array}
     */
    public static function compute( string $date_iso, array $schedule ): array {
        $weekday  = DateMath::get_weekday_of( $date_iso );
        $year_key = DateMath::get_year_key( $date_iso );
        $day_key  = DateMath::get_month_day_key( $date_iso );

        $specific_year_holiday = $schedule['holiday']['specific_year'][ $year_key ][ $day_key ] ?? null;
        $every_year_holiday    = $schedule['holiday']['every_year'][ $day_key ] ?? null;
        $entry                 = self::normalize_holiday_option( $schedule['dayoff'][ $year_key ][ $day_key ] ?? null )
            ?? self::normalize_holiday_option( $specific_year_holiday ?? $every_year_holiday );

        if ( $entry !== null && ( $entry['isDayOff'] || ! empty( $entry['periods'] ) ) ) {
            return [
                'isDayOff'    => $entry['isDayOff'],
                'dayOffLabel' => $entry['name'],
                'periods'     => $entry['isDayOff'] ? [] : $entry['periods'],
            ];
        }

        $weekly = $schedule['weekly'];
        if ( ! empty( $schedule['weeklyPattern'] ) ) {
            $pattern_index = self::get_week_pattern_index(
                $date_iso,
                $schedule['weeklyPattern']['startOn'],
                count( $schedule['weeklyPattern']['patternSchedule'] )
            );
            $weekly        = $schedule['weeklyPattern']['patternSchedule'][ $pattern_index ];
        }

        // A working-day entry with no hours of its own keeps the weekly hours, as the booking form
        // shows it. The JS side takes the weekly periods without the weekday's `working` flag;
        // mirrored for parity.
        if ( $entry !== null ) {
            return [
                'isDayOff'    => false,
                'dayOffLabel' => $entry['name'],
                'periods'     => $weekly[ $weekday ]['periods'] ?? [],
            ];
        }

        return self::resolve_from_weekly( $weekly, $weekday );
    }

    private static function resolve_from_weekly( array $weekly, int $weekday ): array {
        $weekday_schedule = $weekly[ $weekday ];
        $is_day_off       = ! $weekday_schedule['working'] || empty( $weekday_schedule['periods'] );

        return [
            'isDayOff'    => $is_day_off,
            // Untranslated fallback labels, matching the JS side's
            // `__('Day Off'|'Working Day', 'bookster')` when no translation is loaded.
            'dayOffLabel' => $is_day_off ? 'Day Off' : 'Working Day',
            'periods'     => $is_day_off ? [] : $weekday_schedule['periods'],
        ];
    }

    /**
     * Mirrors the repeating-pattern index calc, on plain ISO date keys.
     * WeeklyPattern.startOn is itself already stored as 'YYYY-MM-DD'
     * (despite what the field's TS type comment says) — no reformatting needed.
     *
     * @param string $date_iso              Date key, 'YYYY-MM-DD'.
     * @param string $pattern_start_on_iso  WeeklyPattern.startOn, 'YYYY-MM-DD'.
     * @param int    $pattern_repeat_weeks  Number of weeks in the repeating pattern.
     */
    public static function get_week_pattern_index( string $date_iso, string $pattern_start_on_iso, int $pattern_repeat_weeks ): int {
        $day_diff      = DateMath::days_between( $pattern_start_on_iso, $date_iso );
        $week_index    = (int) floor( $day_diff / 7 );
        $pattern_index = $week_index % $pattern_repeat_weeks;

        return $pattern_index < 0 ? $pattern_index + $pattern_repeat_weeks : $pattern_index;
    }

    /**
     * Older saved values may store a plain boolean instead of a full
     * HolidayOption array.
     *
     * @param array|bool|null $value
     */
    private static function normalize_holiday_option( $value ): ?array {
        if ( $value === true ) {
            return [
                'name'     => 'Holiday',
                'isDayOff' => true,
            ];
        }
        if ( $value === false ) {
            return [
                'name'     => 'Working Day',
                'isDayOff' => false,
            ];
        }

        return $value;
    }
}
