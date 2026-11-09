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
