<?php
namespace Bookster\Features\License;

use Bookster\Features\Constants\AddonData;
use Bookster\Features\Gates\Entitlements;
use Bookster\Services\InAppNotificationService;

/**
 * License Helper
 */
class LicenseHelper {

    public const LICENSE_KEY_OPTION_NAME    = 'bookster_license_key';
    public const LICENSE_STATUS_OPTION_NAME = 'bookster_license_status';
    public const ADDON_LICENSES_OPTION_NAME = 'bookster_addon_licenses';

    public const STORE_URL            = 'https://wpbookster.com/';
    public const ALL_ACCESS_ITEM_ID   = 15487;
    public const ALL_ACCESS_ITEM_NAME = 'All Access License';
    public const PRO_CORE_ITEM_ID     = 14772;
    public const PRO_CORE_ITEM_NAME   = 'Bookster Pro';

    /** Display statuses that keep paid features: the store said valid or expired (LicenseRule). */
    public const FEATURE_STATUSES = [ 'active', 'expired' ];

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
        if ( 'bookster-pro' === $slug ) {
            return self::PRO_CORE_ITEM_ID;
        }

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
        if ( self::PRO_CORE_ITEM_ID === $edd_item_id ) {
            return self::PRO_CORE_ITEM_NAME;
        }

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
        $license_status = is_array( $license_status ) ? $license_status : [];

        return [
            'masked_license_key' => self::mask_license_key( $license_key ),
            'status'             => self::display_status( self::stored_word( $license_status['status'] ?? null, true ) ),
            'expiry_date'        => self::display_expiry( $license_status['expires'] ?? null ),
        ];
    }

    /**
     * The store's word as the admin shows it. The expiry date plays no part: only the store says
     * `expired`, and a key it calls deactivated stays deactivated after its date.
     *
     * @param mixed $store_status Stored `license` answer from the store.
     * @return 'active'|'expired'|'deactivated'|'disabled'|'invalid'
     */
    public static function display_status( $store_status ): string {
        switch ( $store_status ) {
            case LicenseRule::VALID:
                return 'active';
            case LicenseRule::EXPIRED:
                return 'expired';
            case 'site_inactive':
            case 'inactive':
            case 'deactivated':
                return 'deactivated';
            case 'disabled':
            case 'revoked':
                return 'disabled';
            default:
                return 'invalid';
        }
    }

    /**
     * A key saved with no status is a row the old daily check left after a failed request; it read
     * as active before, and keeps that until the next check stores a real answer.
     *
     * @param mixed $status  Stored status.
     * @param bool  $has_key A key is stored with it.
     * @return mixed
     */
    private static function stored_word( $status, bool $has_key ) {
        return null === $status && $has_key ? LicenseRule::VALID : $status;
    }

    /**
     * Paid features run for this formatted license.
     *
     * @param array|null $license From get_all_access_license() or get_addon_license().
     */
    public static function has_features( $license ): bool {
        return in_array( $license['status'] ?? null, self::FEATURE_STATUSES, true );
    }

    /**
     * `Y-m-d`, `lifetime`, or null when the store sent no readable date.
     *
     * @param mixed $expires Stored `expires` answer from the store.
     */
    public static function display_expiry( $expires ): ?string {
        if ( 'lifetime' === $expires ) {
            return 'lifetime';
        }
        $timestamp = is_string( $expires ) && '' !== $expires ? strtotime( $expires ) : false;
        return false === $timestamp ? null : gmdate( 'Y-m-d', $timestamp );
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

        return [
            'masked_license_key' => $license_key ? self::mask_license_key( $license_key ) : null,
            'status'             => self::display_status( self::stored_word( $license_data['status'] ?? null, ! empty( $license_key ) ) ),
            'expiry_date'        => self::display_expiry( $license_data['expires'] ?? null ),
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
        $addon_licenses = self::get_addon_licenses();
        self::add_timestamp( $license_data, $addon_licenses[ $edd_item_id ] ?? null );

        $addon_licenses[ $edd_item_id ] = $license_data;
        return update_option( self::ADDON_LICENSES_OPTION_NAME, $addon_licenses );
    }

    /**
     * Store license data for all access.
     *
     * @param array $license_status
     * @return bool
     */
    public static function store_all_access_license( $license_status ) {
        $old_license_status = get_option( self::LICENSE_STATUS_OPTION_NAME, null );
        self::add_timestamp( $license_status, $old_license_status );

        return update_option(
            self::LICENSE_STATUS_OPTION_NAME,
            array_merge(
                $old_license_status ?? [],
                $license_status
            )
        );
    }


    /**
     * Add a timestamp to the license data if the status has changed.
     *
     * @param array      $new_ls New license status data.
     * @param array|null $old_ls Old license status data.
     */
    private static function add_timestamp( &$new_ls, $old_ls ) {
        if ( $old_ls === null || $old_ls['status'] !== $new_ls['status'] ) {
            InAppNotificationService::reset_system_notice_for_all_admins( 'license' );
            $new_ls['updated_at'] = time();
        }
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
     * Get raw license key for a specific addon (not masked).
     *
     * @param int $edd_item_id
     * @return string|null
     */
    public static function get_raw_addon_license_key( $edd_item_id ): ?string {
        $addon_licenses = self::get_addon_licenses();
        return $addon_licenses[ $edd_item_id ]['license_key'] ?? null;
    }

    /**
     * An add-on's own key while the store last called it valid (or never said otherwise); null makes
     * installs and updates fall back to the All Access key.
     *
     * @param int $edd_item_id
     * @return string|null
     */
    public static function get_usable_addon_license_key( $edd_item_id ): ?string {
        $entry = self::get_addon_licenses()[ $edd_item_id ] ?? null;
        if ( ! is_array( $entry ) || 'valid' !== ( $entry['status'] ?? 'valid' ) ) {
            return null;
        }
        return $entry['license_key'] ?? null;
    }

    /**
     * Drops add-on entries the store doesn't call valid: an active All Access key covers every add-on.
     */
    public static function remove_unusable_addon_licenses(): void {
        $addon_licenses = self::get_addon_licenses();
        $usable         = array_filter( $addon_licenses, fn( $entry ) => 'valid' === ( $entry['status'] ?? 'valid' ) );
        if ( count( $usable ) !== count( $addon_licenses ) ) {
            update_option( self::ADDON_LICENSES_OPTION_NAME, $usable );
        }
    }

    /**
     * Get the license info (both all-access and per-addon).
     *
     * @return array
     */
    public static function get_license_info(): array {
        $raw_addon_licenses       = self::get_addon_licenses();
        $formatted_addon_licenses = [ -1 => null ];

        // Format each addon license
        foreach ( $raw_addon_licenses as $edd_item_id => $license_data ) {
            $formatted_addon_licenses[ $edd_item_id ] = self::get_addon_license( $edd_item_id );
        }

        return [
            'all_access'     => self::get_all_access_license(),
            'bookster_pro'   => self::get_addon_license( self::PRO_CORE_ITEM_ID ),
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
        $all_access         = $license_info['all_access'];
        $all_access_valid   = self::has_features( $all_access );
        $bookster_pro       = $license_info['bookster_pro'];
        $bookster_pro_valid = self::has_features( $bookster_pro );

        $addon_licenses = [ -1 => null ];
        foreach ( $license_info['addon_licenses'] as $edd_item_id => $single_addon_license ) {
            $single_addon_valid             = self::has_features( $single_addon_license );
            $addon_licenses[ $edd_item_id ] = [ 'status' => $single_addon_valid ? 'valid' : 'invalid' ];
        }

        return [
            'all_access'     => [ 'status' => $all_access_valid ? 'valid' : 'invalid' ],
            'bookster_pro'   => [ 'status' => $bookster_pro_valid ? 'valid' : 'invalid' ],
            'addon_licenses' => $addon_licenses,
        ];
    }

    /**
     * @return 'AllAccess'|'Pro'|'Free'
     */
    public static function get_license_plan() {
        if ( self::has_features( self::get_all_access_license() ) ) {
            return Entitlements::PLAN_ALL_ACCESS;
        }
        if ( self::has_features( self::get_addon_license( self::PRO_CORE_ITEM_ID ) ) ) {
            return Entitlements::PLAN_PRO;
        }
        return Entitlements::PLAN_FREE;
    }

    /**
     * Check if an addon can run. Returns true for both active and expired licenses.
     *
     * @param int $edd_item_id
     * @return bool
     */
    public static function is_license_valid( $edd_item_id ) {
        return self::has_features( self::get_all_access_license() ) || self::has_features( self::get_addon_license( $edd_item_id ) );
    }
}
