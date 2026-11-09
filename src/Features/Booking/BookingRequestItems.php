<?php
namespace Bookster\Features\Booking;

use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Order\SeriesItems;
use Bookster\Features\Slot\StaffWriteCheck;

/**
 * A booking request with `bookings[]`: one customer, one checkout, several bookings — no WP calls,
 * no DB access. Each item changes the date and agent of the shared request, and may name its own
 * service and add its own booking meta (a bundle's parts); everything else (contact, payment)
 * applies to every booking.
 *
 * @parity none — server-only request rule.
 */
class BookingRequestItems {

    /** Keys of apptInput an item may override. */
    public const ITEM_KEYS = [ 'datetime_start', 'agent_ids', 'service_id' ];

    private const SECTIONS = [ 'apptInput', 'bookingMetaInput', 'contactInput', 'transactionInput' ];

    /**
     * Separates the shared request from its items.
     *
     * @param mixed $payload Request body.
     * @return array{0: array, 1: array[]|null} The shared request, and the items `{ apptInput, bookingMetaInput? }` (null for a single booking).
     * @throws InvalidArgumentException On a body or section that is not an object, a malformed, empty or oversized list, an unknown key or a repeated start.
     */
    public static function split( $payload ): array {
        if ( ! is_array( $payload ) ) {
            throw new InvalidArgumentException( 'The booking request must be a JSON object.' );
        }
        foreach ( self::SECTIONS as $section ) {
            if ( array_key_exists( $section, $payload ) && ! is_array( $payload[ $section ] ) ) {
                throw new InvalidArgumentException( "$section must be an object." );
            }
        }
        if ( ! isset( $payload['apptInput'] ) ) {
            throw new InvalidArgumentException( 'apptInput is required.' );
        }
        $payload['bookingMetaInput'] = $payload['bookingMetaInput'] ?? [];

        if ( ! array_key_exists( 'bookings', $payload ) ) {
            return [ $payload, null ];
        }
        $items = $payload['bookings'];
        unset( $payload['bookings'] );

        if ( ! is_array( $items ) || empty( $items ) || array_values( $items ) !== $items ) {
            throw new InvalidArgumentException( 'bookings must be a non-empty list.' );
        }
        if ( count( $items ) > SeriesItems::MAX_ITEMS ) {
            throw new InvalidArgumentException( 'A series holds at most ' . SeriesItems::MAX_ITEMS . ' appointments.' );
        }

        $overrides = [];
        $starts    = [];
        foreach ( $items as $index => $item ) {
            $appt = is_array( $item ) ? ( $item['apptInput'] ?? null ) : null;
            if ( ! is_array( $appt ) || ! empty( array_diff( array_keys( $item ), [ 'apptInput', 'bookingMetaInput' ] ) ) || ! isset( $appt['datetime_start'] ) ) {
                throw new InvalidArgumentException( "bookings.$index needs apptInput.datetime_start, and may add bookingMetaInput." );
            }
            if ( array_key_exists( 'bookingMetaInput', $item ) && ( ! is_array( $item['bookingMetaInput'] ) || ( ! empty( $item['bookingMetaInput'] ) && array_values( $item['bookingMetaInput'] ) === $item['bookingMetaInput'] ) ) ) {
                throw new InvalidArgumentException( "bookings.$index.bookingMetaInput must be an object." );
            }
            $unknown = array_diff( array_keys( $appt ), self::ITEM_KEYS );
            if ( ! empty( $unknown ) ) {
                throw new InvalidArgumentException( "Invalid booking item field: bookings.$index.apptInput." . reset( $unknown ) );
            }
            StaffWriteCheck::minutes_of( $appt['datetime_start'], "bookings.$index.apptInput.datetime_start" );
            if ( in_array( $appt['datetime_start'], $starts, true ) ) {
                throw new InvalidArgumentException( "bookings.$index repeats a start: " . $appt['datetime_start'] );
            }
            if ( array_key_exists( 'agent_ids', $appt ) && ! self::is_agent_list( $appt['agent_ids'] ) ) {
                throw new InvalidArgumentException( "bookings.$index.apptInput.agent_ids must list agent ids." );
            }
            if ( array_key_exists( 'service_id', $appt ) && ( ! is_int( $appt['service_id'] ) || $appt['service_id'] <= 0 ) ) {
                throw new InvalidArgumentException( "bookings.$index.apptInput.service_id must be a service id." );
            }
            $starts[]    = $appt['datetime_start'];
            $overrides[] = array_intersect_key(
                $item,
                [
                    'apptInput'        => true,
                    'bookingMetaInput' => true,
                ]
            );
        }//end foreach

        return [ $payload, $overrides ];
    }

    /**
     * @param mixed $agent_ids
     * @return bool A non-empty list of positive ids.
     */
    private static function is_agent_list( $agent_ids ): bool {
        if ( ! is_array( $agent_ids ) || empty( $agent_ids ) || array_values( $agent_ids ) !== $agent_ids ) {
            return false;
        }
        foreach ( $agent_ids as $agent_id ) {
            if ( ! is_int( $agent_id ) || $agent_id <= 0 ) {
                return false;
            }
        }
        return true;
    }

    /**
     * One booking request per item. An item's own meta keys win over the shared ones.
     *
     * @param array        $shared    split()[0].
     * @param array[]|null $overrides split()[1].
     * @return array[]
     */
    public static function inputs( array $shared, ?array $overrides ): array {
        if ( null === $overrides ) {
            return [ $shared ];
        }
        $shared_appt = is_array( $shared['apptInput'] ?? null ) ? $shared['apptInput'] : [];
        $are_parts   = self::are_parts( $overrides );
        return array_map(
            static function ( $override ) use ( $shared, $shared_appt, $are_parts ) {
                $input              = $shared;
                $input['apptInput'] = array_merge( $shared_appt, $override['apptInput'] );
                // The shared length row belongs to the shared service. A bundle sets each part's length, so its
                // parts take none: a cheaper row would price a part below the minutes it books.
                if ( $are_parts || ( $input['apptInput']['service_id'] ?? null ) !== ( $shared_appt['service_id'] ?? null ) ) {
                    unset( $input['apptInput']['advanced_duration_id'] );
                }
                if ( isset( $override['bookingMetaInput'] ) ) {
                    $input['bookingMetaInput'] = array_merge( is_array( $shared['bookingMetaInput'] ?? null ) ? $shared['bookingMetaInput'] : [], $override['bookingMetaInput'] );
                }
                return $input;
            },
            $overrides
        );
    }

    /**
     * An item's meta after the request-level validation, which ran on the first item only: what
     * validation changed applies to every item; a key it left as prepared keeps this item's own
     * prepared value, or stays off when this item's prepare removed it (an add-on may prepare a key
     * per item, e.g. by its place in the order). The first
     * item's own keys go back to the shared values as this item prepared them, and this item's own keys win.
     *
     * @param array $validated_meta The first item's meta after `bookster_validate_booking_input`.
     * @param array $first_prepared The first item's meta before it.
     * @param array $item_prepared  This item's meta as prepared.
     * @param array $shared         split()[0].
     * @param array $first_item     split()[1][0].
     * @param array $item           split()[1][ $index ].
     * @return array
     */
    public static function validated_meta( array $validated_meta, array $first_prepared, array $item_prepared, array $shared, array $first_item, array $item ): array {
        $shared_meta = is_array( $shared['bookingMetaInput'] ?? null ) ? $shared['bookingMetaInput'] : [];
        $first_own   = is_array( $first_item['bookingMetaInput'] ?? null ) ? $first_item['bookingMetaInput'] : [];
        $own         = is_array( $item['bookingMetaInput'] ?? null ) ? $item['bookingMetaInput'] : [];

        $meta = array_diff_key( $validated_meta, $first_own );
        foreach ( $meta as $key => $value ) {
            if ( ! array_key_exists( $key, $first_prepared ) || $first_prepared[ $key ] !== $value ) {
                continue;
            }
            if ( array_key_exists( $key, $item_prepared ) ) {
                $meta[ $key ] = $item_prepared[ $key ];
            } else {
                unset( $meta[ $key ] );
            }
        }
        // The first item's own keys this item doesn't own: the shared value as this item prepared it.
        $from_shared = array_intersect_key( $item_prepared, array_intersect_key( $shared_meta, $first_own ) );
        return array_merge( $meta, $from_shared, array_intersect_key( $item_prepared, $own ) );
    }

    /**
     * Whether the items are parts: each names its own service (a series' dates never do).
     *
     * @param array[]|null $overrides split()[1].
     */
    public static function are_parts( ?array $overrides ): bool {
        foreach ( $overrides ?? [] as $item ) {
            if ( isset( $item['apptInput']['service_id'] ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Item meta keys outside this list are refused: request-level validation runs on the first
     * item only, so an item may only add keys an add-on checks per item.
     *
     * @param array[]|null $overrides split()[1].
     * @param string[]     $allowed   Keys an item's own meta may hold.
     * @throws InvalidArgumentException On any other key.
     */
    public static function require_item_meta_keys( ?array $overrides, array $allowed ): void {
        foreach ( $overrides ?? [] as $index => $item ) {
            foreach ( array_keys( $item['bookingMetaInput'] ?? [] ) as $key ) {
                if ( ! in_array( $key, $allowed, true ) ) {
                    throw new InvalidArgumentException( "Invalid booking item field: bookings.$index.bookingMetaInput.$key" );
                }
            }
        }
    }

    /**
     * Whether the request books as a guest. Strict: the permission check and every later branch must agree.
     *
     * @param mixed $payload
     */
    public static function is_guest( $payload ): bool {
        return is_array( $payload ) && is_array( $payload['contactInput'] ?? null ) && true === ( $payload['contactInput']['isGuest'] ?? null );
    }

    /**
     * Every agent the payload names, read before validation so the locks are taken first.
     *
     * @param mixed $payload
     * @return int[]
     */
    public static function agent_ids( $payload ): array {
        if ( ! is_array( $payload ) ) {
            return [];
        }
        $inputs = [ $payload['apptInput'] ?? [] ];
        foreach ( is_array( $payload['bookings'] ?? null ) ? $payload['bookings'] : [] as $item ) {
            $inputs[] = is_array( $item ) ? ( $item['apptInput'] ?? [] ) : [];
        }
        return SeriesItems::agent_ids( array_values( array_filter( $inputs, 'is_array' ) ) );
    }
}
