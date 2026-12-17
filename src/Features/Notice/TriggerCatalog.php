<?php
namespace Bookster\Features\Notice;

use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Record\RecordTypes;

/**
 * Trigger names and reminder anchors. Saved notices and workflows reference these names, so they never
 * change once shipped — add new ones instead.
 *
 * Each trigger declares its scope (what data it carries, Data\Variables::scopes()) and the record type
 * of its subject. A trigger may have no notice listening: webhooks and the activity log read it too.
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

    // Every change to a booking, also next to approved, canceled and moved; no built-in notice listens.
    public const BOOKING_UPDATED = 'booking.updated';
    public const ORDER_UPDATED   = 'order.updated';

    public const BOOKING_REMINDER = 'booking.reminder';
    public const ORDER_REMINDER   = 'order.reminder';

    // A refund row reached `succeeded`, once per row.
    public const REFUND_ISSUED = 'refund.issued';

    // A payment row on a booking or an order reached `succeeded`, once per row.
    public const PAYMENT_RECEIVED = 'payment.received';

    public const KIND_EVENT = 'event';
    public const KIND_TIME  = 'time';

    public const ANCHOR_BOOKING_START     = 'booking_start';
    public const ANCHOR_BOOKING_END       = 'booking_end';
    public const ANCHOR_ORDER_FIRST_START = 'order_first_start';
    public const ANCHOR_ORDER_LAST_END    = 'order_last_end';

    /**
     * Core triggers. kind: event (after a write) or time (when an anchor falls due) · scope · subject: the
     * record type the trigger is about · anchors: for a time trigger · catch_all: fires next to the named
     * triggers of the same action, so built-in notices don't listen to it · recorded: fired through
     * TriggerService::record_trigger() rather than from booking events.
     */
    public const CORE = [
        self::BOOKING_CREATED  => [
            'kind'    => self::KIND_EVENT,
            'scope'   => 'booking',
            'subject' => RecordTypes::BOOKING,
        ],
        self::BOOKING_APPROVED => [
            'kind'    => self::KIND_EVENT,
            'scope'   => 'booking',
            'subject' => RecordTypes::BOOKING,
        ],
        self::BOOKING_CANCELED => [
            'kind'    => self::KIND_EVENT,
            'scope'   => 'booking',
            'subject' => RecordTypes::BOOKING,
        ],
        self::BOOKING_MOVED    => [
            'kind'    => self::KIND_EVENT,
            'scope'   => 'booking',
            'subject' => RecordTypes::BOOKING,
        ],
        self::BOOKING_DELETED  => [
            'kind'    => self::KIND_EVENT,
            'scope'   => 'booking',
            'subject' => RecordTypes::BOOKING,
        ],
        self::BOOKING_UPDATED  => [
            'kind'      => self::KIND_EVENT,
            'scope'     => 'booking',
            'subject'   => RecordTypes::BOOKING,
            'catch_all' => true,
        ],
        self::ORDER_CREATED    => [
            'kind'    => self::KIND_EVENT,
            'scope'   => 'order',
            'subject' => RecordTypes::ORDER,
        ],
        self::ORDER_APPROVED   => [
            'kind'    => self::KIND_EVENT,
            'scope'   => 'order',
            'subject' => RecordTypes::ORDER,
        ],
        self::ORDER_CANCELED   => [
            'kind'    => self::KIND_EVENT,
            'scope'   => 'order',
            'subject' => RecordTypes::ORDER,
        ],
        self::ORDER_MOVED      => [
            'kind'    => self::KIND_EVENT,
            'scope'   => 'order',
            'subject' => RecordTypes::ORDER,
        ],
        self::ORDER_UPDATED    => [
            'kind'      => self::KIND_EVENT,
            'scope'     => 'order',
            'subject'   => RecordTypes::ORDER,
            'catch_all' => true,
        ],
        self::BOOKING_REMINDER => [
            'kind'    => self::KIND_TIME,
            'scope'   => 'booking',
            'subject' => RecordTypes::BOOKING,
            'anchors' => [ self::ANCHOR_BOOKING_START, self::ANCHOR_BOOKING_END ],
        ],
        self::ORDER_REMINDER   => [
            'kind'    => self::KIND_TIME,
            'scope'   => 'order',
            'subject' => RecordTypes::ORDER,
            'anchors' => [ self::ANCHOR_ORDER_FIRST_START, self::ANCHOR_ORDER_LAST_END ],
        ],
        // Its subject is the refunded booking, or the order when the payment was for one.
        self::REFUND_ISSUED    => [
            'kind'     => self::KIND_EVENT,
            'scope'    => 'refund',
            'subject'  => RecordTypes::BOOKING,
            'recorded' => true,
        ],
        // Its subject is the paid booking, or the order. Built-in notices take no `received` action.
        self::PAYMENT_RECEIVED => [
            'kind'     => self::KIND_EVENT,
            'scope'    => 'booking',
            'subject'  => RecordTypes::BOOKING,
            'recorded' => true,
        ],
    ];

    /**
     * Core triggers and the ones add-ons register.
     *
     * @return array<string, array> Name => entry, as in CORE.
     */
    public static function entries(): array {
        /**
         * Register a trigger: name => kind, scope, subject (and anchors for a time trigger). An add-on fires
         * its own through TriggerService::record_trigger(). Core names can't be replaced, and an entry
         * missing kind, scope or subject is left out.
         *
         * @param array $entries
         */
        $entries = apply_filters( 'bookster_trigger_catalog', self::CORE );
        $valid   = array_filter(
            is_array( $entries ) ? $entries : [],
            function ( $entry ) {
                return is_array( $entry ) && in_array( $entry['kind'] ?? null, [ self::KIND_EVENT, self::KIND_TIME ], true )
                    && is_string( $entry['scope'] ?? null ) && is_string( $entry['subject'] ?? null );
            }
        );
        return array_merge( $valid, self::CORE );
    }

    /**
     * @param string $trigger
     * @return array|null The trigger's entry, or null for a name no one registered.
     */
    public static function entry( string $trigger ): ?array {
        return self::entries()[ $trigger ] ?? null;
    }

    /**
     * A core event trigger about bookings, as built-in notices listen to — no WP calls.
     *
     * @param string $trigger
     */
    public static function is_core_booking_event( string $trigger ): bool {
        $entry = self::CORE[ $trigger ] ?? null;
        return null !== $entry && self::KIND_EVENT === $entry['kind'] && empty( $entry['catch_all'] ) && in_array( $entry['scope'], [ 'booking', 'order' ], true );
    }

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
