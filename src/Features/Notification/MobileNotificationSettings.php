<?php
namespace Bookster\Features\Notification;

/**
 * Shape and validation of a user's mobile notification settings.
 *
 * Settings are per user, not per device, so every device logged into the account shares them.
 * Quiet hours are "HH:mm" in the site timezone, so all devices mute the same window. A window
 * may cross midnight (22:00 → 07:00); start and end must differ.
 * Each filter (locations, services, agents) has a mode: 'enabled' allows every record, including
 * ones created later; 'disabled' allows none; 'enabled_by_id' allows only the IDs in `enabled_ids`.
 * `enabled_ids` is empty unless the mode is 'enabled_by_id'.
 *
 * Framework-free so it can be unit tested without WordPress.
 */
class MobileNotificationSettings {

    public const FILTER_KEYS = [ 'locations', 'services', 'agents' ];

    public const FILTER_ENABLED       = 'enabled';
    public const FILTER_DISABLED      = 'disabled';
    public const FILTER_ENABLED_BY_ID = 'enabled_by_id';

    private const FILTER_MODES = [ self::FILTER_ENABLED, self::FILTER_DISABLED, self::FILTER_ENABLED_BY_ID ];

    private const TIME_PATTERN = '/^([01]\d|2[0-3]):[0-5]\d$/';

    /**
     * @return array{enabled: bool, quietHours: array{enabled: bool, start: string, end: string}, locations: array{enabled: string, enabled_ids: int[]}, services: array{enabled: string, enabled_ids: int[]}, agents: array{enabled: string, enabled_ids: int[]}}
     */
    public static function defaults() {
        $all = [
            'enabled'     => self::FILTER_ENABLED,
            'enabled_ids' => [],
        ];

        return [
            'enabled'    => true,
            'quietHours' => [
                'enabled' => false,
                'start'   => '22:00',
                'end'     => '07:00',
            ],
            'locations'  => $all,
            'services'   => $all,
            'agents'     => $all,
        ];
    }

    /**
     * Apply a validated input on top of the current settings. Only the keys it carries change.
     *
     * @param  mixed $current Stored settings, possibly incomplete or from an older shape.
     * @param  array $input   Input that passed {@see invalid_keys()}.
     * @return array Complete, valid settings.
     */
    public static function merge( $current, $input ) {
        $base      = self::normalize( $current );
        $candidate = array_merge( $base, $input );
        if ( isset( $input['quietHours'] ) && is_array( $input['quietHours'] ) ) {
            $candidate['quietHours'] = array_merge( $base['quietHours'], $input['quietHours'] );
        }

        return self::normalize( $candidate, $base );
    }

    /**
     * Keys of the input whose values are invalid, checked against the settings they would produce.
     *
     * @param  mixed $current Stored settings.
     * @param  mixed $input   Untrusted input.
     * @return string[] Empty when the input is valid. Unknown keys are ignored.
     */
    public static function invalid_keys( $current, $input ) {
        if ( ! is_array( $input ) ) {
            return [ 'body' ];
        }

        $invalid = [];
        if ( array_key_exists( 'enabled', $input ) && ! is_bool( $input['enabled'] ) ) {
            $invalid[] = 'enabled';
        }
        if ( array_key_exists( 'quietHours', $input ) && ! self::is_valid_quiet_hours( $input['quietHours'] ) ) {
            $invalid[] = 'quietHours';
        }
        foreach ( self::FILTER_KEYS as $key ) {
            if ( array_key_exists( $key, $input ) && null === self::sanitize_filter( $input[ $key ] ) ) {
                $invalid[] = $key;
            }
        }

        if ( empty( $invalid ) ) {
            $quiet = self::merge( $current, $input )['quietHours'];
            if ( $quiet['start'] === $quiet['end'] ) {
                $invalid[] = 'quietHours';
            }
        }

        return $invalid;
    }

    /**
     * Take each valid key from the stored settings, and the fallback's value for the rest.
     *
     * @param  mixed      $stored
     * @param  array|null $fallback Complete settings; defaults when null.
     * @return array Complete, valid settings.
     */
    public static function normalize( $stored, $fallback = null ) {
        $settings = null === $fallback ? self::defaults() : $fallback;
        if ( ! is_array( $stored ) ) {
            return $settings;
        }

        if ( isset( $stored['enabled'] ) && is_bool( $stored['enabled'] ) ) {
            $settings['enabled'] = $stored['enabled'];
        }
        if ( isset( $stored['quietHours'] ) && is_array( $stored['quietHours'] ) ) {
            $quiet = $stored['quietHours'];
            if ( isset( $quiet['enabled'] ) && is_bool( $quiet['enabled'] ) ) {
                $settings['quietHours']['enabled'] = $quiet['enabled'];
            }
            foreach ( [ 'start', 'end' ] as $key ) {
                if ( isset( $quiet[ $key ] ) && self::is_time( $quiet[ $key ] ) ) {
                    $settings['quietHours'][ $key ] = $quiet[ $key ];
                }
            }
        }
        foreach ( self::FILTER_KEYS as $key ) {
            if ( array_key_exists( $key, $stored ) ) {
                $filter = self::sanitize_filter( $stored[ $key ] );
                if ( null !== $filter ) {
                    $settings[ $key ] = $filter;
                }
            }
        }

        return $settings;
    }

    /**
     * @param  mixed $value
     * @return bool True when every quiet-hours key present has a valid value.
     */
    private static function is_valid_quiet_hours( $value ) {
        if ( ! is_array( $value ) ) {
            return false;
        }
        if ( array_key_exists( 'enabled', $value ) && ! is_bool( $value['enabled'] ) ) {
            return false;
        }
        foreach ( [ 'start', 'end' ] as $key ) {
            if ( array_key_exists( $key, $value ) && ! self::is_time( $value[ $key ] ) ) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param  mixed $value { enabled: mode, enabled_ids?: positive integer IDs }.
     * @return array{enabled: string, enabled_ids: int[]}|null Null when the mode, or any ID, is invalid.
     */
    private static function sanitize_filter( $value ) {
        if ( ! is_array( $value ) || ! isset( $value['enabled'] ) || ! in_array( $value['enabled'], self::FILTER_MODES, true ) ) {
            return null;
        }

        $raw_ids = $value['enabled_ids'] ?? [];
        if ( ! is_array( $raw_ids ) || array_values( $raw_ids ) !== $raw_ids ) {
            return null;
        }

        $ids = [];
        foreach ( $raw_ids as $id ) {
            $id = is_int( $id ) || is_string( $id ) ? filter_var( $id, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] ) : false;
            if ( false === $id ) {
                return null;
            }
            $ids[] = $id;
        }

        return [
            'enabled'     => $value['enabled'],
            'enabled_ids' => self::FILTER_ENABLED_BY_ID === $value['enabled'] ? array_values( array_unique( $ids ) ) : [],
        ];
    }

    /**
     * @param  mixed $value
     * @return bool True for a 24-hour "HH:mm" string.
     */
    private static function is_time( $value ) {
        return is_string( $value ) && 1 === preg_match( self::TIME_PATTERN, $value );
    }
}
