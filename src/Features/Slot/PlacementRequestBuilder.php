<?php

namespace Bookster\Features\Slot;

/**
 * Glue between booked-appointment rows and the placement engine: occupants, request defaults,
 * site-time "now" and the customer booking window. The server sees real customer IDs, so no
 * masking happens here. TS counterpart:
 * packages/booking/src/slot/placementRequest.ts.
 *
 * Every ID and minute is cast to int here: $wpdb returns strings and the engine compares strictly.
 *
 * @parity none — WP-dependent glue (settings, clock, filters); the row mapping is unit-tested.
 */
class PlacementRequestBuilder {

    /** Request fields addons may override per service through `bookster_placement_request`. */
    public const DEFAULTS = [
        'join'         => 'never',
        'seats'        => 1,
        'new_capacity' => 1,
        'on_grid'      => true,
    ];

    /**
     * Server-side grace for the earliest bound, so a slot shown in the form a few minutes ago
     * is still accepted when the request arrives.
     */
    public const SERVER_GRACE_MINUTES = 5;

    /**
     * Booked-appointment row → SlotOccupant. Accepts a DTO `to_array()` (`bookings`) or a raw
     * query row (`_bookings` JSON). Rows must come from a query with customer IDs
     * (AppointmentsService::query_booked_appts_with_info( $args, true )).
     *
     * @param array $row Keys: appointment_id, service_id, location_id, agent_ids, abs_min_start,
     *                   abs_min_end, busy_abs_min_start, busy_abs_min_end, capacity, bookings|_bookings.
     * @return array SlotOccupant.
     */
    public static function occupant_from_row( array $row ): array {
        $agent_ids = $row['agent_ids'] ?? [];
        if ( is_string( $agent_ids ) ) {
            $agent_ids = json_decode( $agent_ids, true ) ?? [];
        }

        $raw_bookings = $row['bookings'] ?? $row['_bookings'] ?? [];
        if ( is_string( $raw_bookings ) ) {
            $raw_bookings = json_decode( $raw_bookings, true ) ?? [];
        }

        $bookings = [];
        foreach ( $raw_bookings as $booking ) {
            $booking    = (array) $booking;
            $bookings[] = [
                'booking_id'  => (int) $booking['booking_id'],
                'customer_id' => self::to_id( $booking['customer_id'] ?? null ),
                'status'      => (string) $booking['book_status'],
                'seats'       => (int) ( $booking['seats'] ?? 1 ),
            ];
        }

        return [
            'appointment_id' => (int) $row['appointment_id'],
            'service_id'     => (int) $row['service_id'],
            'location_id'    => self::to_id( $row['location_id'] ?? null ),
            'agent_ids'      => array_map( 'intval', (array) $agent_ids ),
            'real_start'     => (int) $row['abs_min_start'],
            'real_end'       => (int) $row['abs_min_end'],
            'busy_start'     => (int) $row['busy_abs_min_start'],
            'busy_end'       => (int) $row['busy_abs_min_end'],
            'capacity'       => (int) ( $row['capacity'] ?? 1 ),
            'bookings'       => $bookings,
        ];
    }

    /**
     * @param mixed $value
     * @return int|null
     */
    private static function to_id( $value ): ?int {
        return null === $value || '' === $value ? null : (int) $value;
    }

    /**
     * Occupants for one date.
     *
     * @param array $by_agent    Rows of the agent's booked appointments.
     * @param array $by_customer Rows of the requesting customers' booked appointments.
     * @return array{agent_occupants: array, customer_occupants: array}
     */
    public static function occupants( array $by_agent, array $by_customer ): array {
        return [
            'agent_occupants'    => array_values( array_map( [ self::class, 'occupant_from_row' ], $by_agent ) ),
            'customer_occupants' => array_values( array_map( [ self::class, 'occupant_from_row' ], $by_customer ) ),
        ];
    }

    /**
     * Request defaults, then per-service overrides from addons.
     *
     * @param object $service ServiceModel.
     * @param int    $seats   Seats being placed (`bookings.seats` of the new or moving bookings).
     * @param array  $context Caller data for addons, e.g. ['booking_request_input' => array].
     * @return array{join: string, seats: int, new_capacity: int, on_grid: bool}
     */
    public static function overrides( $service, int $seats, array $context = [] ): array {
        $overrides = array_merge( self::DEFAULTS, [ 'seats' => max( 1, $seats ) ] );

        /**
         * Per-service placement overrides (join, seats, new_capacity), and `on_grid` false for a
         * start that need not sit on the time-slot grid, e.g. a bundle's later part that follows
         * the one before.
         *
         * @param array  $overrides
         * @param object $service
         * @param array  $context
         */
        $overrides = apply_filters( 'bookster_placement_request', $overrides, $service, $context );

        return [
            'join'         => 'allow' === ( $overrides['join'] ?? 'never' ) ? 'allow' : 'never',
            'seats'        => max( 1, (int) ( $overrides['seats'] ?? 1 ) ),
            'new_capacity' => max( 1, (int) ( $overrides['new_capacity'] ?? 1 ) ),
            'on_grid'      => false !== ( $overrides['on_grid'] ?? true ),
        ];
    }

    /**
     * Current site time as { date, minute }.
     *
     * @return array{date: string, minute: int}
     */
    public static function now(): array {
        return self::day_minute_of( new \DateTimeImmutable( 'now', wp_timezone() ) );
    }

    /**
     * @param \DateTimeInterface $datetime In site time.
     * @return array{date: string, minute: int}
     */
    public static function day_minute_of( \DateTimeInterface $datetime ): array {
        return [
            'date'   => $datetime->format( 'Y-m-d' ),
            'minute' => (int) $datetime->format( 'H' ) * 60 + (int) $datetime->format( 'i' ),
        ];
    }

    /**
     * Customer booking window from the general settings, with the server grace.
     *
     * @param array $now         { date, minute }.
     * @param array $public_data SettingsService::get_public_data().
     * @return array{earliest: array, latest: array|null}
     */
    public static function customer_window( array $now, array $public_data ): array {
        $general = $public_data['generalSettings'] ?? [];

        return BookingWindow::booking_window(
            $now,
            [
                'earliest' => $general['book_restriction_earliest'] ?? [ 'no_restriction', null ],
                'latest'   => $general['book_restriction_latest'] ?? [ 'no_restriction', null ],
            ],
            self::SERVER_GRACE_MINUTES
        );
    }
}
