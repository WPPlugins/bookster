<?php
namespace Bookster\Features\RecordPages;

use Bookster\Features\Constants\SettingsData;
use Bookster\Services\SettingsService;

/**
 * Checks the `<type>_page_slug` general settings before they are saved.
 */
class RecordPageSettings {

    /** Every type, add-on or not: a slug saved while its add-on is off must not collide once it is on. */
    const TYPES = [ 'agent', 'service', 'location' ];

    /**
     * @param mixed $general General settings as sent.
     * @return array|\WP_Error The settings with sanitized slugs.
     */
    public static function sanitize_slugs( $general ) {
        if ( ! is_array( $general ) ) {
            return new \WP_Error( 'invalid_general_settings', 'General settings must be an object.', [ 'status' => 400 ] );
        }
        $saved = array_replace( SettingsData::DEFAULT_GENERAL_SETTINGS, (array) get_option( SettingsService::CORE_SETTINGS_GENERAL_OPTION, [] ) );
        $slugs = [];
        foreach ( self::TYPES as $type ) {
            $key = $type . '_page_slug';
            if ( array_key_exists( $key, $general ) ) {
                $general[ $key ] = sanitize_title( (string) $general[ $key ] );
            }
            $slugs[ $type ] = $general[ $key ] ?? sanitize_title( (string) $saved[ $key ] );
        }

        $error = self::slug_error( $slugs );
        return null === $error ? $general : new \WP_Error( 'invalid_page_slug', $error, [ 'status' => 400 ] );
    }

    /**
     * Slugs are checked whether their page type is on or off, so turning one on never collides.
     *
     * @param array<string, string> $slugs Page type → sanitized slug.
     */
    public static function slug_error( array $slugs ): ?string {
        if ( in_array( '', $slugs, true ) ) {
            return __( 'Page slugs can\'t be empty.', 'bookster' );
        }
        if ( count( array_unique( $slugs ) ) < count( $slugs ) ) {
            return __( 'Each page type needs its own slug.', 'bookster' );
        }
        return null;
    }
}
