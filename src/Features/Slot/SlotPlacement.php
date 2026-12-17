<?php

namespace Bookster\Features\Slot;

/**
 * Slot generator on the shared placement core — no WP calls, no DB access, no clock.
 * PHP mirror of packages/booking/src/slot/slotPlacement.ts; shapes are documented there.
 *
 * Parity fixture: packages/booking/src/slot/__fixtures__/slotPlacement.cases.json.
 */
class SlotPlacement {

    /**
     * Conflicts and target for one start. Every conflict is reported, in order: schedule
     * (day_off | outside_hours | off_grid), window, agent occupants, customer occupants.
     * The step grid starts at the containing working period. A joinable occupant becomes the
     * target (join); a full one still does, with no_seats. Joins skip the step grid.
     *
     * @param array $request PlacementRequest.
     * @return array{conflicts: array, target: array, seats: array, past: bool}
     */
    public static function place_slot( array $request ): array {
        return self::place_slot_on( $request, DaySchedule::compute( $request['date'], $request['schedule'] ) );
    }

    /**
     * Same as place_slot(), with the day schedule already computed (place_day() reuses it per start).
     *
     * @param array $request
     * @param array $day_schedule Output of DaySchedule::compute() for $request['date'].
     */
    private static function place_slot_on( array $request, array $day_schedule ): array {
        $start = $request['start'];
        $join  = self::find_join_target( $request );
        // A joiner takes the group's stored times, so every check uses them.
        $join_occupant = null === $join ? null : $request['agent_occupants'][ $join['index'] ];
        $end           = null === $join_occupant ? $start + $request['duration'] : $join_occupant['real_end'];

        if ( null !== $join ) {
            $occupant = $request['agent_occupants'][ $join['index'] ];
            $target   = [
                'kind'           => 'join',
                'appointment_id' => $occupant['appointment_id'],
            ];
            $seats    = [
                'taken'    => PlacementCore::seats_taken( $occupant, $request['busy_condition'], $request['moving_booking_ids'] ),
                'capacity' => $occupant['capacity'],
            ];
        } else {
            $target = [ 'kind' => 'new' ];
            $seats  = [
                'taken'    => 0,
                'capacity' => $request['new_capacity'],
            ];
        }

        $conflicts = [];

        if ( $day_schedule['isDayOff'] ) {
            $conflicts[] = [
                'code'  => 'day_off',
                'layer' => 'appointment',
            ];
        } else {
            $period = null;
            foreach ( $day_schedule['periods'] as $candidate ) {
                if ( $start >= $candidate['start']['absMinute'] && $end <= $candidate['end']['absMinute'] ) {
                    $period = $candidate;
                    break;
                }
            }
            if ( null === $period ) {
                $conflicts[] = [
                    'code'  => 'outside_hours',
                    'layer' => 'appointment',
                ];
            } elseif ( null === $join && ! self::on_grid( $start, $period['start']['absMinute'], $request['step'] ) ) {
                $conflicts[] = [
                    'code'  => 'off_grid',
                    'layer' => 'appointment',
                ];
            }
        }//end if

        if ( null !== $request['window'] ) {
            $earliest  = $request['window']['earliest'];
            $latest    = $request['window']['latest'];
            $too_early = self::is_before( $request['date'], $start, $earliest['date'], $earliest['minute'] );
            $too_late  = null !== $latest && self::is_before( $latest['date'], $latest['minute'], $request['date'], $end );
            if ( $too_early || $too_late ) {
                $conflicts[] = [
                    'code'  => 'outside_window',
                    'layer' => 'appointment',
                ];
            }
        }

        $busy_start = null === $join_occupant ? $start - $request['buffer_before'] : $join_occupant['busy_start'];
        $busy_end   = null === $join_occupant ? $end + $request['buffer_after'] : $join_occupant['busy_end'];
        foreach ( $request['agent_occupants'] as $index => $occupant ) {
            if ( null !== $join && $join['index'] === $index ) {
                if ( $join['full'] ) {
                    $conflicts[] = [
                        'code'  => 'no_seats',
                        'layer' => 'appointment',
                        'with'  => $occupant['appointment_id'],
                    ];
                }
                if ( PlacementCore::holds_canceled( $occupant, $request ) ) {
                    $conflicts[] = [
                        'code'  => 'customer_canceled',
                        'layer' => 'appointment',
                        'with'  => $occupant['appointment_id'],
                    ];
                }
                continue;
            }
            if ( ! PlacementCore::occupies( $occupant, $request['busy_condition'], $request['moving_booking_ids'] ) ) {
                continue;
            }

            if ( PlacementCore::overlaps( $occupant['real_start'], $occupant['real_end'], $start, $end ) ) {
                $conflicts[] = [
                    'code'  => 'agent_busy',
                    'layer' => 'appointment',
                    'with'  => $occupant['appointment_id'],
                ];
            } elseif ( PlacementCore::overlaps( $occupant['busy_start'], $occupant['busy_end'], $busy_start, $busy_end ) ) {
                $conflicts[] = [
                    'code'  => 'agent_buffer',
                    'layer' => 'buffer',
                    'with'  => $occupant['appointment_id'],
                ];
            }
        }//end foreach

        // Real times only: buffers never block the customer's own bookings.
        foreach ( $request['customer_occupants'] as $occupant ) {
            if ( self::holds_customer( $occupant, $request ) && PlacementCore::overlaps( $occupant['real_start'], $occupant['real_end'], $start, $end ) ) {
                $conflicts[] = [
                    'code'  => 'customer_busy',
                    'layer' => 'appointment',
                    'with'  => $occupant['appointment_id'],
                ];
            }
        }

        return [
            'conflicts' => $conflicts,
            'target'    => $target,
            'seats'     => $seats,
            'past'      => self::is_before( $request['date'], $start, $request['now']['date'], $request['now']['minute'] ),
        ];
    }

    /**
     * Runs place_slot() for every grid start in working hours, plus off-grid starts of joinable
     * occupants. Full off-grid groups are hidden from customers and shown to staff.
     *
     * @param array $request PlacementRequest; 'start' is ignored.
     * @param array $options ['buffer_policy' => string, 'customer_busy_as_warning' => bool].
     * @return array List of ['start' => int, 'result' => array, 'policy' => array].
     */
    public static function place_day( array $request, array $options ): array {
        $day_schedule = DaySchedule::compute( $request['date'], $request['schedule'] );
        $grid         = [];
        if ( ! $day_schedule['isDayOff'] && $request['step'] >= 1 ) {
            foreach ( $day_schedule['periods'] as $period ) {
                for ( $s = $period['start']['absMinute']; $s + $request['duration'] <= $period['end']['absMinute']; $s += $request['step'] ) {
                    $grid[ $s ] = true;
                }
            }
        }

        $starts = $grid;
        if ( 'allow' === $request['join'] ) {
            foreach ( $request['agent_occupants'] as $occupant ) {
                if ( isset( $grid[ $occupant['real_start'] ] ) ) {
                    continue;
                }
                $result = PlacementCore::can_join( $occupant, array_merge( $request, [ 'start' => $occupant['real_start'] ] ) );
                if ( null === $result['reason'] || ( 'seats' === $result['reason'] && 'staff' === $request['audience'] ) ) {
                    $starts[ $occupant['real_start'] ] = true;
                }
            }
        }
        $starts = array_keys( $starts );
        sort( $starts );

        $slots = [];
        foreach ( $starts as $start ) {
            $result  = self::place_slot_on( array_merge( $request, [ 'start' => $start ] ), $day_schedule );
            $slots[] = [
                'start'  => $start,
                'result' => $result,
                'policy' => PlacementCore::placement_policy(
                    $result['conflicts'],
                    $request['audience'],
                    $options['buffer_policy'],
                    $options['customer_busy_as_warning']
                ),
            ];
        }
        return $slots;
    }

    /**
     * First joinable occupant without a canceled booking of the requester; failing that, the first
     * joinable one with it; failing that, the first one that matches but has no seats left.
     *
     * @param array $request
     * @return array{index: int, full: bool}|null Index into $request['agent_occupants'].
     */
    private static function find_join_target( array $request ): ?array {
        if ( 'allow' !== $request['join'] ) {
            return null;
        }

        $canceled = null;
        $full     = null;
        foreach ( $request['agent_occupants'] as $index => $occupant ) {
            if ( $occupant['real_start'] !== $request['start'] ) {
                continue;
            }
            $reason = PlacementCore::can_join( $occupant, $request )['reason'];
            if ( null === $reason && ! PlacementCore::holds_canceled( $occupant, $request ) ) {
                return [
                    'index' => $index,
                    'full'  => false,
                ];
            }
            if ( null === $reason && null === $canceled ) {
                $canceled = $index;
            }
            if ( 'seats' === $reason && null === $full ) {
                $full = $index;
            }
        }

        if ( null !== $canceled ) {
            return [
                'index' => $canceled,
                'full'  => false,
            ];
        }
        return null === $full ? null : [
            'index' => $full,
            'full'  => true,
        ];
    }

    /**
     * A step below 1 is invalid: nothing is on the grid (and place_day() must not loop forever).
     *
     * @param int $start
     * @param int $period_start
     * @param int $step
     */
    private static function on_grid( int $start, int $period_start, int $step ): bool {
        return $step >= 1 && 0 === ( $start - $period_start ) % $step;
    }

    /**
     * ($date, $minute) ordering on 'Y-m-d' keys.
     *
     * @param string $date
     * @param int    $minute
     * @param string $other_date
     * @param int    $other_minute
     */
    private static function is_before( string $date, int $minute, string $other_date, int $other_minute ): bool {
        return $date < $other_date || ( $date === $other_date && $minute < $other_minute );
    }

    /**
     * The occupant has a non-canceled, non-moving booking of one of the requesting customers.
     *
     * @param array $occupant
     * @param array $request
     */
    private static function holds_customer( array $occupant, array $request ): bool {
        foreach ( $occupant['bookings'] as $booking ) {
            if ( 'canceled' !== $booking['status']
                && ! in_array( $booking['booking_id'], $request['moving_booking_ids'], true )
                && null !== $booking['customer_id']
                && in_array( $booking['customer_id'], $request['customer_ids'], true )
            ) {
                return true;
            }
        }
        return false;
    }
}
