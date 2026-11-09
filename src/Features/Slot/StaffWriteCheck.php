<?php
namespace Bookster\Features\Slot;

use Bookster\Features\Booking\BookingsInputMatch;
use Bookster\Features\Errors\InvalidArgumentException;

/**
 * Rules for appointment writes that skip the staff UI (the external API) — no WP calls, no DB
 * access: which times they write, and what the slot check must cover.
 *
 * @parity none — server-only write rule.
 */
class StaffWriteCheck {

    /** Booking statuses that hold the slot. */
    public const ACTIVE_STATUSES = [ 'pending', 'approved' ];

    /** Input keys that decide the stored times. */
    public const TIME_KEYS = [ 'datetime_start', 'datetime_end', 'service_id', 'advanced_duration_id', 'buffer_before', 'buffer_after' ];

    /** Stored time columns derived from the start, length and buffers. */
    public const DERIVED_KEYS = [ 'utc_datetime_start', 'abs_min_start', 'abs_min_end', 'busy_datetime_start', 'busy_datetime_end', 'busy_abs_min_start', 'busy_abs_min_end' ];

    /** Conflicts that come from other bookings; the rest come from the agent's schedule. */
    public const OCCUPANCY_CODES = [ 'agent_busy', 'agent_buffer', 'customer_busy', 'no_seats' ];

    /**
     * Start, length and buffers to write. A day service takes the whole date. Otherwise a sent
     * datetime_end gives the length, a new appointment or another service (or advanced row)
     * takes the service length, and an unchanged service keeps the stored length.
     *
     * @param array      $input  apptInput.
     * @param array|null $stored Stored datetime_start, datetime_end, buffer_before, buffer_after, service_id and
     *                           advanced_duration_id; null for a new appointment.
     * @param array      $length ServiceLength::service_length() of the service the appointment ends up with.
     * @return array{datetime_start: string, duration: int, buffer_before: int, buffer_after: int, length_changed: bool}|null
     *               Null when the input changes no time key.
     * @throws InvalidArgumentException On a missing or invalid start or end.
     */
    public static function time_plan( array $input, ?array $stored, array $length ): ?array {
        if ( null !== $stored && empty( array_intersect( array_keys( $input ), self::TIME_KEYS ) ) ) {
            return null;
        }

        $start = $input['datetime_start'] ?? $stored['datetime_start'] ?? null;
        self::minutes_of( $start, 'datetime_start' );

        $length_changed = null === $stored
            || ( isset( $input['service_id'] ) && (int) $input['service_id'] !== (int) $stored['service_id'] )
            || ( array_key_exists( 'advanced_duration_id', $input ) && (string) $input['advanced_duration_id'] !== (string) $stored['advanced_duration_id'] );

        if ( ServiceLength::UNIT_DAY === $length['unit'] ) {
            return [
                'datetime_start' => $start,
                'duration'       => PlacementCore::DAY_MINUTES,
                'buffer_before'  => 0,
                'buffer_after'   => 0,
                'length_changed' => $length_changed,
            ];
        }

        if ( isset( $input['datetime_end'] ) ) {
            $duration = self::minutes_of( $input['datetime_end'], 'datetime_end' ) - self::minutes_of( $start, 'datetime_start' );
            if ( $duration <= 0 ) {
                throw new InvalidArgumentException( 'datetime_end must be after datetime_start.' );
            }
        } elseif ( $length_changed ) {
            $duration = (int) $length['duration'];
        } else {
            $duration = self::minutes_of( $stored['datetime_end'], 'datetime_end' ) - self::minutes_of( $stored['datetime_start'], 'datetime_start' );
        }

        $buffers = [];
        foreach ( [ 'buffer_before', 'buffer_after' ] as $key ) {
            if ( isset( $input[ $key ] ) ) {
                $buffers[ $key ] = max( 0, (int) $input[ $key ] );
            } else {
                $buffers[ $key ] = (int) ( $length_changed ? $length[ $key ] : $stored[ $key ] );
            }
        }

        return [
            'datetime_start' => $start,
            'duration'       => $duration,
            'buffer_before'  => $buffers['buffer_before'],
            'buffer_after'   => $buffers['buffer_after'],
            'length_changed' => $length_changed,
        ];
    }

    /**
     * Whether a time plan moves or resizes the stored appointment.
     *
     * @param array      $plan   time_plan() result.
     * @param array|null $stored As for time_plan().
     * @return bool
     */
    public static function time_changed( array $plan, ?array $stored ): bool {
        if ( null === $stored ) {
            return true;
        }
        $stored_duration = self::minutes_of( $stored['datetime_end'], 'datetime_end' ) - self::minutes_of( $stored['datetime_start'], 'datetime_start' );
        return $plan['datetime_start'] !== $stored['datetime_start']
            || $plan['duration'] !== $stored_duration
            || $plan['buffer_before'] !== (int) $stored['buffer_before']
            || $plan['buffer_after'] !== (int) $stored['buffer_after'];
    }

    /**
     * The appointment's bookings after the write, and whether one of them newly holds the slot:
     * a new active booking, one turned active, or an active one with more seats. A booking never
     * changes customer (BookingsInputMatch::plan() rejects it).
     *
     * @param array<int, array{customer_id: int|null, book_status: string, seats: int}> $existing booking_id => booking, after deletions.
     * @param array                                                                     $plan     BookingsInputMatch::plan() result.
     * @param string                                                                    $default_status Status of a new booking that sends none.
     * @return array{bookings: array<int, array{customer_id: int|null, book_status: string, seats: int}>, newly_active: bool}
     */
    public static function resulting_bookings( array $existing, array $plan, string $default_status ): array {
        $bookings     = $existing;
        $newly_active = false;

        foreach ( $plan as $entry ) {
            $before = null === $entry['booking_id'] ? null : $bookings[ $entry['booking_id'] ];
            $after  = self::merge_booking( $before, $entry['input'], $default_status );
            if ( self::is_active( $after['book_status'] ) && (
                null === $before
                || ! self::is_active( $before['book_status'] )
                || $after['seats'] > $before['seats']
            ) ) {
                $newly_active = true;
            }

            if ( null === $entry['booking_id'] ) {
                $bookings[] = $after;
            } else {
                $bookings[ $entry['booking_id'] ] = $after;
            }
        }

        return [
            'bookings'     => $bookings,
            'newly_active' => $newly_active,
        ];
    }

    /**
     * Customers and seats of the bookings that hold the slot.
     *
     * @param array<int, array{customer_id: int|null, book_status: string, seats: int}> $bookings
     * @return array{customer_ids: int[], seats: int, count: int}
     */
    public static function active_occupancy( array $bookings ): array {
        $active = array_filter( $bookings, static fn( $b ) => self::is_active( $b['book_status'] ) );
        return [
            'customer_ids' => array_values( array_unique( array_filter( array_column( $active, 'customer_id' ) ) ) ),
            'seats'        => array_sum( array_column( $active, 'seats' ) ),
            'count'        => count( $active ),
        ];
    }

    /**
     * The engine only counts seats when joining a group; a write to one appointment checks its own capacity.
     *
     * @param int $seats
     * @param int $capacity
     * @return array|null A no_seats conflict, or null when the seats fit.
     */
    public static function seats_conflict( int $seats, int $capacity ): ?array {
        if ( $seats <= max( 1, $capacity ) ) {
            return null;
        }
        return [
            'code'  => 'no_seats',
            'layer' => 'appointment',
        ];
    }

    /**
     * @param array $conflicts
     * @return array Conflicts with other bookings only.
     */
    public static function occupancy_only( array $conflicts ): array {
        return array_values( array_filter( $conflicts, static fn( $c ) => in_array( $c['code'], self::OCCUPANCY_CODES, true ) ) );
    }

    /**
     * @param string $status
     * @return bool
     */
    public static function is_active( string $status ): bool {
        return in_array( $status, self::ACTIVE_STATUSES, true );
    }

    /**
     * @param array|null $before
     * @param array      $input
     * @param string     $default_status
     * @return array{customer_id: int|null, book_status: string, seats: int}
     */
    private static function merge_booking( ?array $before, array $input, string $default_status ): array {
        $booking = $before ?? [
            'customer_id' => null,
            'book_status' => $default_status,
            'seats'       => 1,
        ];
        if ( array_key_exists( 'customer_id', $input ) ) {
            $booking['customer_id'] = BookingsInputMatch::customer_id_of( $input['customer_id'] );
        }
        if ( isset( $input['book_status'] ) && is_string( $input['book_status'] ) ) {
            $booking['book_status'] = $input['book_status'];
        }
        if ( isset( $input['seats'] ) ) {
            $booking['seats'] = max( 1, (int) $input['seats'] );
        }
        return $booking;
    }

    /**
     * Wall-clock minutes since the epoch, so a DST switch never changes a length.
     *
     * @param mixed  $datetime 'Y-m-d H:i:s'.
     * @param string $label
     * @return int
     * @throws InvalidArgumentException On a missing or invalid value.
     */
    public static function minutes_of( $datetime, string $label ): int {
        $parsed = is_string( $datetime ) ? \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $datetime, new \DateTimeZone( 'UTC' ) ) : false;
        if ( false === $parsed || $parsed->format( 'Y-m-d H:i:s' ) !== $datetime ) {
            throw new InvalidArgumentException( $label . ' must use YYYY-MM-DD HH:MM:SS.' );
        }
        return intdiv( $parsed->getTimestamp(), 60 );
    }
}
