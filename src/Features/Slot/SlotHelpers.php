<?php

namespace Bookster\Features\Slot;

/**
 * Pure slot helper utilities — no WP calls, no DB access, no clock.
 * PHP mirror of packages/booking/src/slot/slotHelpers.ts.
 *
 * Parity fixture: packages/booking/src/slot/__fixtures__/slotHelpers.cases.json.
 */
class SlotHelpers {

    /** Standard steps offered in Bookster's "Timeslot Interval" setting. */
    private const STANDARD_STEPS = [ 15, 30, 60 ];

    /**
     * Minutes wasted per step interval for a given service configuration.
     *
     * @param int $duration     Booking duration in minutes.
     * @param int $buffer_before Buffer before, minutes.
     * @param int $buffer_after  Buffer after, minutes.
     * @param int $step          Time-slot interval, minutes.
     * @return int
     */
    public static function unused_minutes( int $duration, int $buffer_before, int $buffer_after, int $step ): int {
        $total = $duration + $buffer_before + $buffer_after;
        return ( $step - ( $total % $step ) ) % $step;
    }

    /**
     * The largest standard step (15, 30, or 60) that divides the total service
     * time evenly. Falls back to the step with the fewest wasted minutes.
     *
     * @param int $duration
     * @param int $buffer_before
     * @param int $buffer_after
     * @return int
     */
    public static function suggested_step( int $duration, int $buffer_before, int $buffer_after ): int {
        $total = $duration + $buffer_before + $buffer_after;

        foreach ( array_reverse( self::STANDARD_STEPS ) as $step ) {
            if ( 0 === $total % $step ) {
                return $step;
            }
        }

        $best = self::STANDARD_STEPS[0];
        foreach ( self::STANDARD_STEPS as $step ) {
            $waste_step = ( $step - ( $total % $step ) ) % $step;
            $waste_best = ( $best - ( $total % $best ) ) % $best;
            if ( $waste_step < $waste_best ) {
                $best = $step;
            }
        }

        return $best;
    }

    /**
     * Count available slots for a given service on a given day with no existing bookings.
     *
     * @param array{date: string, schedule: array, duration: int, buffer_before: int, buffer_after: int, step: int} $query Slot query.
     * @return array{isDayOff: bool, totalSlots: int, availableSlots: int}
     */
    public static function preview_day( array $query ): array {
        $day_schedule = DaySchedule::compute( $query['date'], $query['schedule'] );

        if ( $day_schedule['isDayOff'] ) {
            return [
                'isDayOff'       => true,
                'totalSlots'     => 0,
                'availableSlots' => 0,
            ];
        }

        $total_slots = 0;
        foreach ( $day_schedule['periods'] as $period ) {
            $period_start = $period['start']['absMinute'];
            $period_end   = $period['end']['absMinute'];
            $t            = $period_start;
            while ( $t + $query['duration'] <= $period_end ) {
                ++$total_slots;
                $t += $query['step'];
            }
        }

        return [
            'isDayOff'       => false,
            'totalSlots'     => $total_slots,
            'availableSlots' => $total_slots,
        ];
    }
}
