<?php

namespace Bookster\Features\Order;

use Bookster\Features\Booking\Details;
use Bookster\Features\Payment\PaymentStatusRule;
use Bookster\Features\Utils\Decimal;

/**
 * Which order-policy actions a write to an order's booking or appointment implies — no DB. Totals are
 * checked with Decimal, which reads the currency's decimals from the settings.
 * Only fields that actually change count, so a form that re-sends stored values is not rejected.
 *
 * @parity none — server guard glue; the client reads the policy, it never diffs writes. Only
 * repriced_payment_status has a client copy (`packages/booking/src/details/details.payment.ts`).
 */
class OrderWriteDiff {

    /** Never client-writable on an order's booking: dropped, not rejected. */
    const IGNORED_BOOKING_FIELDS = [ 'order_id', 'paid_amount', 'refunded_amount', 'payment_status' ];

    /** Fields that set what was booked. `extraBookingItems` exists only with the extras add-on. */
    const EDIT_BOOKING_FIELDS = [ 'seats', 'customer_id', 'extraBookingItems' ];

    const PRICE_BOOKING_FIELDS = [ 'total_amount', 'booking_details' ];

    /** Buffers count: a bundle part's inner buffers are joined, and a buffer changes what the agent is busy for. */
    const EDIT_APPOINTMENT_FIELDS = [ 'service_id', 'advanced_duration_id', 'buffer_before', 'buffer_after' ];

    const MOVE_APPOINTMENT_FIELDS = [ 'datetime_start', 'location_id' ];

    /**
     * @param array $attributes Booking write payload.
     * @return array Payload without the ignored fields.
     */
    public static function strip_ignored( array $attributes ): array {
        foreach ( self::IGNORED_BOOKING_FIELDS as $field ) {
            unset( $attributes[ $field ] );
        }
        return $attributes;
    }

    /**
     * @param array $old        Stored booking (to_array shape).
     * @param array $attributes Booking write payload, after strip_ignored.
     * @param bool  $as_add     False: an addition counts as the edit and price it is, for a policy that
     *                          doesn't let the actor add but may allow those.
     * @return string[] Subset of [status, edit, price, add].
     */
    public static function booking_actions( array $old, array $attributes, bool $as_add = true ): array {
        $actions = [];
        if ( array_key_exists( 'book_status', $attributes ) && $attributes['book_status'] !== ( $old['book_status'] ?? null ) ) {
            $actions[] = OrderPolicy::ACTION_STATUS;
        }
        $edit  = self::any_changed( $old, $attributes, self::EDIT_BOOKING_FIELDS );
        $price = self::any_changed( $old, $attributes, self::PRICE_BOOKING_FIELDS );
        if ( $as_add && ( $edit || $price ) && self::is_addition( $old, $attributes ) ) {
            $actions[] = OrderPolicy::ACTION_ADD;
            return $actions;
        }
        if ( $edit ) {
            $actions[] = OrderPolicy::ACTION_EDIT;
        }
        if ( $price ) {
            $actions[] = OrderPolicy::ACTION_PRICE;
        }
        return $actions;
    }

    /**
     * Whether a write only adds to the booking: every stored extra and price line kept as it was, with
     * only extras and adjustment lines added, none of them a discount, and a total that the new lines add
     * up to and that is not below the stored one. A rate line's
     * amount follows the new subtotal, so lines compare by what sets them, not by their amounts.
     *
     * @param array $old        Stored booking (to_array shape).
     * @param array $attributes Booking write payload, after strip_ignored.
     */
    public static function is_addition( array $old, array $attributes ): bool {
        foreach ( [ 'seats', 'customer_id' ] as $field ) {
            if ( array_key_exists( $field, $attributes ) && ! self::same( $old[ $field ] ?? null, $attributes[ $field ] ) ) {
                return false;
            }
        }
        if ( array_key_exists( 'extraBookingItems', $attributes )
            && ! self::keeps_all( self::extras_key( $old['extraBookingItems'] ?? null ), self::extras_key( $attributes['extraBookingItems'] ) ) ) {
            return false;
        }

        $old_total = $old['total_amount'] ?? 0;
        if ( ! array_key_exists( 'booking_details', $attributes ) ) {
            return ! array_key_exists( 'total_amount', $attributes ) || self::same( $old_total, $attributes['total_amount'] );
        }
        $stored = Details::normalize_json( self::decoded( $old['booking_details'] ?? null ), $old_total );
        $sent   = self::decoded( $attributes['booking_details'] );
        if ( ! is_array( $sent ) || ! array_key_exists( 'total_amount', $attributes ) ) {
            return false;
        }
        $sent = Details::normalize_json( $sent, $attributes['total_amount'] );

        $old_lines = array_map( [ self::class, 'booking_line_key' ], $stored['booking']['items'] );
        $new_lines = array_map( [ self::class, 'booking_line_key' ], $sent['booking']['items'] );
        $added     = self::added( $old_lines, $new_lines );
        if ( null === $added ) {
            return false;
        }
        foreach ( $added as $index ) {
            $item     = $sent['booking']['items'][ $index ];
            $meta     = is_array( $item['meta'] ?? null ) ? $item['meta'] : [];
            $quantity = $item['quantity'] ?? null;
            // Staff price extras in the form; any other new line would replace the creator's price.
            if ( 'extra' !== ( $meta['code'] ?? null ) || ! is_numeric( $item['unitPrice'] ?? null ) || (float) $item['unitPrice'] < 0
                || ! is_numeric( $quantity ) || (int) $quantity < 1 || (float) $quantity !== (float) (int) $quantity ) {
                return false;
            }
        }

        $old_adjust = array_map( [ self::class, 'formula_line_key' ], $stored['adjustment']['items'] );
        $new_adjust = array_map( [ self::class, 'formula_line_key' ], $sent['adjustment']['items'] );
        $added      = self::added( $old_adjust, $new_adjust );
        if ( null === $added ) {
            return false;
        }
        foreach ( $added as $index ) {
            $formula = $sent['adjustment']['items'][ $index ]['formula'] ?? null;
            // A discount lowers what the order's creator set: that is a price change.
            if ( ! is_array( $formula ) || ! is_numeric( $formula[1] ?? null ) || (float) $formula[1] < 0 ) {
                return false;
            }
        }
        $old_tax = array_map( [ self::class, 'formula_line_key' ], $stored['tax']['items'] );
        $new_tax = array_map( [ self::class, 'formula_line_key' ], $sent['tax']['items'] );
        if ( self::added( $old_tax, $new_tax ) !== [] ) {
            return false;
        }

        try {
            $total = Details::from_json( $sent )->calculate();
        } catch ( \Throwable $e ) {
            return false;
        }
        if ( ! is_numeric( $attributes['total_amount'] ) || ! is_numeric( $old_total ) ) {
            return false;
        }
        $sent_total = Decimal::from_string( (string) $attributes['total_amount'] )->to_minor_units();
        return $total->to_minor_units() === $sent_total && $sent_total >= Decimal::from_string( (string) $old_total )->to_minor_units();
    }

    /**
     * Indexes of the sent list's lines that are not stored ones, each stored line matched once.
     *
     * @param string[] $stored
     * @param string[] $sent
     * @return int[]|null Null when a stored line is missing or changed.
     */
    private static function added( array $stored, array $sent ): ?array {
        $left = $sent;
        foreach ( $stored as $key ) {
            $found = array_search( $key, $left, true );
            if ( false === $found ) {
                return null;
            }
            unset( $left[ $found ] );
        }
        return array_keys( $left );
    }

    /**
     * @param string[] $stored
     * @param string[] $sent
     */
    private static function keeps_all( array $stored, array $sent ): bool {
        return null !== self::added( $stored, $sent );
    }

    /**
     * What sets a booking line's price: its amount follows from these.
     *
     * @param mixed $item
     */
    private static function booking_line_key( $item ): string {
        $item = (array) $item;
        return (string) json_encode( self::normalize( [ $item['id'] ?? null, $item['title'] ?? null, $item['quantity'] ?? null, $item['unitPrice'] ?? null ] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- no WP here.
    }

    /**
     * What sets an adjustment or tax line: its amount follows from the formula and the subtotal.
     *
     * @param mixed $item
     */
    private static function formula_line_key( $item ): string {
        $item = (array) $item;
        return (string) json_encode( self::normalize( [ $item['id'] ?? null, $item['title'] ?? null, $item['formula'] ?? null ] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- no WP here.
    }

    /**
     * @param mixed $value Array or JSON string.
     * @return mixed
     */
    private static function decoded( $value ) {
        return is_string( $value ) ? json_decode( $value, true ) : $value;
    }

    /**
     * The payment status after a price change, from what was actually paid: payment fields are
     * not client-writable on an order's booking, so a raised price would otherwise stay `complete`.
     *
     * @param array $old        Stored booking (to_array shape).
     * @param array $attributes Booking write payload, after strip_ignored.
     * @return string|null Null when the total does not change or the status stands (refunded).
     */
    public static function repriced_payment_status( array $old, array $attributes ) {
        if ( ! array_key_exists( 'total_amount', $attributes ) || self::same( $old['total_amount'] ?? null, $attributes['total_amount'] ) ) {
            return null;
        }
        $paid     = (int) round( (float) ( $old['paid_amount'] ?? 0 ) * 100 );
        $refunded = (int) round( (float) ( $old['refunded_amount'] ?? 0 ) * 100 );
        $total    = (int) round( (float) $attributes['total_amount'] * 100 );
        return PaymentStatusRule::repriced( (string) ( $old['payment_status'] ?? '' ), $paid + $refunded, $total, $refunded );
    }

    /**
     * @param array    $old
     * @param array    $attributes
     * @param string[] $fields
     */
    private static function any_changed( array $old, array $attributes, array $fields ): bool {
        foreach ( $fields as $field ) {
            if ( ! array_key_exists( $field, $attributes ) ) {
                continue;
            }
            $changed = 'extraBookingItems' === $field
                ? self::extras_key( $old[ $field ] ?? null ) !== self::extras_key( $attributes[ $field ] )
                : ! self::same( $old[ $field ] ?? null, $attributes[ $field ] );
            if ( $changed ) {
                return true;
            }
        }
        return false;
    }

    /**
     * What was booked in an extras list: id, choice and quantity per item, in any order. Titles and
     * amounts are left out: forms re-send them reshaped, and a price change is caught as a price.
     *
     * @param mixed $items Stored or sent `extraBookingItems` (array or JSON).
     * @return string[]
     */
    private static function extras_key( $items ): array {
        if ( is_string( $items ) ) {
            $items = json_decode( $items, true );
        }
        $keys = [];
        foreach ( is_array( $items ) ? $items : [] as $item ) {
            $item = (array) $item;
            if ( ! isset( $item['id'] ) ) {
                continue;
            }
            $keys[] = (string) $item['id'] . '|' . (string) ( $item['choiceId'] ?? '' ) . '|' . (int) ( $item['quantity'] ?? 1 );
        }
        sort( $keys );
        return $keys;
    }

    /**
     * Changing the length is an edit (price may depend on it); keeping it while changing the
     * start, location or agents is a move.
     *
     * @param array $old  Stored appointment (to_array shape, with agent_ids).
     * @param array $data Appointment write payload.
     * @return string[] Subset of [move, edit].
     */
    public static function appointment_actions( array $old, array $data ): array {
        $actions = [];
        if ( self::any_changed( $old, $data, self::EDIT_APPOINTMENT_FIELDS ) ) {
            $actions[] = OrderPolicy::ACTION_EDIT;
        }

        $old_length = self::length( $old['datetime_start'] ?? null, $old['datetime_end'] ?? null );
        $new_length = self::length( $data['datetime_start'] ?? $old['datetime_start'] ?? null, $data['datetime_end'] ?? $old['datetime_end'] ?? null );
        if ( $old_length !== $new_length && ! in_array( OrderPolicy::ACTION_EDIT, $actions, true ) ) {
            $actions[] = OrderPolicy::ACTION_EDIT;
        }

        $moved = false;
        foreach ( self::MOVE_APPOINTMENT_FIELDS as $field ) {
            if ( array_key_exists( $field, $data ) && ! self::same_time_or_value( $old[ $field ] ?? null, $data[ $field ] ) ) {
                $moved = true;
            }
        }
        if ( array_key_exists( 'agent_ids', $data ) && ! self::same_ids( $old['agent_ids'] ?? [], $data['agent_ids'] ?? [] ) ) {
            $moved = true;
        }
        if ( $moved ) {
            $actions[] = OrderPolicy::ACTION_MOVE;
        }
        return $actions;
    }

    /**
     * What an appointment edit is, when it is one an addition may make: `service` when the service
     * changes, `longer` when only the length grows. Null for any other edit.
     *
     * @param array $old  Stored appointment (to_array shape).
     * @param array $data Appointment write payload.
     */
    public static function edit_kind( array $old, array $data ): ?string {
        if ( array_key_exists( 'service_id', $data ) && ! self::same( $old['service_id'] ?? null, $data['service_id'] ) ) {
            return 'service';
        }
        if ( self::any_changed( $old, $data, self::EDIT_APPOINTMENT_FIELDS ) ) {
            return null;
        }
        $old_length = self::length( $old['datetime_start'] ?? null, $old['datetime_end'] ?? null );
        $new_length = self::length( $data['datetime_start'] ?? $old['datetime_start'] ?? null, $data['datetime_end'] ?? $old['datetime_end'] ?? null );
        return null !== $old_length && null !== $new_length && $new_length > $old_length ? 'longer' : null;
    }

    /**
     * The extras a booking write adds, when the write is an addition: what may make a visit longer.
     *
     * @param array $old        Stored booking (to_array shape).
     * @param array $attributes Booking write payload, after strip_ignored.
     * @return array[] Extra items (extraBookingItems shape); empty when none is added or it is no addition.
     */
    public static function added_extras( array $old, array $attributes ): array {
        if ( ! array_key_exists( 'extraBookingItems', $attributes ) || ! self::is_addition( $old, $attributes ) ) {
            return [];
        }
        $sent  = array_values( array_filter( array_map( fn( $item ) => (array) $item, (array) self::decoded( $attributes['extraBookingItems'] ) ), fn( $item ) => isset( $item['id'] ) ) );
        $keys  = array_map( fn( $item ) => self::extras_key( [ $item ] )[0], $sent );
        $added = self::added( self::extras_key( $old['extraBookingItems'] ?? null ), $keys );
        return null === $added ? [] : array_map( fn( $index ) => $sent[ $index ], $added );
    }

    /**
     * A booking's details with its service line replaced, every other line kept, amounts and total
     * recalculated. What a date of a series is worth after its service is swapped.
     *
     * The service line is the one marked `service`; lines saved without meta have no mark, and then it is
     * the first, where every blueprint puts it. TS: swapServiceLines().
     *
     * @param mixed            $details_json Stored or sent details (array or JSON).
     * @param int|float|string $total        Its total, for partial details.
     * @param array            $service_line The new service's line (BookingItem JSON with meta).
     * @return array{0: array, 1: string} Details JSON, each booking line's meta kept, and the total.
     */
    public static function with_service_line( $details_json, $total, array $service_line ): array {
        $json  = Details::normalize_json( self::decoded( $details_json ), $total );
        $items = array_values( $json['booking']['items'] );
        $codes = array_map( fn( $item ) => is_array( $item['meta'] ?? null ) ? ( $item['meta']['code'] ?? null ) : null, $items );
        $at    = array_search( 'service', $codes, true );
        if ( false !== $at ) {
            $lines = array_values( array_filter( $items, fn( $item, $index ) => 'service' !== $codes[ $index ], ARRAY_FILTER_USE_BOTH ) );
        } else {
            $at    = 0;
            $lines = array_slice( $items, 1 );
        }
        array_splice( $lines, min( $at, count( $lines ) ), 0, [ $service_line ] );
        $json['booking']['items'] = $lines;
        $details                  = Details::from_json( $json );
        $details->calculate();
        $priced = $details->to_json();
        // BookingItem::to_json() leaves out `meta`; the form reads it to find each line's service or extra.
        foreach ( $lines as $index => $line ) {
            if ( isset( $line['meta'] ) ) {
                $priced['booking']['items'][ $index ]['meta'] = $line['meta'];
            }
        }
        return [ $priced, $details->tax->total->to_string() ];
    }

    /**
     * @param string|null $start
     * @param string|null $end
     * @return int Minutes between two datetimes; 0 when either is missing.
     */
    public static function length_minutes( $start, $end ): int {
        return intdiv( (int) self::length( $start, $end ), 60 );
    }

    /**
     * @param string|null $start
     * @param string|null $end
     * @return int|null Seconds between two datetimes; null when either is missing.
     */
    private static function length( $start, $end ) {
        if ( empty( $start ) || empty( $end ) ) {
            return null;
        }
        return strtotime( $end ) - strtotime( $start );
    }

    private static function same_time_or_value( $a, $b ): bool {
        if ( is_string( $a ) && is_string( $b ) && false !== strtotime( $a ) && false !== strtotime( $b ) ) {
            return strtotime( $a ) === strtotime( $b );
        }
        return self::same( $a, $b );
    }

    private static function same_ids( $a, $b ): bool {
        $a = array_map( 'intval', (array) $a );
        $b = array_map( 'intval', (array) $b );
        sort( $a );
        sort( $b );
        return $a === $b;
    }

    /**
     * Equal after normalizing JSON strings, key order and number types (50, 50.0, "50.00").
     *
     * @param mixed $a
     * @param mixed $b
     */
    public static function same( $a, $b ): bool {
        return self::normalize( $a ) === self::normalize( $b );
    }

    private static function normalize( $value ) {
        if ( is_string( $value ) ) {
            $trimmed = trim( $value );
            if ( '' === $trimmed ) {
                return null;
            }
            if ( '{' === $trimmed[0] || '[' === $trimmed[0] ) {
                $decoded = json_decode( $trimmed, true );
                if ( JSON_ERROR_NONE === json_last_error() ) {
                    return self::normalize( $decoded );
                }
            }
            return is_numeric( $value ) ? round( (float) $value, 6 ) : $value;
        }
        if ( is_int( $value ) || is_float( $value ) ) {
            return round( (float) $value, 6 );
        }
        if ( is_object( $value ) ) {
            $value = (array) $value;
        }
        if ( is_array( $value ) ) {
            $is_list = array_keys( $value ) === range( 0, count( $value ) - 1 );
            if ( ! $is_list ) {
                ksort( $value );
            }
            return array_map( [ self::class, 'normalize' ], $value );
        }
        return $value;
    }
}
