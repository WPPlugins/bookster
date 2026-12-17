<?php
namespace Bookster\Features\Notice;

/**
 * What the Notifications page edits per channel. A channel takes part by adding `editor` to its
 * `bookster_notice_channels` entry; one without it (an add-on older than the page) keeps its own screen
 * and gets no column.
 *
 * `editor`:
 * - label     string
 * - fields    callable( string $notice ): array[] — key, label, type (text | textarea | email | phone), tags (bool),
 *             required (bool), max (characters)
 * - values    callable(): array — notice id => field values, plus `enabled` for a notice that has a switch
 * - defaults  callable(): array — notice id => field values
 * - save      callable( string $notice, array $values ): void — `enabled` and / or every field
 * - render    callable( string $notice, array $fields, NoticeSample $sample ): array — `body`, and `subject`
 *             for an email; the channel's send loader renders it
 * - send_test callable( string $notice, array $fields, NoticeSample $sample, string $to ): bool — optional
 * - validate  callable( string $notice, array $state ): ?string — optional; the notice as it would be saved
 *             (`enabled` and every field), an error to show or null
 * - status    callable(): ?string — optional; why nothing sends on this channel right now, or null
 *
 * @parity none — WP-dependent glue.
 */
class NoticeEditor {

    /** @return array<string, array> Channel id => editor. */
    public static function channels(): array {
        $out = [];
        foreach ( apply_filters( 'bookster_notice_channels', [] ) as $id => $channel ) {
            if ( isset( $channel['editor'] ) && is_array( $channel['editor'] ) ) {
                $out[ $id ] = $channel['editor'];
            }
        }
        return $out;
    }

    /**
     * The page's data: each notice, and per channel its fields, saved values and defaults.
     *
     * @return array
     */
    public static function state(): array {
        $channels = [];
        foreach ( self::channels() as $id => $editor ) {
            $fields = [];
            foreach ( NoticeCatalog::ids() as $notice ) {
                $fields[ $notice ] = array_values( call_user_func( $editor['fields'], $notice ) );
            }
            $channels[] = [
                'id'       => $id,
                'label'    => (string) $editor['label'],
                'fields'   => $fields,
                'values'   => (object) call_user_func( $editor['values'] ),
                'defaults' => (object) call_user_func( $editor['defaults'] ),
                'sendTest' => isset( $editor['send_test'] ),
                'status'   => isset( $editor['status'] ) ? call_user_func( $editor['status'] ) : null,
            ];
        }
        return [
            'notices'  => NoticeCatalog::export(),
            'channels' => $channels,
        ];
    }

    /**
     * Renders draft fields with sample bookings.
     *
     * @param string $notice
     * @param string $channel
     * @param mixed  $fields  From the request.
     * @param bool   $many    An order with two bookings.
     * @return array|\WP_Error `body`, and `subject` for an email.
     */
    public static function preview( string $notice, string $channel, $fields, bool $many ) {
        $editor = self::editor_of( $notice, $channel );
        if ( is_wp_error( $editor ) ) {
            return $editor;
        }
        // A half-typed recipient still previews; Save and Send test check it.
        $fields = self::fields_of( $editor, $notice, $fields, false );
        if ( is_wp_error( $fields ) ) {
            return $fields;
        }
        return call_user_func( $editor['render'], $notice, $fields, new NoticeSample( $many ) );
    }

    /**
     * Sends the preview to one address.
     *
     * @param string $notice
     * @param string $channel
     * @param mixed  $fields
     * @param bool   $many
     * @param string $to
     * @return true|\WP_Error
     */
    public static function send_test( string $notice, string $channel, $fields, bool $many, string $to ) {
        $editor = self::editor_of( $notice, $channel );
        if ( is_wp_error( $editor ) ) {
            return $editor;
        }
        if ( ! isset( $editor['send_test'] ) ) {
            return new \WP_Error( 'bookster_no_send_test', __( 'This channel has no test send.', 'bookster' ), [ 'status' => 400 ] );
        }
        $is_email = 'email' === $channel;
        if ( $is_email && ! is_email( $to ) ) {
            return new \WP_Error( 'bookster_invalid_email', __( 'Enter a valid email address.', 'bookster' ), [ 'status' => 400 ] );
        }
        $fields = self::fields_of( $editor, $notice, $fields );
        if ( is_wp_error( $fields ) ) {
            return $fields;
        }
        if ( ! call_user_func( $editor['send_test'], $notice, $fields, new NoticeSample( $many ), $to ) ) {
            // Other channels check the address themselves, so a typo also lands here: 400, not a server error.
            return $is_email
                ? new \WP_Error( 'bookster_send_failed', __( 'The email could not be sent. Check the site can send mail.', 'bookster' ), [ 'status' => 500 ] )
                : new \WP_Error( 'bookster_send_failed', __( 'The test could not be sent. Check the number, then the channel settings.', 'bookster' ), [ 'status' => 400 ] );
        }
        return true;
    }

    /**
     * Saves a notice's switch, its fields, or both.
     *
     * @param string $notice
     * @param string $channel
     * @param mixed  $values `enabled`, and every field when saving content.
     * @return true|\WP_Error
     */
    public static function save( string $notice, string $channel, $values ) {
        $editor = self::editor_of( $notice, $channel );
        if ( is_wp_error( $editor ) ) {
            return $editor;
        }
        $values = is_array( $values ) ? $values : [];
        $out    = [];
        if ( array_key_exists( 'enabled', $values ) ) {
            if ( NoticeCatalog::is_manual( $notice ) || ! is_bool( $values['enabled'] ) ) {
                return new \WP_Error( 'bookster_invalid_enabled', __( 'This notice has no on switch.', 'bookster' ), [ 'status' => 400 ] );
            }
            $out['enabled'] = $values['enabled'];
        }
        unset( $values['enabled'] );
        if ( ! empty( $values ) ) {
            $fields = self::fields_of( $editor, $notice, $values );
            if ( is_wp_error( $fields ) ) {
                return $fields;
            }
            $out += $fields;
        }
        if ( empty( $out ) ) {
            return new \WP_Error( 'bookster_nothing_to_save', __( 'Nothing to save.', 'bookster' ), [ 'status' => 400 ] );
        }
        if ( isset( $editor['validate'] ) ) {
            // A switch alone is checked against the saved fields: turning on a notice with no recipient fails.
            $saved = (array) ( call_user_func( $editor['values'] )[ $notice ] ?? [] );
            $error = call_user_func( $editor['validate'], $notice, array_merge( $saved, $out ) );
            if ( is_string( $error ) && '' !== $error ) {
                return new \WP_Error( 'bookster_invalid_notice', $error, [ 'status' => 400 ] );
            }
        }
        call_user_func( $editor['save'], $notice, $out );
        return true;
    }

    /**
     * @param string $notice
     * @param string $channel
     * @return array|\WP_Error
     */
    private static function editor_of( string $notice, string $channel ) {
        if ( ! NoticeCatalog::exists( $notice ) ) {
            return new \WP_Error( 'bookster_notice_not_found', __( 'No such notice.', 'bookster' ), [ 'status' => 404 ] );
        }
        $editor = self::channels()[ $channel ] ?? null;
        if ( null === $editor || ! SystemNotices::sends_on( $notice, $channel ) ) {
            return new \WP_Error( 'bookster_channel_not_found', __( 'No such channel.', 'bookster' ), [ 'status' => 404 ] );
        }
        return $editor;
    }

    /**
     * Every field the channel declares for the notice, as a string. A missing field is an error, so a
     * save never blanks one.
     *
     * @param array  $editor
     * @param string $notice
     * @param mixed  $input
     * @param bool   $check_formats Email and phone fields must be valid.
     * @return array<string, string>|\WP_Error
     */
    private static function fields_of( array $editor, string $notice, $input, bool $check_formats = true ) {
        return self::check_fields( call_user_func( $editor['fields'], $notice ), $input, $check_formats );
    }

    /**
     * Every field in `$fields`, as a string, checked against its declared rules.
     *
     * @param array[] $fields        key, label, type, required, max.
     * @param mixed   $input
     * @param bool    $check_formats Email and phone fields must be valid.
     * @return array<string, string>|\WP_Error
     */
    public static function check_fields( array $fields, $input, bool $check_formats = true ) {
        $input = is_array( $input ) ? $input : [];
        $out   = [];
        foreach ( $fields as $field ) {
            $key   = $field['key'];
            $value = $input[ $key ] ?? null;
            if ( ! is_string( $value ) ) {
                /* translators: %s: field name, e.g. subject */
                return new \WP_Error( 'bookster_invalid_field', sprintf( __( 'Missing field: %s.', 'bookster' ), $key ), [ 'status' => 400 ] );
            }
            if ( $check_formats && 'email' === ( $field['type'] ?? '' ) && ! is_email( $value ) ) {
                /* translators: %s: field label, e.g. Recipient */
                return new \WP_Error( 'bookster_invalid_email', sprintf( __( '%s: enter a valid email address.', 'bookster' ), $field['label'] ), [ 'status' => 400 ] );
            }
            if ( $check_formats && ! empty( $field['required'] ) && '' === trim( $value ) ) {
                /* translators: %s: field label, e.g. Subject */
                return new \WP_Error( 'bookster_required_field', sprintf( __( '%s: enter a value.', 'bookster' ), $field['label'] ), [ 'status' => 400 ] );
            }
            if ( $check_formats && isset( $field['max'] ) && mb_strlen( $value ) > (int) $field['max'] ) {
                /* translators: 1: field label, 2: most characters allowed */
                return new \WP_Error( 'bookster_field_too_long', sprintf( __( '%1$s: %2$d characters at most.', 'bookster' ), $field['label'], (int) $field['max'] ), [ 'status' => 400 ] );
            }
            $out[ $key ] = $value;
        }//end foreach
        return $out;
    }
}
