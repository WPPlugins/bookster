<?php
namespace Bookster\Features\Notice;

use Bookster\Features\Notice\Data\Variables;

/**
 * The notices an owner edits on the Notifications page: the built-in ones (SystemNotices) and the two that
 * staff send by hand from a booking. Ids are the keys of the email and SMS notification settings.
 *
 * @parity none — the admin reads export().
 */
class NoticeCatalog {

    /** Sent only when staff resend a booking's details, so they have no on switch. */
    public const MANUAL = [
        'manual_resend_appt_customer' => SystemNotices::RECIPIENT_CUSTOMER,
        'manual_resend_appt_agent'    => SystemNotices::RECIPIENT_AGENT,
    ];

    /** Row order on the page, within each recipient. */
    private const ORDER = [
        'new_pending_booking_customer',
        'approved_appt_customer',
        'canceled_appt_customer',
        'moved_appt_customer',
        'refund_issued_customer',
        'manual_resend_appt_customer',
        'approved_appt_agent',
        'canceled_appt_agent',
        'moved_appt_agent',
        'manual_resend_appt_agent',
        'new_booking_manager',
    ];

    /** Paths whose value is empty in a notice to this recipient: staff notices carry no order total. */
    private const EMPTY_FOR = [
        SystemNotices::RECIPIENT_AGENT   => [ 'order.total' ],
        SystemNotices::RECIPIENT_MANAGER => [ 'order.total' ],
    ];

    /** @return string[] Notice ids, in page order: an add-on's after the notice its rule names in `after`, else last. */
    public static function ids(): array {
        $ids = self::ORDER;
        foreach ( SystemNotices::notices() as $notice => $rule ) {
            if ( in_array( $notice, $ids, true ) ) {
                continue;
            }
            $at = array_search( $rule['after'] ?? null, $ids, true );
            array_splice( $ids, false === $at ? count( $ids ) : $at + 1, 0, [ $notice ] );
        }
        return $ids;
    }

    /** @param string $notice */
    public static function exists( string $notice ): bool {
        return in_array( $notice, self::ids(), true );
    }

    /**
     * @param string $notice
     * @return string|null manager | customer | agent; null for an unknown id.
     */
    public static function recipient_of( string $notice ): ?string {
        return SystemNotices::rule_of( $notice )['to'] ?? self::MANUAL[ $notice ] ?? null;
    }

    /** @param string $notice */
    public static function is_manual( string $notice ): bool {
        return isset( self::MANUAL[ $notice ] );
    }

    /**
     * Tags the notice can fill on a channel, as the admin lists them: no older names, nothing the
     * recipient's notice leaves empty.
     *
     * @param string $notice
     * @param string $channel
     * @return string[]
     */
    public static function tags_of( string $notice, string $channel ): array {
        if ( ! SystemNotices::sends_on( $notice, $channel ) ) {
            return [];
        }
        $empty = self::EMPTY_FOR[ self::recipient_of( $notice ) ] ?? [];
        $items = Variables::scopes()[ SystemNotices::scope_of( $notice ) ]['items'] ?? [];
        $tags  = [];
        foreach ( Variables::tags( $channel ) as $tag => $path ) {
            if ( in_array( $tag, Variables::LEGACY_TAGS, true ) || in_array( $path, $empty, true ) ) {
                continue;
            }
            if ( in_array( explode( '.', $path )[0], $items, true ) ) {
                $tags[] = $tag;
            }
        }
        return $tags;
    }

    /** @param string $notice */
    public static function label_of( string $notice ): string {
        $labels = [
            'new_pending_booking_customer' => __( 'Booking received', 'bookster' ),
            'approved_appt_customer'       => __( 'Booking approved', 'bookster' ),
            'canceled_appt_customer'       => __( 'Booking canceled', 'bookster' ),
            'moved_appt_customer'          => __( 'Booking moved', 'bookster' ),
            'refund_issued_customer'       => __( 'Refund issued', 'bookster' ),
            'manual_resend_appt_customer'  => __( 'Resent by staff', 'bookster' ),
            'approved_appt_agent'          => __( 'Booking approved', 'bookster' ),
            'canceled_appt_agent'          => __( 'Booking canceled', 'bookster' ),
            'moved_appt_agent'             => __( 'Booking moved', 'bookster' ),
            'manual_resend_appt_agent'     => __( 'Resent by staff', 'bookster' ),
            'new_booking_manager'          => __( 'New booking', 'bookster' ),
        ];
        return $labels[ $notice ] ?? (string) ( SystemNotices::rule_of( $notice )['label'] ?? $notice );
    }

    /**
     * @return array[] id, label, recipient, manual, channels (null for all), tags (per channel), in page order.
     */
    public static function export(): array {
        $out = [];
        foreach ( self::ids() as $notice ) {
            $out[] = [
                'id'        => $notice,
                'label'     => self::label_of( $notice ),
                'recipient' => self::recipient_of( $notice ),
                'manual'    => self::is_manual( $notice ),
                'channels'  => SystemNotices::channels_of( $notice ),
                'tags'      => [
                    Variables::CHANNEL_EMAIL => self::tags_of( $notice, Variables::CHANNEL_EMAIL ),
                    Variables::CHANNEL_SMS   => self::tags_of( $notice, Variables::CHANNEL_SMS ),
                ],
            ];
        }
        return $out;
    }
}
