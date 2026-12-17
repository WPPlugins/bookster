<?php
namespace Bookster\Features\Notification;

use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Notice\SystemNotices;
use Bookster\Features\Notice\TriggerCatalog;

/**
 * Which in-app alerts a root trigger raises, and their text. No DB access; the text uses WordPress i18n.
 *
 * The `type` names are the ones the mobile app reads (`mobile/bookster/src/lib/schema/notification.schema.ts`).
 *
 * @parity none — server-only rule.
 */
class InAppAlerts {

    public const RECIPIENT_MANAGER = 'manager';
    public const RECIPIENT_AGENT   = 'agent';

    public const BY_CUSTOMER = 'customer';
    public const BY_MANAGER  = 'manager';

    /** By trigger action. */
    private const TYPES = [
        'created'  => 'book_created',
        'approved' => 'book_approved',
        'canceled' => 'book_cancelled',
        'moved'    => 'book_time_changed',
        'deleted'  => 'book_deleted',
    ];

    /**
     * The trigger the alerts read. Moving one booking out of a group appointment, or into another one,
     * records only booking.updated with its old `appointment_id`; to its agents that is a move.
     *
     * @param array $root A `bookster_trigger` root.
     */
    public static function trigger_of( array $root ): string {
        $trigger = (string) $root['trigger'];
        if ( TriggerCatalog::BOOKING_UPDATED !== $trigger ) {
            return $trigger;
        }
        foreach ( (array) ( $root['before'] ?? [] ) as $before ) {
            if ( array_key_exists( 'appointment_id', (array) $before ) ) {
                return TriggerCatalog::BOOKING_MOVED;
            }
        }
        return $trigger;
    }

    /**
     * Whether any alert listens to the trigger, before its bookings are loaded.
     *
     * @param string $trigger
     */
    public static function alerts_on( string $trigger ): bool {
        return TriggerCatalog::is_core_booking_event( $trigger ) && isset( self::TYPES[ TriggerCatalog::action_of( $trigger ) ] );
    }

    /**
     * @param string   $trigger         TriggerCatalog booking or order trigger.
     * @param string   $by              BY_CUSTOMER or BY_MANAGER; anyone else raises no alert.
     * @param array[]  $items           booking_id, book_status, agent_ids — the root's bookings.
     * @param int|null $actor_agent_id  The acting staff member's own agent record: never alerted.
     * @return array[] recipient, recipient_id (agent id; null for every manager), type, by, booking_ids — one per recipient.
     */
    public static function deliveries_of( string $trigger, string $by, array $items, ?int $actor_agent_id = null ): array {
        if ( ! self::alerts_on( $trigger ) || ! in_array( $by, [ self::BY_CUSTOMER, self::BY_MANAGER ], true ) ) {
            return [];
        }
        $action = TriggerCatalog::action_of( $trigger );
        $type   = self::TYPES[ $action ];
        if ( 'deleted' === $action && self::BY_MANAGER !== $by ) {
            return [];
        }

        $status = [
            'approved' => BookStatusEnum::APPROVED,
            'canceled' => BookStatusEnum::CANCELED,
        ][ $action ] ?? null;
        if ( 'created' === $action && self::BY_MANAGER === $by ) {
            // Staff-made bookings reach agents once approved.
            $status = BookStatusEnum::APPROVED;
        }
        if ( null !== $status ) {
            $items = array_values( array_filter( $items, fn( $item ) => $status === $item['book_status'] ) );
        }
        if ( empty( $items ) ) {
            return [];
        }

        $deliveries = [];
        if ( 'created' === $action && self::BY_CUSTOMER === $by ) {
            $deliveries[] = self::delivery( self::RECIPIENT_MANAGER, null, $type, $by, array_map( fn( $item ) => (int) $item['booking_id'], $items ) );
        }
        foreach ( SystemNotices::agent_groups_of( $items ) as $group ) {
            foreach ( $group['recipient_ids'] as $agent_id ) {
                if ( $agent_id !== $actor_agent_id ) {
                    $deliveries[] = self::delivery( self::RECIPIENT_AGENT, $agent_id, $type, $by, $group['booking_ids'] );
                }
            }
        }
        return $deliveries;
    }

    /**
     * @param string   $recipient
     * @param int|null $recipient_id
     * @param string   $type
     * @param string   $by
     * @param int[]    $booking_ids
     */
    private static function delivery( string $recipient, ?int $recipient_id, string $type, string $by, array $booking_ids ): array {
        return [
            'recipient'    => $recipient,
            'recipient_id' => $recipient_id,
            'type'         => $type,
            'by'           => $by,
            'booking_ids'  => array_values( array_map( 'intval', $booking_ids ) ),
        ];
    }

    /**
     * One alert per recipient and type for the triggers of one request: a batch status change or a group
     * appointment's move fires a root per booking.
     *
     * @param array[] $deliveries From deliveries_of().
     * @return array[] Same shape, in first-seen order.
     */
    public static function merge( array $deliveries ): array {
        $merged = [];
        foreach ( $deliveries as $delivery ) {
            $key = implode( ':', [ $delivery['recipient'], (string) $delivery['recipient_id'], $delivery['type'], $delivery['by'] ] );
            if ( ! isset( $merged[ $key ] ) ) {
                $merged[ $key ] = $delivery;
                continue;
            }
            $merged[ $key ]['booking_ids'] = array_values( array_unique( array_merge( $merged[ $key ]['booking_ids'], $delivery['booking_ids'] ) ) );
        }
        return array_values( $merged );
    }

    /**
     * @param string $type             From deliveries_of().
     * @param string $by               From deliveries_of().
     * @param int    $count            Appointments the alert is about.
     * @param string $customer_display Who booked, for a customer's new booking.
     * @return array{title: string, message: string}
     */
    public static function text_of( string $type, string $by, int $count, string $customer_display ): array {
        switch ( $type ) {
            case 'book_created':
                $title   = __( 'New Appointment', 'bookster' );
                $message = self::BY_CUSTOMER === $by
                    /* translators: %s: Customer name and email */
                    ? sprintf( __( '%s has booked a service.', 'bookster' ), $customer_display )
                    : __( 'A new appointment is on your schedule.', 'bookster' );
                break;
            case 'book_approved':
                $title   = __( 'Appointment Approved', 'bookster' );
                $message = __( 'Your appointment is approved.', 'bookster' );
                break;
            case 'book_cancelled':
                $title   = __( 'Appointment Canceled', 'bookster' );
                $message = __( 'Your appointment is canceled.', 'bookster' );
                break;
            case 'book_time_changed':
                $title   = __( 'Appointment Rescheduled', 'bookster' );
                $message = __( 'Your appointment schedule has been changed.', 'bookster' );
                break;
            default:
                $title   = __( 'Appointment Deleted', 'bookster' );
                $message = __( 'Your appointment has been deleted.', 'bookster' );
        }//end switch
        if ( $count > 1 ) {
            /* translators: %d: number of appointments */
            $message .= ' ' . sprintf( __( '(%d appointments)', 'bookster' ), $count );
        }
        return [
            'title'   => $title,
            'message' => $message,
        ];
    }
}
