<?php
namespace Bookster\Features\Notice;

/**
 * Notifications › Reminders. A reminder channel takes part by adding `editor` to its
 * `bookster_reminder_channels` entry; a reminder add-on older than the tab has none, keeps its own screen,
 * and the tab stays hidden.
 *
 * `editor`:
 * - label     string
 * - medium    email | sms: the notice channel whose editor renders the preview and Send test (PREVIEW_AS)
 * - fields    callable(): array[] — as NoticeEditor's fields
 * - defaults  callable( string $recipient ): array — field values for a new reminder
 * - reminders callable(): array[] — id, recipient, enabled, title, offset [before|after, hours|days, amount],
 *             hour (sending hour of a reminder counted in days), and each field
 * - save      callable( string $id, ?array $reminder ): void — the reminder as listed, or null to delete it
 * - status    callable(): ?string — optional; why nothing sends on this channel right now, or null
 *
 * Timing keeps the choices the reminder screen always had: the scan counts a "before" reminder from the
 * booking's start and an "after" one from its end.
 *
 * @parity none — WP-dependent glue.
 */
class NoticeReminders {

    public const RECIPIENTS = [ SystemNotices::RECIPIENT_CUSTOMER, SystemNotices::RECIPIENT_AGENT ];
    public const AMOUNTS    = [
        'hours' => [ 1, 2, 4, 6, 12 ],
        'days'  => [ 1, 2, 3, 5, 7, 14 ],
    ];
    public const HOURS      = [ 6, 8, 10, 12, 14, 16, 18, 20 ];

    /**
     * The notice each recipient's reminder previews as, through the Notifications page's own preview and
     * Send test: same template, same tags.
     */
    public const PREVIEW_AS = [
        SystemNotices::RECIPIENT_CUSTOMER => 'approved_appt_customer',
        SystemNotices::RECIPIENT_AGENT    => 'approved_appt_agent',
    ];

    /** @return array<string, array> Channel id => editor. */
    public static function channels(): array {
        $out = [];
        foreach ( apply_filters( 'bookster_reminder_channels', [] ) as $id => $channel ) {
            if ( isset( $channel['editor'] ) && is_array( $channel['editor'] ) ) {
                $out[ $id ] = $channel['editor'];
            }
        }
        return $out;
    }

    public static function is_available(): bool {
        return [] !== self::channels();
    }

    /**
     * The tab's data: channels with their fields and defaults, and every reminder.
     *
     * @return array{channels: array[], reminders: array[]}
     */
    public static function state(): array {
        $channels  = [];
        $reminders = [];
        foreach ( self::channels() as $id => $editor ) {
            $medium     = self::medium_of( $editor );
            $preview    = NoticeEditor::channels()[ $medium ] ?? null;
            $channels[] = [
                'id'       => $id,
                'label'    => (string) $editor['label'],
                'medium'   => $medium,
                'fields'   => array_values( call_user_func( $editor['fields'] ) ),
                'defaults' => array_combine( self::RECIPIENTS, array_map( fn( $r ) => (object) call_user_func( $editor['defaults'], $r ), self::RECIPIENTS ) ),
                'sendTest' => isset( $preview['send_test'] ),
                'status'   => isset( $editor['status'] ) ? call_user_func( $editor['status'] ) : null,
            ];
            foreach ( (array) call_user_func( $editor['reminders'] ) as $reminder ) {
                $reminders[] = [ 'channel' => $id ] + $reminder;
            }
        }
        return [
            'channels'  => $channels,
            'reminders' => $reminders,
            'previewAs' => self::PREVIEW_AS,
        ];
    }

    /**
     * Creates or replaces a reminder.
     *
     * @param string      $channel
     * @param string|null $id    Null for a new reminder.
     * @param mixed       $input recipient, enabled, title, offset, hour, and each field.
     * @return array|\WP_Error The saved reminder.
     */
    public static function save( string $channel, ?string $id, $input ) {
        $editor = self::channels()[ $channel ] ?? null;
        if ( null === $editor ) {
            return new \WP_Error( 'bookster_channel_not_found', __( 'No such channel.', 'bookster' ), [ 'status' => 404 ] );
        }
        if ( null !== $id && null === self::find( $editor, $id ) ) {
            return new \WP_Error( 'bookster_reminder_not_found', __( 'No such reminder.', 'bookster' ), [ 'status' => 404 ] );
        }
        $reminder = self::check( $editor, is_array( $input ) ? $input : [] );
        if ( is_wp_error( $reminder ) ) {
            return $reminder;
        }
        $reminder = [ 'id' => $id ?? wp_generate_uuid4() ] + $reminder;
        call_user_func( $editor['save'], $reminder['id'], $reminder );
        return [ 'channel' => $channel ] + $reminder;
    }

    /**
     * Turns a reminder on or off, keeping the rest as saved.
     *
     * @param string $channel
     * @param string $id
     * @param mixed  $enabled
     * @return array|\WP_Error
     */
    public static function toggle( string $channel, string $id, $enabled ) {
        $editor = self::channels()[ $channel ] ?? null;
        $saved  = null === $editor ? null : self::find( $editor, $id );
        if ( null === $saved ) {
            return new \WP_Error( 'bookster_reminder_not_found', __( 'No such reminder.', 'bookster' ), [ 'status' => 404 ] );
        }
        if ( ! is_bool( $enabled ) ) {
            return new \WP_Error( 'bookster_invalid_enabled', __( 'Send on or off.', 'bookster' ), [ 'status' => 400 ] );
        }
        $saved['enabled'] = $enabled;
        call_user_func( $editor['save'], $id, $saved );
        return [ 'channel' => $channel ] + $saved;
    }

    /**
     * @param string $channel
     * @param string $id
     * @return true|\WP_Error
     */
    public static function delete( string $channel, string $id ) {
        $editor = self::channels()[ $channel ] ?? null;
        if ( null === $editor || null === self::find( $editor, $id ) ) {
            return new \WP_Error( 'bookster_reminder_not_found', __( 'No such reminder.', 'bookster' ), [ 'status' => 404 ] );
        }
        call_user_func( $editor['save'], $id, null );
        return true;
    }

    /**
     * The reminder as it would be saved, or why not.
     *
     * @param array $editor
     * @param array $input
     * @return array|\WP_Error
     */
    private static function check( array $editor, array $input ) {
        $bad    = fn( string $message ) => new \WP_Error( 'bookster_invalid_reminder', $message, [ 'status' => 400 ] );
        $title  = $input['title'] ?? null;
        $offset = $input['offset'] ?? null;
        if ( ! in_array( $input['recipient'] ?? null, self::RECIPIENTS, true ) ) {
            return $bad( __( 'Choose who gets the reminder.', 'bookster' ) );
        }
        if ( ! is_bool( $input['enabled'] ?? null ) ) {
            return $bad( __( 'Send on or off.', 'bookster' ) );
        }
        if ( ! is_string( $title ) || '' === trim( $title ) || mb_strlen( $title ) > 100 ) {
            return $bad( __( 'Name: 1 to 100 characters.', 'bookster' ) );
        }
        if ( ! is_array( $offset ) || [ 0, 1, 2 ] !== array_keys( $offset ) || ! in_array( $offset[0], [ 'before', 'after' ], true )
            || ! in_array( $offset[1], [ 'hours', 'days' ], true ) || ! is_string( $offset[2] ) || ! ctype_digit( $offset[2] )
            || ! in_array( (int) $offset[2], self::AMOUNTS[ $offset[1] ], true ) ) {
            return $bad( __( 'Choose when it is sent.', 'bookster' ) );
        }
        $days = 'days' === $offset[1];
        $hour = $input['hour'] ?? null;
        if ( $days && ! in_array( $hour, self::HOURS, true ) ) {
            return $bad( __( 'Choose the hour it is sent.', 'bookster' ) );
        }
        $fields = NoticeEditor::check_fields( (array) call_user_func( $editor['fields'] ), $input );
        if ( is_wp_error( $fields ) ) {
            return $fields;
        }
        return [
            'recipient' => $input['recipient'],
            'enabled'   => $input['enabled'],
            'title'     => trim( $title ),
            'offset'    => [ $offset[0], $offset[1], (string) (int) $offset[2] ],
            'hour'      => $days ? $hour : null,
        ] + $fields;
    }

    /**
     * @param array  $editor
     * @param string $id
     */
    private static function find( array $editor, string $id ): ?array {
        foreach ( (array) call_user_func( $editor['reminders'] ) as $reminder ) {
            if ( (string) $reminder['id'] === $id ) {
                return $reminder;
            }
        }
        return null;
    }

    /** @param array $editor */
    private static function medium_of( array $editor ): string {
        return 'sms' === ( $editor['medium'] ?? '' ) ? 'sms' : 'email';
    }
}
