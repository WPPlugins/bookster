<?php
namespace Bookster\Features\Notice;

use Bookster\Models\BookingMetaModel;

/**
 * The language a customer booked in, kept on the booking, and the switch their notices are sent in.
 * Staff notices never switch: they stay in the site's language.
 *
 * @parity none — WordPress locale glue.
 */
final class CustomerLocale {

    /** Booking meta key, and the booking request's `bookingMetaInput` field. */
    public const META_KEY = 'customer_locale';

    /**
     * What a booking request may store: a locale installed on the site other than the site's own.
     * A request field named `lang` would switch Polylang's language for the whole REST request.
     *
     * @param mixed $sent The form's page locale.
     * @return string|null Null for none to store.
     */
    public static function to_store( $sent ): ?string {
        // The site's setting, not get_locale(): WPML has already switched the booking request to the page's language.
        $site = (string) get_option( 'WPLANG' );
        if ( $sent === ( '' === $site ? 'en_US' : $site ) ) {
            return null;
        }
        return self::installed( $sent ) ? $sent : null;
    }

    /**
     * @param mixed $locale
     */
    private static function installed( $locale ): bool {
        return is_string( $locale ) && in_array( $locale, array_merge( [ 'en_US' ], get_available_languages() ), true );
    }

    /**
     * @param array $delivery NoticeService delivery.
     * @return string|null The stored locale of a customer delivery's first booking, while the site still has it.
     */
    public static function of_delivery( array $delivery ): ?string {
        $booking_id = (int) ( $delivery['booking_ids'][0] ?? 0 );
        if ( SystemNotices::RECIPIENT_CUSTOMER !== ( $delivery['recipient'] ?? null ) || ! $booking_id ) {
            return null;
        }
        global $wpdb;
        $table = BookingMetaModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $raw    = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM $table WHERE booking_id = %d AND meta_key = %s", $booking_id, self::META_KEY ) );
        $locale = null === $raw ? null : json_decode( (string) $raw, true );
        return self::installed( $locale ) ? $locale : null;
    }

    /**
     * Runs `$send` in the delivery's customer language, and restores the language after, also on a throw.
     *
     * @param array    $delivery NoticeService delivery.
     * @param callable $send     fn(): mixed.
     * @return mixed What `$send` returns.
     */
    public static function during( array $delivery, callable $send ) {
        $locale = self::of_delivery( $delivery );
        if ( null === $locale ) {
            return $send();
        }
        $restore = self::switch_plugin_language( $locale );
        // Polylang reloads its string translations, edited notice text among them, on `change_locale`.
        $switched = switch_to_locale( $locale );
        try {
            return $send();
        } finally {
            if ( $switched ) {
                restore_previous_locale();
            }
            $restore();
        }
    }

    /**
     * Polylang's and WPML's own current language, which links and WPML's string translations follow.
     *
     * @param string $locale
     * @return callable fn(): void, which switches back.
     */
    private static function switch_plugin_language( string $locale ): callable {
        if ( function_exists( 'PLL' ) && isset( PLL()->model ) ) {
            $language = PLL()->model->get_language( $locale );
            if ( $language ) {
                $previous      = PLL()->curlang ?? null;
                PLL()->curlang = $language;
                return function () use ( $previous ) {
                    PLL()->curlang = $previous;
                };
            }
        }
        if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
            $code = null;
            foreach ( (array) apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => 0 ] ) as $language ) {
                if ( $locale === ( $language['default_locale'] ?? null ) ) {
                    $code = $language['code'] ?? null;
                    break;
                }
            }
            if ( is_string( $code ) ) {
                $previous = apply_filters( 'wpml_current_language', null ) ?? apply_filters( 'wpml_default_language', null );
                do_action( 'wpml_switch_language', $code );
                return function () use ( $previous ) {
                    do_action( 'wpml_switch_language', $previous );
                };
            }
        }
        return function () {
        };
    }
}
