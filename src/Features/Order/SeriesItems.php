<?php
namespace Bookster\Features\Order;

use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Enums\PaymentStatusEnum;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Slot\StaffWriteCheck;

/**
 * A staff series: one appointment form repeated at several starts, created as one order — no WP
 * calls, no DB access.
 *
 * @parity none — server-only write rule.
 */
class SeriesItems {

    /** Most appointments one order may hold; also bounds how long the agent locks are held. */
    public const MAX_ITEMS = 52;

    /** Keys an item may override on the shared apptInput, and `booking` for its own booking. */
    public const ITEM_KEYS = [ 'datetime_start', 'datetime_end', 'agent_ids', 'service_id', 'booking' ];

    /** Price keys an item's `booking` may set, beside the booking meta keys add-ons allow. */
    public const PRICE_KEYS = [ 'booking_details', 'total_amount' ];

    /** Keys of an existing row that a new appointment never copies (e.g. "Repeat…" on an appointment). */
    public const ROW_KEYS = [ 'appointment_id', 'created_at', 'updated_at' ];

    /** Statuses a series booking may start with; both hold the slot. */
    public const BOOK_STATUSES = [ BookStatusEnum::PENDING, BookStatusEnum::APPROVED ];

    /**
     * One apptInput per item. An item without datetime_end keeps the shared length. One that
     * names its service takes that service's length, buffers and price, so it sends no end and
     * drops the shared advanced duration and buffers.
     *
     * @param array $appt_input Shared apptInput.
     * @param mixed $items      List of item overrides.
     * @return array[] apptInput per item, in item order.
     * @throws InvalidArgumentException On an empty, oversized or malformed list, a repeated start, no agent, or an end on an item with its own service.
     */
    public static function expand( array $appt_input, $items ): array {
        if ( ! is_array( $items ) || empty( $items ) || array_values( $items ) !== $items ) {
            throw new InvalidArgumentException( 'items must be a non-empty list.' );
        }
        if ( count( $items ) > self::MAX_ITEMS ) {
            throw new InvalidArgumentException( 'A series holds at most ' . self::MAX_ITEMS . ' appointments.' );
        }

        $shared = array_diff_key( $appt_input, array_flip( array_merge( StaffWriteCheck::DERIVED_KEYS, self::ROW_KEYS ) ) );
        $length = isset( $shared['datetime_start'], $shared['datetime_end'] )
            ? StaffWriteCheck::minutes_of( $shared['datetime_end'], 'datetime_end' ) - StaffWriteCheck::minutes_of( $shared['datetime_start'], 'datetime_start' )
            : null;

        $expanded = [];
        $starts   = [];
        foreach ( $items as $index => $item ) {
            if ( ! is_array( $item ) || ! isset( $item['datetime_start'] ) ) {
                throw new InvalidArgumentException( "items.$index.datetime_start is required." );
            }
            $unknown = array_diff( array_keys( $item ), self::ITEM_KEYS );
            if ( ! empty( $unknown ) ) {
                throw new InvalidArgumentException( "Invalid series item field: items.$index." . reset( $unknown ) );
            }

            $start = StaffWriteCheck::minutes_of( $item['datetime_start'], "items.$index.datetime_start" );
            if ( in_array( $item['datetime_start'], $starts, true ) ) {
                throw new InvalidArgumentException( "items.$index repeats a start: " . $item['datetime_start'] );
            }
            $starts[] = $item['datetime_start'];

            if ( array_key_exists( 'service_id', $item ) && ( ! is_numeric( $item['service_id'] ) || (int) $item['service_id'] <= 0 ) ) {
                throw new InvalidArgumentException( "items.$index.service_id must be a service id." );
            }
            $own = self::has_own_service( $item );
            if ( $own && isset( $item['datetime_end'] ) ) {
                throw new InvalidArgumentException( "items.$index has its own service, which sets its end." );
            }
            $input = array_merge( $shared, array_diff_key( $item, [ 'booking' => true ] ) );
            if ( $own ) {
                unset( $input['advanced_duration_id'], $input['buffer_before'], $input['buffer_after'] );
            }
            if ( ! isset( $item['datetime_end'] ) ) {
                if ( null === $length || $own ) {
                    unset( $input['datetime_end'] );
                } else {
                    $input['datetime_end'] = gmdate( 'Y-m-d H:i:s', ( $start + $length ) * 60 );
                }
            }
            if ( empty( self::agent_ids( [ $input ] ) ) ) {
                throw new InvalidArgumentException( "items.$index needs an agent." );
            }
            $expanded[] = $input;
        }//end foreach

        return $expanded;
    }

    /**
     * Whether an item names its service. It then books that service at its own length and price,
     * even when the shared apptInput names the same one (e.g. a bundle's first part).
     *
     * @param mixed $item
     */
    public static function has_own_service( $item ): bool {
        return is_array( $item ) && isset( $item['service_id'] );
    }

    /**
     * Each item's own booking fields. An item with its own service may set the booking meta keys
     * add-ons allow and is priced on the server; another item may set only a price (staff price
     * a series' dates themselves), as a customer series shares the request's meta.
     *
     * @param array    $items     expand() already accepted them.
     * @param string[] $meta_keys `bookster_booking_item_meta_keys`.
     * @return array[] Per item, in item order; empty when the item sets none.
     * @throws InvalidArgumentException On a key the item may not set, or an invalid price.
     */
    public static function item_bookings( array $items, array $meta_keys ): array {
        $bookings = [];
        foreach ( $items as $index => $item ) {
            $booking = $item['booking'] ?? [];
            if ( ! is_array( $booking ) || ( ! empty( $booking ) && array_values( $booking ) === $booking ) ) {
                throw new InvalidArgumentException( "items.$index.booking must be an object." );
            }
            $allowed = self::has_own_service( $item ) ? $meta_keys : self::PRICE_KEYS;
            $unknown = array_diff( array_keys( $booking ), $allowed );
            if ( ! empty( $unknown ) ) {
                throw new InvalidArgumentException( "Invalid series item field: items.$index.booking." . reset( $unknown ) );
            }
            if ( ! empty( array_intersect( self::PRICE_KEYS, array_keys( $booking ) ) ) && ! self::is_price( $booking ) ) {
                throw new InvalidArgumentException( "items.$index.booking needs booking_details and a total_amount of 0 or more." );
            }
            $bookings[] = $booking;
        }
        return $bookings;
    }

    /**
     * @param array $booking
     */
    private static function is_price( array $booking ): bool {
        return is_array( $booking['booking_details'] ?? null )
            && is_numeric( $booking['total_amount'] ?? null )
            && (float) $booking['total_amount'] >= 0;
    }

    /**
     * An item's booking row: the shared one with the item's own price, and the payment status of
     * its own total. Its meta is written separately (item_metas()), as the row has no such columns.
     *
     * @param array $booking booking() result.
     * @param array $own     item_bookings() entry, priced.
     * @return array
     */
    public static function item_booking( array $booking, array $own ): array {
        $booking                   = array_merge( $booking, array_intersect_key( $own, array_flip( self::PRICE_KEYS ) ) );
        $booking['payment_status'] = (float) ( $booking['total_amount'] ?? 0 ) > 0 ? PaymentStatusEnum::INCOMPLETE : PaymentStatusEnum::COMPLETE;
        return $booking;
    }

    /**
     * The booking meta an item's own fields write.
     *
     * @param array $own item_bookings() entry.
     * @return array
     */
    public static function item_metas( array $own ): array {
        return array_diff_key( $own, array_flip( self::PRICE_KEYS ) );
    }

    /**
     * Every agent the series touches, for AgentLock.
     *
     * @param array[] $appt_inputs expand() result.
     * @return int[]
     */
    public static function agent_ids( array $appt_inputs ): array {
        $ids = [];
        foreach ( $appt_inputs as $input ) {
            foreach ( (array) ( $input['agent_ids'] ?? [] ) as $agent_id ) {
                $ids[] = (int) $agent_id;
            }
        }
        $ids = array_values( array_unique( array_filter( $ids, static fn( $id ) => $id > 0 ) ) );
        sort( $ids );
        return $ids;
    }

    /**
     * The items share one customer, so two whose times overlap double-book them; two with the same
     * agent may not overlap with their buffers either. The engine can't see it, because no item is
     * written when the others are checked. Buffers of different agents may overlap: they hold
     * only that agent's time, e.g. two staff taking a bundle's parts back to back.
     *
     * @param array[] $appt_inputs Items with stored times (datetime_*, busy_datetime_*) and agent_ids.
     * @throws InvalidArgumentException When two items overlap.
     */
    public static function reject_overlaps( array $appt_inputs ): void {
        $spans = [];
        foreach ( array_values( $appt_inputs ) as $index => $input ) {
            $spans[] = [
                'index'      => $index,
                'agent'      => (int) ( $input['agent_ids'][0] ?? 0 ),
                'start'      => $input['datetime_start'] ?? $input['busy_datetime_start'],
                'end'        => $input['datetime_end'] ?? $input['busy_datetime_end'],
                'busy_start' => $input['busy_datetime_start'],
                'busy_end'   => $input['busy_datetime_end'],
            ];
        }
        // Same-format datetimes compare as strings. Sorted by busy start, each span is checked
        // against the latest end seen so far: overall for the customer, per agent with buffers.
        usort( $spans, static fn( $a, $b ) => strcmp( $a['busy_start'], $b['busy_start'] ) );
        $last     = null;
        $by_agent = [];
        foreach ( $spans as $span ) {
            $clash = null !== $last && $span['start'] < $last['end'] ? $last : null;
            $same  = $by_agent[ $span['agent'] ] ?? null;
            if ( null === $clash && null !== $same && $span['busy_start'] < $same['busy_end'] ) {
                $clash = $same;
            }
            if ( null !== $clash ) {
                throw new InvalidArgumentException( 'items.' . $clash['index'] . ' and items.' . $span['index'] . ' overlap.' );
            }
            if ( null === $last || $span['end'] > $last['end'] ) {
                $last = $span;
            }
            if ( null === $same || $span['busy_end'] > $same['busy_end'] ) {
                $by_agent[ $span['agent'] ] = $span;
            }
        }
    }

    /**
     * Every pair `reject_overlaps()` would refuse, by the same rule, for a move that has to tell a
     * new overlap from one already there.
     *
     * @param array[] $appt_inputs Keyed items with stored times and agent_ids.
     * @return array<int, array{0: int|string, 1: int|string}> Keys of the two items.
     */
    public static function overlapping_pairs( array $appt_inputs ): array {
        $pairs = [];
        $keys  = array_keys( $appt_inputs );
        foreach ( $keys as $position => $key ) {
            foreach ( array_slice( $keys, $position + 1 ) as $other_key ) {
                try {
                    self::reject_overlaps( [ $appt_inputs[ $key ], $appt_inputs[ $other_key ] ] );
                } catch ( InvalidArgumentException $ex ) {
                    $pairs[] = [ $key, $other_key ];
                }
            }
        }
        return $pairs;
    }

    /**
     * An item with its own service is priced on the server for one person: its request carries
     * no group attendees.
     *
     * @param array $booking booking() result.
     * @param mixed $items
     * @throws InvalidArgumentException When such an item would book several seats.
     */
    public static function reject_seats_for_own_services( array $booking, $items ): void {
        if ( (int) ( $booking['seats'] ?? 1 ) <= 1 || ! is_array( $items ) ) {
            return;
        }
        foreach ( $items as $item ) {
            if ( self::has_own_service( $item ) ) {
                throw new InvalidArgumentException( 'An item with its own service books one seat.' );
            }
        }
    }

    /**
     * The one booking every appointment of the series gets. An order belongs to one customer,
     * and a series is created unpaid: payment is collected from the order.
     *
     * @param mixed $bookings_input
     * @return array
     * @throws InvalidArgumentException Unless there is exactly one booking with a customer, a holding status and valid seats.
     */
    public static function booking( $bookings_input ): array {
        if ( ! is_array( $bookings_input ) || 1 !== count( $bookings_input ) ) {
            throw new InvalidArgumentException( 'A series needs exactly one booking.' );
        }
        $booking = reset( $bookings_input );
        if ( ! is_array( $booking ) || ! is_numeric( $booking['customer_id'] ?? null ) || (int) $booking['customer_id'] <= 0 ) {
            throw new InvalidArgumentException( 'A series needs a customer.' );
        }
        if ( isset( $booking['book_status'] ) && ! in_array( $booking['book_status'], self::BOOK_STATUSES, true ) ) {
            throw new InvalidArgumentException( 'A series booking must be pending or approved.' );
        }
        if ( isset( $booking['seats'] ) && ( ! is_numeric( $booking['seats'] ) || (int) $booking['seats'] < 1 ) ) {
            throw new InvalidArgumentException( 'seats must be at least 1.' );
        }
        unset( $booking['booking_id'], $booking['order_id'] );

        $total                     = (float) ( $booking['total_amount'] ?? 0 );
        $booking['paid_amount']    = '0';
        $booking['payment_status'] = $total > 0 ? PaymentStatusEnum::INCOMPLETE : PaymentStatusEnum::COMPLETE;
        return $booking;
    }
}
