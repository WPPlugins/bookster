<?php

namespace Bookster\Features\Slot;

/**
 * Availability calendar cells (Pro booking calendar block) on the placement engine. The block
 * has no service, so each cell is one step long with no buffers, placed as a customer.
 *
 * Parity fixture: packages/booking/src/slot/__fixtures__/calendarPlacement.cases.json
 * (TS: packages/booking/src/slot/calendarPlacement.ts).
 */
class CalendarPlacement {

    /**
     * Every step-long cell in working hours of one date, with its status.
     *
     * @param array $input Keys: date, schedule, step, window, now, agent_id (0 = site schedule),
     *                     customer_ids, agent_occupants, customer_occupants, busy_condition, buffer_policy.
     * @return array{date: string, isDayOff: bool, slots: array}
     */
    public static function calendar_day( array $input ): array {
        $step   = (int) $input['step'];
        $placed = SlotPlacement::place_day(
            array_merge(
                self::customer_request( $input ),
                [
                    'date'               => $input['date'],
                    'duration'           => $step,
                    'buffer_before'      => 0,
                    'buffer_after'       => 0,
                    'step'               => $step,
                    'agent_occupants'    => $input['agent_occupants'],
                    'customer_occupants' => $input['customer_occupants'],
                ]
            ),
            [
                'buffer_policy'            => $input['buffer_policy'],
                'customer_busy_as_warning' => false,
            ]
        );

        $slots = array_map(
            static fn( array $p ) => [
                'startAbsMinute' => $p['start'],
                'endAbsMinute'   => $p['start'] + $step,
                'status'         => self::cell_status( $p['result'], $p['policy'] ),
            ],
            $placed
        );

        return [
            'date'     => $input['date'],
            'isDayOff' => DaySchedule::compute( $input['date'], $input['schedule'] )['isDayOff'],
            'slots'    => array_values( $slots ),
        ];
    }

    /**
     * Full-day mode: one cell per date from the day engine. 'off' when the agent does not work
     * that date, 'unavailable' outside the window, 'busy' when anything is held that date.
     *
     * @param array $input calendar_day() input; step is ignored.
     * @return array{date: string, status: string}
     */
    public static function calendar_date( array $input ): array {
        $placed = DayPlacement::place_dates(
            self::customer_request( $input ),
            [
                [
                    'date'               => $input['date'],
                    'agent_occupants'    => $input['agent_occupants'],
                    'customer_occupants' => $input['customer_occupants'],
                ],
            ],
            [
                'buffer_policy'            => $input['buffer_policy'],
                'customer_busy_as_warning' => false,
            ]
        )[0];

        $is_day_off = in_array( 'day_off', array_column( $placed['result']['conflicts'], 'code' ), true );
        $status     = $is_day_off ? 'off' : self::cell_status( $placed['result'], $placed['policy'] );

        return [
            'date'   => $input['date'],
            'status' => $status,
        ];
    }

    /**
     * Earliest start and latest end across working days; null when no day has a cell.
     *
     * @param array $days calendar_day() results.
     * @return array{startAbsMinute: int, endAbsMinute: int}|null
     */
    public static function business_hours( array $days ): ?array {
        $start = null;
        $end   = null;

        foreach ( $days as $day ) {
            if ( $day['isDayOff'] || empty( $day['slots'] ) ) {
                continue;
            }
            $day_start = $day['slots'][0]['startAbsMinute'];
            $day_end   = $day['slots'][ count( $day['slots'] ) - 1 ]['endAbsMinute'];
            if ( null === $start || $day_start < $start ) {
                $start = $day_start;
            }
            if ( null === $end || $day_end > $end ) {
                $end = $day_end;
            }
        }

        return null === $start || null === $end ? null : [
            'startAbsMinute' => $start,
            'endAbsMinute'   => $end,
        ];
    }

    /**
     * Week row starts: every cell start inside $hours, so split periods and days starting at
     * different times each get their own row. With no cell inside (e.g. an editor override over
     * closed hours), rows step through $hours from its start.
     *
     * @param array      $days  calendar_day() results.
     * @param array|null $hours { startAbsMinute, endAbsMinute }.
     * @param int        $step
     * @return int[]
     */
    public static function week_row_starts( array $days, ?array $hours, int $step ): array {
        if ( null === $hours || $step < 1 ) {
            return [];
        }

        $starts = [];
        foreach ( $days as $day ) {
            foreach ( $day['slots'] as $slot ) {
                if ( $slot['startAbsMinute'] >= $hours['startAbsMinute'] && $slot['startAbsMinute'] < $hours['endAbsMinute'] ) {
                    $starts[ $slot['startAbsMinute'] ] = true;
                }
            }
        }
        if ( ! empty( $starts ) ) {
            $starts = array_keys( $starts );
            sort( $starts );
            return $starts;
        }

        $grid = [];
        for ( $start = $hours['startAbsMinute']; $start < $hours['endAbsMinute']; $start += $step ) {
            $grid[] = $start;
        }
        return $grid;
    }

    /**
     * Month cell: off (no cells), available (any open cell), busy (any booked cell), else unavailable.
     *
     * @param array $day calendar_day() result.
     * @return array{status: string, countTotal: int, countAvailable: int}
     */
    public static function day_summary( array $day ): array {
        $count_total     = count( $day['slots'] );
        $count_available = count( array_filter( $day['slots'], static fn( $s ) => 'available' === $s['status'] ) );
        $has_busy        = ! empty( array_filter( $day['slots'], static fn( $s ) => 'busy' === $s['status'] ) );

        if ( $day['isDayOff'] || 0 === $count_total ) {
            $status = 'off';
        } elseif ( $count_available > 0 ) {
            $status = 'available';
        } elseif ( $has_busy ) {
            $status = 'busy';
        } else {
            $status = 'unavailable';
        }

        return [
            'status'         => $status,
            'countTotal'     => $count_total,
            'countAvailable' => $count_available,
        ];
    }

    /**
     * One customer placement with no service: the block only asks whether the time is free.
     *
     * @param array $input calendar_day() / calendar_date() input.
     */
    private static function customer_request( array $input ): array {
        return [
            'audience'           => 'customer',
            'schedule'           => $input['schedule'],
            'window'             => $input['window'],
            'now'                => $input['now'],
            'service_id'         => 0,
            'location_id'        => null,
            'agent_id'           => (int) $input['agent_id'],
            'seats'              => 1,
            'customer_ids'       => $input['customer_ids'],
            'moving_booking_ids' => [],
            'join'               => 'never',
            'new_capacity'       => 1,
            'busy_condition'     => $input['busy_condition'],
        ];
    }

    private static function cell_status( array $result, array $policy ): string {
        if ( 'busy' !== $policy['status'] ) {
            return 'available';
        }
        return in_array( 'outside_window', array_column( $result['conflicts'], 'code' ), true ) ? 'unavailable' : 'busy';
    }
}
