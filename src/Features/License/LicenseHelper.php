<?php

namespace Bookster\Features\License;

use Bookster\Features\Constants\AddonData;

/**
 * License Helper
 */
class LicenseHelper {

    /** @var string */
    public const LICENSE_KEY_OPTION_NAME = 'bookster_license_key';

    /** @var string */
    public const LICENSE_STATUS_OPTION_NAME = 'bookster_license_status';

    /** @var string */
    public const STORE_URL = 'https://wpbookster.com/';

    /** @var int */
    public const ALL_ACCESS_ITEM_ID = 15487;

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
     * Get the license info.
     *
     * @return array
     */
    public static function get_license_info(): array {
        $license_key = get_option( self::LICENSE_KEY_OPTION_NAME );

        if ( empty( $license_key ) ) {
            return [
                'masked_license_key' => null,
                'status'             => null,
                'expiry_date'        => null,
            ];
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

        if ( $expiry_timestamp && 'active' !== $status ) {
            $status = time() > $expiry_timestamp ? 'expired' : $status;
        }

        if ( ! empty( $license_key ) && empty( $status ) ) {
            $status = 'active';
        }

        if ( str_contains( $status, 'invalid' ) ) {
            $status = 'invalid';
        }

        return [
            'masked_license_key' => self::mask_license_key( $license_key ),
            'status'             => $status ?? 'deactivated',
            'expiry_date'        => $expiry_date,
        ];
    }
}
