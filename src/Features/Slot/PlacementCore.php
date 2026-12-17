<?php

namespace Bookster\Features\Slot;

/**
 * Rules shared by every placement engine (slot today, day later) — no WP calls, no DB access, no clock.
 * PHP mirror of packages/booking/src/slot/placementCore.ts; shapes are documented there.
 * IDs and minutes are compared strictly: callers cast DB/REST values to int.
 *
 * Parity fixture: packages/booking/src/slot/__fixtures__/placementCore.cases.json.
 */
class PlacementCore {

    /** Minutes in a day; a midnight end is this value. */
    public const DAY_MINUTES = 1440;

    private const BUSY_STATUSES = [
        'never-busy'          => [],
        'approved'            => [ 'approved' ],
        'pending-or-approved' => [ 'approved', 'pending' ],
    ];

    /**
     * Half-open ranges [a_start, a_end) and [b_start, b_end) share at least one minute.
     *
     * @param int $a_start
     * @param int $a_end
     * @param int $b_start
     * @param int $b_end
     */
    public static function overlaps( int $a_start, int $a_end, int $b_start, int $b_end ): bool {
        return $a_start < $b_end && $b_start < $a_end;
    }

    /**
     * An unknown setting value falls back to the strictest status rule rather than blocking nothing.
     *
     * @param string $busy_condition
     * @return string[]
     */
    private static function busy_statuses( string $busy_condition ): array {
        return self::BUSY_STATUSES[ $busy_condition ] ?? self::BUSY_STATUSES['pending-or-approved'];
    }

    /**
     * @param array $occupant
     * @param int[] $moving_booking_ids
     * @return array Bookings not being moved.
     */
    private static function live_bookings( array $occupant, array $moving_booking_ids ): array {
        return array_values(
            array_filter(
                $occupant['bookings'],
                static fn( $b ) => ! in_array( $b['booking_id'], $moving_booking_ids, true )
            )
        );
    }

    /**
     * The occupant holds its time: a non-moving booking has a status the busy condition counts.
     *
     * @param array  $occupant           SlotOccupant.
     * @param string $busy_condition     'never-busy', 'approved' or 'pending-or-approved'.
     * @param int[]  $moving_booking_ids
     * @return bool
     */
    public static function occupies( array $occupant, string $busy_condition, array $moving_booking_ids ): bool {
        $statuses = self::busy_statuses( $busy_condition );
        foreach ( self::live_bookings( $occupant, $moving_booking_ids ) as $booking ) {
            if ( in_array( $booking['status'], $statuses, true ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Seats on the occupant whose bookings occupy under $busy_condition, moving bookings excluded.
     * Same rule as occupies(), so never-busy takes no seats. Staff displays pass
     * 'pending-or-approved' to show every non-canceled seat.
     *
     * @param array  $occupant
     * @param string $busy_condition
     * @param int[]  $moving_booking_ids
     * @return int
     */
    public static function seats_taken( array $occupant, string $busy_condition, array $moving_booking_ids ): int {
        $statuses = self::busy_statuses( $busy_condition );
        $taken    = 0;
        foreach ( self::live_bookings( $occupant, $moving_booking_ids ) as $booking ) {
            if ( in_array( $booking['status'], $statuses, true ) ) {
                $taken += (int) $booking['seats'];
            }
        }
        return $taken;
    }

    /**
     * @param array $occupant SlotOccupant.
     * @param array $request  JoinRequest (subset of PlacementRequest).
     * @return array{ok: bool, reason: string|null}
     */
    public static function can_join( array $occupant, array $request ): array {
        $reason = self::join_block_reason( $occupant, $request );

        return [
            'ok'     => null === $reason,
            'reason' => $reason,
        ];
    }

    /**
     * @param array $occupant
     * @param array $request
     * @return string|null Why the occupant cannot be joined, checked in a fixed order.
     */
    private static function join_block_reason( array $occupant, array $request ): ?string {
        $active = array_filter(
            self::live_bookings( $occupant, $request['moving_booking_ids'] ),
            static fn( $b ) => 'canceled' !== $b['status']
        );

        if ( empty( $active ) ) {
            return 'empty';
        }
        if ( $occupant['service_id'] !== $request['service_id'] ) {
            return 'service';
        }
        // Start only: a joiner takes the group's stored times, even if the service duration changed since.
        if ( $occupant['real_start'] !== $request['start'] ) {
            return 'time';
        }
        if ( ! in_array( $request['agent_id'], $occupant['agent_ids'], true ) ) {
            return 'agent';
        }
        if ( null !== $request['location_id'] && $occupant['location_id'] !== $request['location_id'] ) {
            return 'location';
        }
        if ( $occupant['capacity'] <= 1 ) {
            return 'capacity';
        }
        foreach ( $active as $booking ) {
            if ( null !== $booking['customer_id'] && in_array( $booking['customer_id'], $request['customer_ids'], true ) ) {
                return 'already_in';
            }
        }
        if ( self::seats_taken( $occupant, $request['busy_condition'], $request['moving_booking_ids'] ) + $request['seats'] > $occupant['capacity'] ) {
            return 'seats';
        }
        return null;
    }

    /**
     * The occupant has a canceled, non-moving booking of a requesting customer. Joining it would
     * write a second booking for that customer and appointment, which the bookings table refuses.
     *
     * @param array $occupant SlotOccupant.
     * @param array $request  ['customer_ids' => int[], 'moving_booking_ids' => int[]].
     */
    public static function holds_canceled( array $occupant, array $request ): bool {
        foreach ( self::live_bookings( $occupant, $request['moving_booking_ids'] ) as $booking ) {
            if ( 'canceled' === $booking['status'] && null !== $booking['customer_id'] && in_array( $booking['customer_id'], $request['customer_ids'], true ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * 'whole' when every non-canceled booking moves (or the bookings are linked); 'split' otherwise.
     *
     * @param array $bookings           List of ['booking_id' => int, 'status' => string].
     * @param int[] $moving_booking_ids
     * @param bool  $linked
     * @return string
     */
    public static function move_strategy( array $bookings, array $moving_booking_ids, bool $linked ): string {
        if ( $linked ) {
            return 'whole';
        }
        foreach ( $bookings as $booking ) {
            if ( 'canceled' !== $booking['status'] && ! in_array( $booking['booking_id'], $moving_booking_ids, true ) ) {
                return 'split';
            }
        }
        return 'whole';
    }

    /**
     * Whole + new re-times the appointment; canceled bookings stay on it. Otherwise only the moving
     * bookings change appointment and canceled ones stay behind (their payments stay where they were
     * recorded); the source is deleted only when no booking is left on it.
     *
     * @param array  $bookings           List of ['booking_id' => int, 'status' => string].
     * @param int[]  $moving_booking_ids
     * @param string $target             'new' or 'join'.
     * @return array{strategy: string, target: string, source: string, rehomed_booking_ids: int[]}
     */
    public static function move_outcome( array $bookings, array $moving_booking_ids, string $target ): array {
        $strategy = self::move_strategy( $bookings, $moving_booking_ids, false );
        if ( 'whole' === $strategy && 'new' === $target ) {
            return [
                'strategy'            => $strategy,
                'target'              => $target,
                'source'              => 'move',
                'rehomed_booking_ids' => [],
            ];
        }
        $left_behind = false;
        foreach ( $bookings as $booking ) {
            if ( ! in_array( $booking['booking_id'], $moving_booking_ids, true ) ) {
                $left_behind = true;
                break;
            }
        }
        return [
            'strategy'            => $strategy,
            'target'              => $target,
            'source'              => $left_behind ? 'keep' : 'delete',
            'rehomed_booking_ids' => array_values( $moving_booking_ids ),
        ];
    }

    /**
     * Audience and buffer policy only; placement_policy() adds the staff customer_busy option.
     *
     * @param array  $conflicts
     * @param string $audience      'customer' or 'staff'.
     * @param string $buffer_policy 'strict', 'customer-only' or 'display-only'.
     * @return array{status: string, enforce: bool, warnings: string[]}
     */
    public static function slot_policy( array $conflicts, string $audience, string $buffer_policy ): array {
        if ( empty( $conflicts ) ) {
            return [
                'status'   => 'available',
                'enforce'  => false,
                'warnings' => [],
            ];
        }

        foreach ( $conflicts as $conflict ) {
            if ( 'appointment' === $conflict['layer'] ) {
                return [
                    'status'   => 'busy',
                    'enforce'  => true,
                    'warnings' => [],
                ];
            }
        }

        if ( 'strict' === $buffer_policy || ( 'customer-only' === $buffer_policy && 'customer' === $audience ) ) {
            return [
                'status'   => 'busy',
                'enforce'  => true,
                'warnings' => [],
            ];
        }

        return [
            'status'   => 'tight',
            'enforce'  => false,
            'warnings' => array_column( $conflicts, 'code' ),
        ];
    }

    /**
     * $customer_busy_as_warning lets staff knowingly double-book a customer. Warnings list
     * the buffer codes in conflict order, then customer_busy.
     *
     * @param array  $conflicts
     * @param string $audience                 'customer' or 'staff'.
     * @param string $buffer_policy            'strict', 'customer-only' or 'display-only'.
     * @param bool   $customer_busy_as_warning
     * @return array{status: string, enforce: bool, warnings: string[]}
     */
    public static function placement_policy( array $conflicts, string $audience, string $buffer_policy, bool $customer_busy_as_warning ): array {
        if ( ! $customer_busy_as_warning ) {
            return self::slot_policy( $conflicts, $audience, $buffer_policy );
        }

        $others            = array_values( array_filter( $conflicts, static fn( $c ) => 'customer_busy' !== $c['code'] ) );
        $has_customer_busy = count( $others ) !== count( $conflicts );
        $policy            = self::slot_policy( $others, $audience, $buffer_policy );
        if ( ! $has_customer_busy || $policy['enforce'] ) {
            return $policy;
        }

        return [
            'status'   => 'tight',
            'enforce'  => false,
            'warnings' => array_merge( $policy['warnings'], [ 'customer_busy' ] ),
        ];
    }

    /**
     * Conflict codes not covered by $acknowledged, once each, in conflict order.
     *
     * @param array    $conflicts
     * @param string[] $acknowledged
     * @param bool     $override     Manager override: nothing is missing.
     * @return string[]
     */
    public static function acknowledgement_missing( array $conflicts, array $acknowledged, bool $override ): array {
        if ( $override ) {
            return [];
        }

        $missing = [];
        foreach ( $conflicts as $conflict ) {
            $code = $conflict['code'];
            if ( ! in_array( $code, $acknowledged, true ) && ! in_array( $code, $missing, true ) ) {
                $missing[] = $code;
            }
        }
        return $missing;
    }

    /**
     * Minute 0–1440 on $date as 'Y-m-d H:i:s'; 1440 is the next day at 00:00.
     *
     * @param string $date   'Y-m-d'.
     * @param int    $minute 0–1440.
     */
    private static function format_date_time( string $date, int $minute ): string {
        $day = self::DAY_MINUTES === $minute ? DateMath::add_days_iso( $date, 1 ) : $date;
        $m   = $minute % self::DAY_MINUTES;

        return sprintf( '%s %02d:%02d:00', $day, intdiv( $m, 60 ), $m % 60 );
    }

    /**
     * Stored time columns for a same-day placement. Minutes run 0–1440; a midnight end is 1440
     * with datetime_end on the next day at 00:00. Busy edges clamp to 0 and 1440.
     * Returns null when the appointment would cross midnight (not supported).
     *
     * @param string $date          'Y-m-d'.
     * @param int    $start         Minute of day.
     * @param int    $duration
     * @param int    $buffer_before
     * @param int    $buffer_after
     * @return array|null
     */
    public static function appt_time_fields( string $date, int $start, int $duration, int $buffer_before, int $buffer_after ): ?array {
        $end = $start + $duration;
        if ( $start < 0 || $end > self::DAY_MINUTES ) {
            return null;
        }

        $busy_start = max( 0, $start - $buffer_before );
        $busy_end   = min( self::DAY_MINUTES, $end + $buffer_after );

        return [
            'datetime_start'      => self::format_date_time( $date, $start ),
            'datetime_end'        => self::format_date_time( $date, $end ),
            'busy_datetime_start' => self::format_date_time( $date, $busy_start ),
            'busy_datetime_end'   => self::format_date_time( $date, $busy_end ),
            'abs_min_start'       => $start,
            'abs_min_end'         => $end,
            'busy_abs_min_start'  => $busy_start,
            'busy_abs_min_end'    => $busy_end,
        ];
    }

    /**
     * An all-day appointment holds its whole date: minutes 0 to 1440 (datetime_end is the next day at 00:00).
     *
     * @param array $appointment ['abs_min_start' => int, 'abs_min_end' => int].
     */
    public static function is_all_day( array $appointment ): bool {
        return 0 === (int) $appointment['abs_min_start'] && self::DAY_MINUTES === (int) $appointment['abs_min_end'];
    }
}
