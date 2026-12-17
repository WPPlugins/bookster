<?php
namespace Bookster\Features\Notice;

use Bookster\Features\Enums\BookStatusEnum;

/**
 * Whether a booking found by the reminder scan carries the reminder — no WP calls, no DB access. With the
 * `booking` group every booking does; with `order` only the first active booking ("before" reminders) or
 * the last ("after") — approved, as only approved bookings are reminded — so a stay gets one reminder.
 * Stateless: a canceled first night hands it to the next.
 *
 * @parity none — server-only rule.
 */
class ReminderAnchor {

    public const GROUP_BOOKING = 'booking';
    public const GROUP_ORDER   = 'order';

    /**
     * @param string  $group          booking | order.
     * @param string  $direction      before | after.
     * @param int     $booking_id     The booking the scan found.
     * @param array[] $order_bookings booking_id, book_status, datetime_start, datetime_end — every booking of its order.
     */
    public static function carries_reminder( string $group, string $direction, int $booking_id, array $order_bookings ): bool {
        if ( self::GROUP_ORDER !== $group ) {
            return true;
        }
        $anchor = self::anchor_of( $direction, $order_bookings );
        return $anchor === $booking_id;
    }

    /**
     * The group an order's reminders take before `bookster_reminder_anchor`: an order attended as one
     * visit (a bundle) shares one, any other order reminds each booking.
     *
     * @param string   $kind          The order's stored kind.
     * @param string[] $grouped_kinds OrderKinds::grouped().
     */
    public static function group_of_kind( string $kind, array $grouped_kinds ): string {
        return '' !== $kind && in_array( $kind, $grouped_kinds, true ) ? self::GROUP_ORDER : self::GROUP_BOOKING;
    }

    /**
     * The time an order reminder's claim counts from: the first start ("before") or the last end ("after")
     * of the bookings on the reminded booking's day, canceled ones included. A canceled first part of a visit
     * leaves it as it was, so the next part doesn't remind again; moving the order changes it, so a new
     * reminder goes out.
     *
     * @param string  $direction      before | after.
     * @param array[] $order_bookings booking_id, book_status, datetime_start, datetime_end.
     * @return string|null Site time; null when no booking is reminded.
     */
    public static function claim_time_of( string $direction, array $order_bookings ): ?string {
        $anchor = self::anchor_of( $direction, $order_bookings );
        if ( null === $anchor ) {
            return null;
        }
        $field = 'after' === $direction ? 'datetime_end' : 'datetime_start';
        $time  = '';
        foreach ( $order_bookings as $booking ) {
            if ( $anchor === (int) $booking['booking_id'] ) {
                $time = $booking[ $field ];
            }
        }
        // A whole-order move leaves canceled parts where they were: only those on the anchor's day count.
        $same_day = array_filter(
            array_column( $order_bookings, $field ),
            fn( $other ) => substr( $other, 0, 10 ) === substr( $time, 0, 10 )
        );
        return 'after' === $direction ? max( $same_day ) : min( $same_day );
    }

    /**
     * The TriggerCatalog trigger a reminder of this group fires.
     *
     * @param string $group booking | order.
     */
    public static function trigger_of( string $group ): string {
        return self::GROUP_ORDER === $group ? TriggerCatalog::ORDER_REMINDER : TriggerCatalog::BOOKING_REMINDER;
    }

    /**
     * The TriggerCatalog anchor a reminder uses.
     *
     * @param string $group     booking | order.
     * @param string $direction before | after.
     */
    public static function anchor_name_of( string $group, string $direction ): string {
        if ( self::GROUP_ORDER === $group ) {
            return 'after' === $direction ? TriggerCatalog::ANCHOR_ORDER_LAST_END : TriggerCatalog::ANCHOR_ORDER_FIRST_START;
        }
        return 'after' === $direction ? TriggerCatalog::ANCHOR_BOOKING_END : TriggerCatalog::ANCHOR_BOOKING_START;
    }

    private static function anchor_of( string $direction, array $order_bookings ): ?int {
        $anchor = null;
        foreach ( $order_bookings as $booking ) {
            if ( BookStatusEnum::APPROVED !== $booking['book_status'] ) {
                continue;
            }
            if ( null === $anchor ) {
                $anchor = $booking;
                continue;
            }
            $replaces = 'after' === $direction
                ? [ $booking['datetime_end'], (int) $booking['booking_id'] ] > [ $anchor['datetime_end'], (int) $anchor['booking_id'] ]
                : [ $booking['datetime_start'], (int) $booking['booking_id'] ] < [ $anchor['datetime_start'], (int) $anchor['booking_id'] ];
            if ( $replaces ) {
                $anchor = $booking;
            }
        }
        return null === $anchor ? null : (int) $anchor['booking_id'];
    }
}
