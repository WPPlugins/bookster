<?php

namespace Bookster\Features\Slot;

/**
 * Day generator on the shared placement core — no WP calls, no DB access, no clock.
 * A day booking holds its agent for the whole date (minutes 0–1440).
 * PHP mirror of packages/booking/src/slot/dayPlacement.ts; shapes are documented there.
 *
 * Parity fixture: packages/booking/src/slot/__fixtures__/dayPlacement.cases.json.
 */
class DayPlacement {

    /**
     * Conflicts and target for one date. Every conflict is reported, in order: schedule
     * (day_off when the agent does not work that date; hours don't matter), window (date-level),
     * agent occupants (anything held that date is agent_busy), customer occupants.
     * A joinable all-day occupant becomes the target (join); a full one still does, with no_seats.
     *
     * @param array $request PlacementRequest without start, duration, buffers and step.
     * @return array{conflicts: array, target: array, seats: array, past: bool}
     */
    public static function place_date( array $request ): array {
        $join          = self::find_join_target( $request );
        $join_occupant = null === $join ? null : $request['agent_occupants'][ $join['index'] ];

        if ( null !== $join_occupant ) {
            $target = [
                'kind'           => 'join',
                'appointment_id' => $join_occupant['appointment_id'],
            ];
            $seats  = [
                'taken'    => PlacementCore::seats_taken( $join_occupant, $request['busy_condition'], $request['moving_booking_ids'] ),
                'capacity' => $join_occupant['capacity'],
            ];
        } else {
            $target = [ 'kind' => 'new' ];
            $seats  = [
                'taken'    => 0,
                'capacity' => $request['new_capacity'],
            ];
        }

        $conflicts = [];

        $day_schedule = DaySchedule::compute( $request['date'], $request['schedule'] );
        if ( $day_schedule['isDayOff'] || empty( $day_schedule['periods'] ) ) {
            $conflicts[] = [
                'code'  => 'day_off',
                'layer' => 'appointment',
            ];
        }

        if ( null !== $request['window'] ) {
            $earliest = $request['window']['earliest'];
            $latest   = $request['window']['latest'];
            if ( $request['date'] < $earliest['date'] || ( null !== $latest && $request['date'] > $latest['date'] ) ) {
                $conflicts[] = [
                    'code'  => 'outside_window',
                    'layer' => 'appointment',
                ];
            }
        }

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
            if ( PlacementCore::overlaps( $occupant['busy_start'], $occupant['busy_end'], 0, PlacementCore::DAY_MINUTES ) ) {
                $conflicts[] = [
                    'code'  => 'agent_busy',
                    'layer' => 'appointment',
                    'with'  => $occupant['appointment_id'],
                ];
            }
        }//end foreach

        foreach ( $request['customer_occupants'] as $occupant ) {
            if ( self::holds_customer( $occupant, $request ) && PlacementCore::overlaps( $occupant['real_start'], $occupant['real_end'], 0, PlacementCore::DAY_MINUTES ) ) {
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
            'past'      => $request['date'] < $request['now']['date'],
        ];
    }

    /**
     * Runs place_date() for each candidate date, with its own occupants, plus the policy for the audience.
     *
     * @param array $request PlacementRequest without date and occupants.
     * @param array $days    List of ['date' => string, 'agent_occupants' => array, 'customer_occupants' => array].
     * @param array $options ['buffer_policy' => string, 'customer_busy_as_warning' => bool].
     * @return array List of ['date' => string, 'result' => array, 'policy' => array].
     */
    public static function place_dates( array $request, array $days, array $options ): array {
        $placed = [];
        foreach ( $days as $day ) {
            $result   = self::place_date( array_merge( $request, $day ) );
            $placed[] = [
                'date'   => $day['date'],
                'result' => $result,
                'policy' => PlacementCore::placement_policy(
                    $result['conflicts'],
                    $request['audience'],
                    $options['buffer_policy'],
                    $options['customer_busy_as_warning']
                ),
            ];
        }
        return $placed;
    }

    /**
     * First joinable all-day occupant without a canceled booking of the requester; failing that, the
     * first joinable one with it; failing that, the first one that matches but has no seats left.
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
            if ( 0 !== $occupant['real_start'] || PlacementCore::DAY_MINUTES !== $occupant['real_end'] ) {
                continue;
            }
            $join_request = array_merge(
                $request,
                [
                    'start'    => 0,
                    'duration' => PlacementCore::DAY_MINUTES,
                ]
            );
            $reason       = PlacementCore::can_join( $occupant, $join_request )['reason'];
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
        }//end foreach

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
                && in_array( $booking['customer_id'], $request['customer_ids'], true ) ) {
                return true;
            }
        }
        return false;
    }
}
