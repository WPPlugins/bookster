<?php

namespace Bookster\Features\Order;

use Bookster\Features\Enums\PaymentStatusEnum;

/**
 * Which order-policy actions a write to an order's booking or appointment implies — no WP, no DB.
 * Only fields that actually change count, so a form that re-sends stored values is not rejected.
 *
 * @parity none — server guard glue; the client reads the policy, it never diffs writes. Only
 * repriced_payment_status has a client copy (`packages/booking/src/details/details.payment.ts`).
 */
class OrderWriteDiff {

    /** Never client-writable on an order's booking: dropped, not rejected. */
    const IGNORED_BOOKING_FIELDS = [ 'order_id', 'paid_amount', 'payment_status' ];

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
     * @return string[] Subset of [status, edit, price].
     */
    public static function booking_actions( array $old, array $attributes ): array {
        $actions = [];
        if ( array_key_exists( 'book_status', $attributes ) && $attributes['book_status'] !== ( $old['book_status'] ?? null ) ) {
            $actions[] = OrderPolicy::ACTION_STATUS;
        }
        if ( self::any_changed( $old, $attributes, self::EDIT_BOOKING_FIELDS ) ) {
            $actions[] = OrderPolicy::ACTION_EDIT;
        }
        if ( self::any_changed( $old, $attributes, self::PRICE_BOOKING_FIELDS ) ) {
            $actions[] = OrderPolicy::ACTION_PRICE;
        }
        return $actions;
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
        $status = (string) ( $old['payment_status'] ?? '' );
        if ( PaymentStatusEnum::REFUNDED === $status ) {
            return null;
        }
        $paid  = (int) round( (float) ( $old['paid_amount'] ?? 0 ) * 100 );
        $total = (int) round( (float) $attributes['total_amount'] * 100 );
        if ( $paid >= $total ) {
            $next = PaymentStatusEnum::COMPLETE;
        } elseif ( 0 === $paid && PaymentStatusEnum::UNPAID === $status ) {
            $next = PaymentStatusEnum::UNPAID;
        } else {
            $next = PaymentStatusEnum::INCOMPLETE;
        }
        return $next === $status ? null : $next;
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
