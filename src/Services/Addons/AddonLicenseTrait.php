<?php
namespace Bookster\Services\Addons;

use Bookster\Features\License\LicenseHelper;
use Bookster\Features\License\LicenseRule;
use YayExtra\License\License;

/**
 * Activates, deactivates and checks license keys.
 */
trait AddonLicenseTrait {

    /** Returned by check_single_license() when the store gave no answer. */
    private static $check_failed = 'Error checking license';

    /**
     * Activates the license key.
     *
     * @param string   $license The license key.
     * @param int|null $edd_item_id Optional. EDD item ID for addon-specific license.
     *
     * @return \WP_Error|string
     */
    public function activate_license( $license, $edd_item_id = null ) {
        // A pasted key often carries a tab or space, which the store reads as another key.
        $license = trim( (string) $license );
        if ( '' === $license ) {
            return new \WP_Error( 'invalid_argument', __( 'Invalid arguments', 'bookster' ) );
        }

        $item_id   = $edd_item_id ?? LicenseHelper::ALL_ACCESS_ITEM_ID;
        $item_name = $edd_item_id
            ? LicenseHelper::get_addon_name_from_edd_item_id( $edd_item_id )
            : LicenseHelper::ALL_ACCESS_ITEM_NAME;

        $api_params = [
            'edd_action'  => 'activate_license',
            'license'     => $license,
            'item_id'     => $item_id,
            'item_name'   => rawurlencode( $item_name ),
            'url'         => home_url(),
            'environment' => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production',
        ];

        $response = wp_remote_post(
            LicenseHelper::STORE_URL,
            [
                'timeout'   => 15,
                'sslverify' => false,
                'body'      => $api_params,
            ]
        );

        if ( is_wp_error( $response ) ) {
            return new \WP_Error( 'license_activation_failed', $response->get_error_message() );
        }

        $license_data = LicenseRule::answer( wp_remote_retrieve_response_code( $response ), wp_remote_retrieve_body( $response ) );
        if ( null === $license_data ) {
            return new \WP_Error( 'license_activation_failed', __( 'The license server could not be reached. Nothing was changed; please try again.', 'bookster' ) );
        }

        $is_all_access = ! empty( $license_data->is_all_access );
        $error         = $license_data->error ?? '';

        if ( false === ( $license_data->success ?? null ) && 'invalid_item_id' === $error && LicenseHelper::PRO_CORE_ITEM_ID === (int) $item_id ) {
            // An All Access key entered as a Pro key: the store answers for the item asked about only.
            return $this->activate_license( $license );
        }

        if ( false === ( $license_data->success ?? null ) ) {
            switch ( $error ) {

                case 'invalid_item_id':
                    $message = __( 'This license key is for a different product.', 'bookster' );
                    break;

                case 'expired':
                    $expired_on = LicenseHelper::display_expiry( $license_data->expires ?? null );
                    $message    = $expired_on && 'lifetime' !== $expired_on
                        ? sprintf(
                            /* translators: the license key expiration date */
                            __( 'Your license key expired on %s.', 'bookster' ),
                            date_i18n( get_option( 'date_format' ), strtotime( $expired_on ) )
                        )
                        : __( 'Your license key has expired.', 'bookster' );
                    break;

                case 'disabled':
                case 'revoked':
                    $message = __( 'Your license key has been disabled.', 'bookster' );
                    break;

                case 'missing':
                    $message = __( 'Invalid license.', 'bookster' );
                    break;

                case 'invalid':
                case 'site_inactive':
                    $message = __( 'Your license is not active for this URL.', 'bookster' );
                    break;

                case 'item_name_mismatch':
                    /* translators: the plugin name */
                    $message = sprintf( __( 'This appears to be an invalid license key for %s.', 'bookster' ), LicenseHelper::ALL_ACCESS_ITEM_NAME );
                    break;

                case 'no_activations_left':
                    $message = __( 'Your license key has reached its activation limit.', 'bookster' );
                    break;

                default:
                    $message = __( 'An error occurred, please try again.', 'bookster' );
                    break;
            }//end switch
        }//end if

        if ( 'valid' === $license_data->license ) {
            $status_data = [
                'status'  => $license_data->license,
                'expires' => $license_data->expires ?? null,
            ];

            if ( $is_all_access ) {
                update_option( LicenseHelper::LICENSE_KEY_OPTION_NAME, $license );
                update_option( LicenseHelper::LICENSE_STATUS_OPTION_NAME, $status_data );
                LicenseHelper::remove_unusable_addon_licenses();
            } elseif ( $edd_item_id ) {
                LicenseHelper::store_addon_license(
                    $edd_item_id,
                    [
                        'license_key' => $license,
                        ...$status_data,
                    ]
                );
            } else {
                update_option( LicenseHelper::LICENSE_KEY_OPTION_NAME, $license );
                update_option( LicenseHelper::LICENSE_STATUS_OPTION_NAME, $status_data );
            }
        }//end if

        if ( ! empty( $message ) ) {
            return new \WP_Error( 'license_activation_failed', $message );
        }

        return LicenseHelper::get_license_info();
    }

    /**
     * Deactivates the license key.
     *
     * @param int|null $edd_item_id Optional.
     * @return void
     */
    public function deactivate_license( $edd_item_id = null ) {
        $license = null;

        if ( $edd_item_id ) {
            $license = LicenseHelper::get_raw_addon_license_key( $edd_item_id );
        } else {
            $license = get_option( LicenseHelper::LICENSE_KEY_OPTION_NAME, null );
        }

        if ( empty( $license ) ) {
            return;
        }

        $item_id   = $edd_item_id ?? LicenseHelper::ALL_ACCESS_ITEM_ID;
        $item_name = $edd_item_id
            ? LicenseHelper::get_addon_name_from_edd_item_id( $edd_item_id )
            : LicenseHelper::ALL_ACCESS_ITEM_NAME;

        $api_params = [
            'edd_action'  => 'deactivate_license',
            'license'     => $license,
            'item_id'     => $item_id,
            'item_name'   => rawurlencode( $item_name ),
            'url'         => home_url(),
            'environment' => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production',
        ];

        $response = wp_remote_post(
            LicenseHelper::STORE_URL,
            [
                'timeout'   => 15,
                'sslverify' => false,
                'body'      => $api_params,
            ]
        );

        if ( is_wp_error( $response ) ) {
            return new \WP_Error( 'license_deactivation_failed', $response->get_error_message() );
        }

        $license_data = LicenseRule::answer( wp_remote_retrieve_response_code( $response ), wp_remote_retrieve_body( $response ) );
        if ( null === $license_data ) {
            return new \WP_Error( 'license_deactivation_failed', __( 'The license server could not be reached. Nothing was changed; please try again.', 'bookster' ) );
        }

        if ( isset( $license_data->item_id ) ) {
            if ( $edd_item_id ) {
                LicenseHelper::remove_addon_license( $edd_item_id );
            } else {
                delete_option( LicenseHelper::LICENSE_KEY_OPTION_NAME );
                delete_option( LicenseHelper::LICENSE_STATUS_OPTION_NAME );
            }
        }

        return LicenseHelper::get_license_info();
    }

    public function get_license_status() {
        $all_access_license = get_option( LicenseHelper::LICENSE_KEY_OPTION_NAME, '' );
        if ( ! empty( $all_access_license ) ) {
            $all_access = $this->check_single_license( $all_access_license, LicenseHelper::ALL_ACCESS_ITEM_ID );
            if ( self::$check_failed === $all_access ) {
                return $all_access;
            }
        }

        // Single keys too, whatever All Access says: updates send a single key first while it
        // reads valid, so its status must stay current.
        $addon_licenses         = LicenseHelper::get_addon_licenses();
        $checked_addon_licenses = [];
        foreach ( $addon_licenses as $edd_item_id => $license_data ) {
            $addon_license_key = $license_data['license_key'] ?? null;
            if ( ! empty( $addon_license_key ) ) {
                $checked_addon_licenses[ $edd_item_id ] = $this->check_single_license( $addon_license_key, $edd_item_id );
            }
        }
        return $checked_addon_licenses;
    }

    /**
     * Check a single license key.
     *
     * @param string $license License key to check.
     * @param int    $item_id EDD item ID.
     * @return string Status message.
     */
    private function check_single_license( $license, $item_id ) {
        $api_params = [
            'edd_action'  => 'check_license',
            'license'     => $license,
            'item_id'     => $item_id,
            'item_name'   => rawurlencode( LicenseHelper::ALL_ACCESS_ITEM_NAME ),
            'url'         => home_url(),
            'environment' => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production',
        ];

        $response = wp_remote_post(
            LicenseHelper::STORE_URL,
            [
                'timeout'   => 15,
                'sslverify' => false,
                'body'      => $api_params,
            ]
        );

        if ( is_wp_error( $response ) ) {
            return self::$check_failed;
        }

        // Keep the last real answer: a failed check must not turn a license on or off.
        $license_data = LicenseRule::answer( wp_remote_retrieve_response_code( $response ), wp_remote_retrieve_body( $response ) );
        if ( null === $license_data ) {
            return self::$check_failed;
        }

        $is_all_access = ! empty( $license_data->is_all_access );

        // An add-on entry holding some other All Access key must not overwrite the stored one's status.
        $stored_all_access = (string) get_option( LicenseHelper::LICENSE_KEY_OPTION_NAME, '' );
        if ( LicenseHelper::ALL_ACCESS_ITEM_ID === $item_id || ( $is_all_access && in_array( $stored_all_access, [ '', $license ], true ) ) ) {
            // Update as all-access license
            LicenseHelper::store_all_access_license(
                [
                    'status'  => $license_data->license,
                    'expires' => $license_data->expires ?? null,
                ]
            );
        } elseif ( in_array( $license_data->license, [ 'invalid', 'key_mismatch' ], true ) ) {
            // Not a key for this add-on (e.g. a stray paste): keeping it would only block installs and updates.
            LicenseHelper::remove_addon_license( $item_id );
        } else {
            // Update addon-specific license
            LicenseHelper::store_addon_license(
                $item_id,
                [
                    'license_key' => $license,
                    'status'      => $license_data->license,
                    'expires'     => $license_data->expires ?? null,
                ]
            );
        }//end if
        return $license_data->license;
    }

    /**
     * A build that already holds Pro's code (dev, or a staging build) must not fetch the released Pro:
     * BOOKSTER_FREE_MODE only hides that code, and a second copy would load older classes and hooks.
     *
     * @param int|string $item_id EDD item id.
     * @return \WP_Error|null
     */
    private function pro_bundled_error( $item_id ) {
        if ( (int) $item_id !== (int) LicenseHelper::PRO_CORE_ITEM_ID || ! class_exists( 'Bookster\Pro\InitializePro' ) ) {
            return null;
        }
        return new \WP_Error(
            'pro_bundled',
            __( 'This build already includes Pro. Turn off BOOKSTER_FREE_MODE to use it.', 'bookster' )
        );
    }
}
