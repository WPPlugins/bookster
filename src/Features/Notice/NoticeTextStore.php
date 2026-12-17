<?php
namespace Bookster\Features\Notice;

/**
 * Notice options hold only the text an admin edited: a subject, heading or message equal to its default
 * is left out, and the read merges the defaults back in the language of the request. A stored text is
 * one an admin wrote, and stays as written in every language.
 *
 * @parity none — server-only storage.
 */
final class NoticeTextStore {

    public const FIELDS = [ 'subject', 'heading', 'message' ];

    /** Option names whose saved defaults were already dropped. */
    public const MIGRATED_OPTION = 'bookster_notice_text_migrated';

    /**
     * Drops each text field equal to its default in any of the given sets.
     *
     * @param array   $notices      Key => fields (notice id => fields, or a reminder list's rows).
     * @param array[] $default_sets Each: key => default fields, one set per language.
     * @return array The notices left; a notice left with no fields is removed.
     */
    public static function edits_only( array $notices, array $default_sets ): array {
        foreach ( $notices as $key => $fields ) {
            if ( ! is_array( $fields ) ) {
                continue;
            }
            foreach ( self::FIELDS as $field ) {
                if ( ! isset( $fields[ $field ] ) || ! is_string( $fields[ $field ] ) ) {
                    continue;
                }
                foreach ( $default_sets as $defaults ) {
                    if ( isset( $defaults[ $key ][ $field ] ) && self::same( $fields[ $field ], (string) $defaults[ $key ][ $field ] ) ) {
                        unset( $fields[ $field ] );
                        break;
                    }
                }
            }
            if ( [] === $fields ) {
                unset( $notices[ $key ] );
            } else {
                $notices[ $key ] = $fields;
            }
        }//end foreach
        return $notices;
    }

    /**
     * Before 3.5 defaults wrote `#{appt_number}` where they now write `{booking_ref}`; both render the
     * booking's ref, so the old default counts as untouched too.
     *
     * @param string $saved
     * @param string $default
     */
    private static function same( string $saved, string $default ): bool {
        $saved   = str_replace( "\r\n", "\n", $saved );
        $default = str_replace( "\r\n", "\n", $default );
        return $saved === $default || $saved === str_replace( '{booking_ref}', '#{appt_number}', $default );
    }

    /**
     * Runs `$migrate` once per option, after its plugin's defaults can load.
     *
     * @param string   $option
     * @param callable $migrate fn(): void.
     */
    public static function migrate_once( string $option, callable $migrate ) {
        $done = (array) get_option( self::MIGRATED_OPTION, [] );
        if ( in_array( $option, $done, true ) ) {
            return;
        }
        $migrate();
        $done   = (array) get_option( self::MIGRATED_OPTION, [] );
        $done[] = $option;
        update_option( self::MIGRATED_OPTION, array_values( array_unique( $done ) ), true );
    }

    /**
     * `$defaults` called in each language a saved default could have been written in: English, the
     * site's language, and each user's admin language, since a save took the saving admin's language.
     *
     * @param callable $defaults fn(): array, in the current language.
     * @return array[] One result per language.
     */
    public static function in_saved_languages( callable $defaults ): array {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $user_locales = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value <> ''", 'locale' ) );
        $locales      = array_unique( array_merge( [ 'en_US', get_locale() ], $user_locales ) );

        $sets = [ $defaults() ];
        foreach ( $locales as $locale ) {
            if ( ! switch_to_locale( $locale ) ) {
                continue;
            }
            try {
                $sets[] = $defaults();
            } finally {
                restore_previous_locale();
            }
        }
        return $sets;
    }
}
