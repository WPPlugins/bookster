<?php

namespace Bookster\Features\License;

use Bookster\Features\Constants\AddonData;

/**
 * License Helper
 */
class LicenseHelper {

    // TODO: Shelby - Remove
    const IS_LOCAL = false;

    /** @var string */
    public const LICENSE_KEY_OPTION_NAME = 'bookster_license_key';

    /** @var string */
    public const LICENSE_STATUS_OPTION_NAME = 'bookster_license_status';

    /** @var string */
    public const ADDON_LICENSES_OPTION_NAME = 'bookster_addon_licenses';

    /** @var string */
    public const STORE_URL = self::IS_LOCAL ? 'http://host.docker.internal:10003/' : 'https://wpbookster.com/';

    /** @var int */
    public const ALL_ACCESS_ITEM_ID = self::IS_LOCAL ? 12 : 15487;

    /** @var string */
    public const ALL_ACCESS_ITEM_NAME = 'All Access License';

    /**
     * Mask the license key
     *
     * @param string $license_key
     * @return string
     */
    public static function mask_license_key( $license_key ) {
        $license_key_no_underscore = str_replace( '_', '', $license_key );
        $visible_length            = strlen( $license_key_no_underscore );
        $unmasked_length           = (int) ceil( $visible_length / 3 );

        $masked         = '';
        $unmasked_count = 0;

        $original_length = strlen( $license_key );
        for ( $i = 0; $i < $original_length; $i++ ) {
            $char = $license_key[ $i ];
            if ( '_' === $char ) {
                $masked .= '_';
            } elseif ( $unmasked_count < $unmasked_length ) {
                $masked .= $char;
                ++$unmasked_count;
            } else {
                $masked .= '*';
            }
        }

        return $masked;
    }

    public static function get_edd_item_id_from_slug( $slug ) {
        $supported_addons = AddonData::SUPPORTED_ADDONS;

        foreach ( $supported_addons as $addon ) {
            if ( $addon['slug'] === $slug ) {
                return $addon['eddItemId'] ?? null;
            }
        }

        return null;
    }

    /**
     * Get addon name from EDD item ID.
     *
     * @param int $edd_item_id The EDD item ID.
     * @return string|null The addon title, or null if not found.
     */
    public static function get_addon_name_from_edd_item_id( $edd_item_id ) {
        $supported_addons = AddonData::SUPPORTED_ADDONS;

        foreach ( $supported_addons as $addon ) {
            if ( isset( $addon['eddItemId'] ) && $addon['eddItemId'] === $edd_item_id ) {
                return $addon['title'] ?? null;
            }
        }

        return null;
    }

    /**
     * Get all-access license info.
     *
     * @return array|null
     */
    public static function get_all_access_license() {
        $license_key = get_option( self::LICENSE_KEY_OPTION_NAME );

        if ( empty( $license_key ) ) {
            return null;
        }

        $license_status = get_option( self::LICENSE_STATUS_OPTION_NAME );
        $status         = $license_status['status'] ?? null;
        $expiry_date    = null;

        if ( ! empty( $license_status ) ) {
            $expiry_timestamp = strtotime( $license_status['expires'] ?? '' );
            $expiry_date      = gmdate( 'Y-m-d', $expiry_timestamp );
        }

        // Narrowing down the statuses
        if ( 'valid' === $status ) {
            $status = 'active';
        } elseif ( 'site_inactive' === $status ) {
            $status = 'deactivated';
        }

        if ( isset( $expiry_timestamp ) && 'active' !== $status ) {
            $status = time() > $expiry_timestamp ? 'expired' : $status;
        }

        if ( ! empty( $license_key ) && empty( $status ) ) {
            $status = 'active';
        }

        if ( str_contains( (string) $status, 'invalid' ) ) {
            $status = 'invalid';
        }

        return [
            'masked_license_key' => self::mask_license_key( $license_key ),
            'status'             => $status ?? 'deactivated',
            'expiry_date'        => $expiry_date,
        ];
    }

    /**
     * Get all addon licenses.
     *
     * @return array Keyed by eddItemId
     */
    public static function get_addon_licenses(): array {
        $addon_licenses = get_option( self::ADDON_LICENSES_OPTION_NAME, [] );
        return is_array( $addon_licenses ) ? $addon_licenses : [];
    }

    /**
     * Get license info for a specific addon by EDD item ID.
     *
     * @param int $edd_item_id
     * @return array|null
     */
    public static function get_addon_license( $edd_item_id ) {
        $addon_licenses = self::get_addon_licenses();
        $license_data   = $addon_licenses[ $edd_item_id ] ?? null;

        if ( ! $license_data ) {
            return null;
        }

        $license_key = $license_data['license_key'] ?? null;
        $status      = $license_data['status'] ?? null;
        $expiry_date = null;

        if ( isset( $license_data['expires'] ) ) {
            $expiry_timestamp = strtotime( $license_data['expires'] );
            $expiry_date      = gmdate( 'Y-m-d', $expiry_timestamp );
        }

        // Narrowing down the statuses
        if ( 'valid' === $status ) {
            $status = 'active';
        } elseif ( 'site_inactive' === $status ) {
            $status = 'deactivated';
        }

        if ( isset( $expiry_timestamp ) && 'active' !== $status ) {
            $status = time() > $expiry_timestamp ? 'expired' : $status;
        }

        if ( ! empty( $license_key ) && empty( $status ) ) {
            $status = 'active';
        }

        if ( str_contains( (string) $status, 'invalid' ) ) {
            $status = 'invalid';
        }

        return [
            'masked_license_key' => $license_key ? self::mask_license_key( $license_key ) : null,
            'status'             => $status ?? 'deactivated',
            'expiry_date'        => $expiry_date,
        ];
    }

    /**
     * Store license data for a specific addon.
     *
     * @param int   $edd_item_id
     * @param array $license_data
     * @return bool
     */
    public static function store_addon_license( $edd_item_id, $license_data ) {
        $addon_licenses                 = self::get_addon_licenses();
        $addon_licenses[ $edd_item_id ] = $license_data;
        return update_option( self::ADDON_LICENSES_OPTION_NAME, $addon_licenses );
    }

    /**
     * Remove license for a specific addon.
     *
     * @param int $edd_item_id
     * @return bool
     */
    public static function remove_addon_license( $edd_item_id ) {
        $addon_licenses = self::get_addon_licenses();
        unset( $addon_licenses[ $edd_item_id ] );
        return update_option( self::ADDON_LICENSES_OPTION_NAME, $addon_licenses );
    }

    /**
     * Get the license info (both all-access and per-addon).
     *
     * @return array
     */
    public static function get_license_info(): array {
        $raw_addon_licenses       = self::get_addon_licenses();
        $formatted_addon_licenses = [];

        // Format each addon license
        foreach ( $raw_addon_licenses as $edd_item_id => $license_data ) {
            $formatted_addon_licenses[ $edd_item_id ] = self::get_addon_license( $edd_item_id );
        }

        return [
            'all_access'     => self::get_all_access_license(),
            'addon_licenses' => $formatted_addon_licenses,
        ];
    }

    /**
     * Get the public license info (hide license key and expiry date for frontend).
     *
     * @param array $license_info
     * @return array
     */
    public static function get_public_license_info( $license_info ) {
        $all_access        = $license_info['all_access'];
        $all_access_active = null !== $all_access && isset( $all_access['status'] ) && 'active' === $all_access['status'];

        $addon_licenses = array_map(
            function ( $single_addon_license ) {
                $single_addon_active = null !== $single_addon_license && isset( $single_addon_license['status'] ) && 'active' === $single_addon_license['status'];
                return [ 'status' => $single_addon_active ? 'active' : 'inactive' ];
            },
            $license_info['addon_licenses']
        );

        return [
            'all_access'     => [ 'status' => $all_access_active ? 'active' : 'inactive' ],
            'addon_licenses' => $addon_licenses,
        ];
    }
    /**
     * Check if an addon can run. Returns true for both active and expired licenses.
     *
     * @param int $edd_item_id
     * @return bool
     */
    public static function is_license_valid( $edd_item_id ) {
        $license_info = self::get_license_info();

        $all_access_status = $license_info['all_access']['status'] ?? null;
        if ( in_array( $all_access_status, [ 'active', 'expired' ], true ) ) {
            return true;
        }

        $addon_status = $license_info['addon_licenses'][ $edd_item_id ]['status'] ?? null;
        if ( in_array( $addon_status, [ 'active', 'expired' ], true ) ) {
            return true;
        }

        return false;
    }
}
