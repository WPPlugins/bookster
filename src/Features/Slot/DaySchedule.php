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

        $agent_day_off = self::normalize_holiday_option( $schedule['dayoff'][ $year_key ][ $day_key ] ?? null );
        if ( $agent_day_off !== null ) {
            return [
                'isDayOff'    => $agent_day_off['isDayOff'],
                'dayOffLabel' => $agent_day_off['name'],
                'periods'     => $agent_day_off['isDayOff'] ? [] : ( $agent_day_off['periods'] ?? [] ),
            ];
        }

        $specific_year_holiday = $schedule['holiday']['specific_year'][ $year_key ][ $day_key ] ?? null;
        $every_year_holiday    = $schedule['holiday']['every_year'][ $day_key ] ?? null;
        $site_holiday          = self::normalize_holiday_option( $specific_year_holiday ?? $every_year_holiday );
        if ( $site_holiday !== null ) {
            return [
                'isDayOff'    => $site_holiday['isDayOff'],
                'dayOffLabel' => $site_holiday['name'],
                'periods'     => $site_holiday['isDayOff'] ? [] : ( $site_holiday['periods'] ?? [] ),
            ];
        }

        if ( ! empty( $schedule['weeklyPattern'] ) ) {
            $pattern_index           = self::get_week_pattern_index(
                $date_iso,
                $schedule['weeklyPattern']['startOn'],
                count( $schedule['weeklyPattern']['patternSchedule'] )
            );
            $weekly_pattern_schedule = $schedule['weeklyPattern']['patternSchedule'][ $pattern_index ];

            return self::resolve_from_weekly( $weekly_pattern_schedule, $weekday );
        }

        return self::resolve_from_weekly( $schedule['weekly'], $weekday );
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
