<?php
namespace Bookster\Features\Notice;

use Bookster\Features\Enums\BookStatusEnum;

/**
 * Trigger names and reminder anchors. Saved notices and workflows reference these names, so they never
 * change once shipped — add new ones instead.
 *
 * @parity none — server-only catalog.
 */
class TriggerCatalog {

    public const BOOKING_CREATED  = 'booking.created';
    public const BOOKING_APPROVED = 'booking.approved';
    public const BOOKING_CANCELED = 'booking.canceled';
    public const BOOKING_MOVED    = 'booking.moved';
    public const BOOKING_DELETED  = 'booking.deleted';

    public const ORDER_CREATED  = 'order.created';
    public const ORDER_APPROVED = 'order.approved';
    public const ORDER_CANCELED = 'order.canceled';
    public const ORDER_MOVED    = 'order.moved';

    public const ANCHOR_BOOKING_START     = 'booking_start';
    public const ANCHOR_BOOKING_END       = 'booking_end';
    public const ANCHOR_ORDER_FIRST_START = 'order_first_start';
    public const ANCHOR_ORDER_LAST_END    = 'order_last_end';

    /**
     * The booking trigger a booking event maps to. A status change wins over a move made in the same write.
     *
     * @param string      $event      created | updated | deleted.
     * @param string|null $old_status Status before an update.
     * @param string|null $new_status Status after a create or update.
     * @param bool        $moved      The appointment's time changed.
     */
    public static function booking_trigger_of( string $event, ?string $old_status, ?string $new_status, bool $moved ): ?string {
        if ( 'created' === $event ) {
            return self::BOOKING_CREATED;
        }
        if ( 'deleted' === $event ) {
            return self::BOOKING_DELETED;
        }
        if ( 'updated' !== $event ) {
            return null;
        }
        if ( $old_status !== $new_status && BookStatusEnum::APPROVED === $new_status ) {
            return self::BOOKING_APPROVED;
        }
        if ( $old_status !== $new_status && BookStatusEnum::CANCELED === $new_status ) {
            return self::BOOKING_CANCELED;
        }
        return $moved ? self::BOOKING_MOVED : null;
    }

    /**
     * The action of a trigger — created | approved | canceled | moved | deleted — the same for a booking and an order trigger.
     *
     * @param string $trigger TriggerCatalog trigger.
     */
    public static function action_of( string $trigger ): string {
        $dot = strpos( $trigger, '.' );
        return false === $dot ? $trigger : substr( $trigger, $dot + 1 );
    }
}
