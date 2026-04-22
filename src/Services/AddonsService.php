<?php
namespace Bookster\Services;

use Bookster\Features\Constants\AddonData;
use Bookster\Services\SettingsService;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Enums\AddonStatusEnum;
use Bookster\Features\License\LicenseHelper;

/**
 * Addons Service
 *
 * @method static AddonsService get_instance()
 */
class AddonsService extends BaseService {
    use SingletonTrait;

    const ADDON_VERSIONS_TRANSIENT = 'bookster_addon_versions';
    const ADDON_VERSIONS_TTL       = 12 * HOUR_IN_SECONDS;

    /** @var SettingsService */
    private $settings_service;

    private $addon_infos = null;

    protected function __construct() {
        $this->settings_service = SettingsService::get_instance();
    }

    public function get_addon_infos() {
        if ( null !== $this->addon_infos ) {
            return $this->addon_infos;
        }

        $addon_infos   = AddonData::SUPPORTED_ADDONS;
        $update_cache  = get_site_transient( 'update_plugins' );
        $version_cache = get_site_transient( self::ADDON_VERSIONS_TRANSIENT );
        if ( ! is_array( $version_cache ) ) {
            $version_cache = [];
        }

        foreach ( $addon_infos as &$addon ) {
            if ( AddonStatusEnum::COMING_SOON === $addon['releaseStatus'] ) {
                continue;
            }
            $plugin_file             = $addon['slug'] . '/' . $addon['slug'] . '.php';
            $addon['newVersion']     = $update_cache->response[ $plugin_file ]->new_version ?? null;
            $addon['currentVersion'] = $update_cache->checked[ $plugin_file ] ?? null;

            if ( null !== $addon['currentVersion'] ) {
                $version_cache[ $addon['slug'] ] = $addon['currentVersion'];
            } elseif ( isset( $version_cache[ $addon['slug'] ] ) ) {
                $addon['currentVersion'] = $version_cache[ $addon['slug'] ];
            }
        }
        unset( $addon );

        // Fetch versions for any addon still missing currentVersion.
        foreach ( $addon_infos as &$addon ) {
            if ( AddonStatusEnum::COMING_SOON === $addon['releaseStatus'] ) {
                continue;
            }
            if ( null !== $addon['currentVersion'] ) {
                continue;
            }

            $version = isset( $addon['eddItemId'] )
                ? $this->fetch_edd_version( $addon['eddItemId'] )
                : $this->fetch_wp_version( $addon['slug'] );

            if ( null !== $version ) {
                $addon['currentVersion']         = $version;
                $version_cache[ $addon['slug'] ] = $version;
            }
        }
        unset( $addon );

        set_site_transient( self::ADDON_VERSIONS_TRANSIENT, $version_cache, self::ADDON_VERSIONS_TTL );

        $installed_plugins = [];
        if ( function_exists( 'get_plugins' ) ) {
            $installed_plugins = get_plugins();
        }
        $addon_infos = array_map(
            function( $addon_info ) use ( $installed_plugins ) {
                $addon_info['link']          = $addon_info['link'] ?? null;
                $addon_info['installStatus'] = AddonStatusEnum::NOT_INSTALLED;

                $plugin_name = $addon_info['slug'] . '/' . $addon_info['slug'] . '.php';
                if ( array_key_exists( $plugin_name, $installed_plugins ) ) {
                    $addon_info['installStatus'] = AddonStatusEnum::INSTALLED;
                }

                return $addon_info;
            },
            $addon_infos
        );

        $addon_infos       = apply_filters( 'bookster_addon_infos', $addon_infos );
        $this->addon_infos = $addon_infos;
        return $this->addon_infos;
    }

    public function get_bookster_pro_info() {
        $info = [
            'installStatus'  => AddonStatusEnum::NOT_INSTALLED,
            'currentVersion' => null,
            'newVersion'     => null,
        ];

        $plugin_file       = 'bookster-pro/bookster-pro.php';
        $installed_plugins = [];
        if ( function_exists( 'get_plugins' ) ) {
            $installed_plugins = get_plugins();
        }
        if ( array_key_exists( $plugin_file, $installed_plugins ) ) {
            $info['installStatus'] = AddonStatusEnum::INSTALLED;
        }

        $is_pro_activated = \Bookster\Initialize::get_instance()->is_pro_activated;
        if ( $is_pro_activated ) {
            $info['installStatus']  = AddonStatusEnum::ACTIVATED;
            $info['currentVersion'] = BOOKSTER_VERSION;
        }

        $update_cache       = get_site_transient( 'update_plugins' );
        $info['newVersion'] = $update_cache->response[ $plugin_file ]->new_version ?? null;
        $info['eddItemId']  = LicenseHelper::PRO_CORE_ITEM_ID;

        return $info;
    }

    public function process_plugin_installer( $slug ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
        require_once ABSPATH . 'wp-admin/includes/class-plugin-upgrader.php';

        $api = plugins_api(
            'plugin_information',
            [
                'slug'   => $slug,
                'fields' => [
                    'short_description' => false,
                    'sections'          => false,
                    'requires'          => false,
                    'rating'            => false,
                    'ratings'           => false,
                    'downloaded'        => false,
                    'last_updated'      => false,
                    'added'             => false,
                    'tags'              => false,
                    'compatibility'     => false,
                    'homepage'          => false,
                    'donate_link'       => false,
                ],
            ]
        );

        // Initialize upgrader and attempt installation
        $upgrader = new \Plugin_Upgrader( new \WP_Ajax_Upgrader_Skin() );

        try {
            $result = $upgrader->install( $api->download_link );

            if ( is_wp_error( $result ) ) {

                return false;

            }
            return true;

        } catch ( \Exception $e ) {

            return false;
        }
    }

    public function process_plugin_updater( $slug ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
        require_once ABSPATH . 'wp-admin/includes/class-plugin-upgrader.php';

        $upgrader = new \Plugin_Upgrader( new \WP_Ajax_Upgrader_Skin() );

        try {
            $plugin_file = "$slug/$slug.php";

            $current = get_site_transient( 'update_plugins' );
            if ( ! isset( $current->response[ $plugin_file ] ) ) {
                delete_site_transient( 'update_plugins' );
                wp_update_plugins();
            }

            $result = $upgrader->upgrade( $plugin_file );

            if ( is_wp_error( $result ) ) {
                return false;
            }

            $activated = activate_plugin( $plugin_file );
            return true;

        } catch ( \Exception $e ) {
            return false;
        }//end try
    }

    /**
     * Activates the license key.
     *
     * @param string   $license The license key.
     * @param int|null $edd_item_id Optional. EDD item ID for addon-specific license.
     *
     * @return \WP_Error|string
     */
    public function activate_license( $license, $edd_item_id = null ) {
        if ( empty( $license ) ) {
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

        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
            if ( is_wp_error( $response ) ) {
                $message = $response->get_error_message();
            } else {
                $message = __( 'An error occurred, please try again.', 'bookster' );
            }
        } else {

            $license_data  = json_decode( wp_remote_retrieve_body( $response ) );
            $is_all_access = (bool) $license_data->is_all_access;

            if ( false === $license_data->success ) {
                switch ( $license_data->error ) {

                    case 'expired':
                        $message = sprintf(
                            /* translators: the license key expiration date */
                            __( 'Your license key expired on %s.', 'bookster' ),
                            date_i18n( get_option( 'date_format' ), strtotime( $license_data->expires, time() ) )
                        );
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
        }//end if

        if ( 'valid' === $license_data->license ) {
            $status_data = [
                'status'  => $license_data->license,
                'expires' => $license_data->expires,
            ];

            if ( $is_all_access ) {
                update_option( LicenseHelper::LICENSE_KEY_OPTION_NAME, $license );
                update_option( LicenseHelper::LICENSE_STATUS_OPTION_NAME, $status_data );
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

        if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
            return new \WP_Error( 'license_deactivation_failed', __( 'An error occurred, please try again.', 'bookster' ) );
        }

        $license_data = json_decode( wp_remote_retrieve_body( $response ) );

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

    /**
     * Checks if a license key is still valid.
     *
     * @return void
     */
    public function check_license() {
        // Check all-access license
        $license = get_option( LicenseHelper::LICENSE_KEY_OPTION_NAME, '' );

        if ( ! empty( $license ) ) {
            $this->check_single_license( $license, LicenseHelper::ALL_ACCESS_ITEM_ID, null );
        }

        // Check all addon-specific licenses
        $addon_licenses = LicenseHelper::get_addon_licenses();
        foreach ( $addon_licenses as $edd_item_id => $license_data ) {
            $addon_license_key = $license_data['license_key'] ?? null;
            if ( ! empty( $addon_license_key ) ) {
                $this->check_single_license( $addon_license_key, $edd_item_id, $edd_item_id );
            }
        }
    }

    /**
     * Check a single license key.
     *
     * @param string   $license License key to check.
     * @param int      $item_id EDD item ID.
     * @param int|null $edd_item_id EDD item ID for addon (null for all-access).
     * @return string Status message.
     */
    private function check_single_license( $license, $item_id, $edd_item_id = null ) {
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
            return 'Error checking license';
        }

        $license_data = json_decode( wp_remote_retrieve_body( $response ) );

        $is_all_access = (bool) $license_data->is_all_access;

        if ( $is_all_access || empty( $edd_item_id ) ) {
            // Update as all-access license
            $this->set_license_status(
                [
                    'status'  => $license_data->license,
                    'expires' => $license_data->expires,
                ]
            );
        } elseif ( $edd_item_id ) {
            // Update addon-specific license
            LicenseHelper::store_addon_license(
                $edd_item_id,
                [
                    'license_key' => $license,
                    'status'      => $license_data->license,
                    'expires'     => $license_data->expires,
                ]
            );
        } else {
            // Fallback: update all-access
            $this->set_license_status(
                [
                    'status'  => $license_data->license,
                    'expires' => $license_data->expires,
                ]
            );
        }//end if

        switch ( $license_data->license ) {
            case 'valid':
                return 'License is valid';
            case 'invalid':
                return 'License is invalid';
            case 'disabled':
                return 'License is disabled';
            case 'expired':
                return 'License is expired';
            case 'site_inactive':
                return 'License was removed from this site';
            default:
                return 'License status is unknown';
        }
    }

    public function process_edd_plugin_installer( $item_id, $license_key = null ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
        require_once ABSPATH . 'wp-admin/includes/class-plugin-upgrader.php';

        // Try provided key, then addon-specific license (raw key, not masked)
        if ( empty( $license_key ) ) {
            $license_key = LicenseHelper::get_raw_addon_license_key( $item_id );
        }

        // Fall back to all-access license
        if ( empty( $license_key ) ) {
            $license_key = get_option( LicenseHelper::LICENSE_KEY_OPTION_NAME, '' );
        }

        if ( empty( $license_key ) ) {
            return new \WP_Error( 'license_key_missing', __( 'License key is missing', 'bookster' ) );
        }

        $api_params = [
            'edd_action'  => 'get_version',
            'license'     => $license_key,
            'item_id'     => $item_id,
            'url'         => home_url(),
            'environment' => wp_get_environment_type() ?? 'production',
        ];

        $response = wp_remote_post(
            LicenseHelper::STORE_URL,
            [
                'timeout'   => 15,
                'sslverify' => false,
                'body'      => $api_params,
                'headers'   => [ 'Accept' => 'application/json' ],
            ]
        );
        if ( is_wp_error( $response ) ) {
            return new \WP_Error( 'api_error', $response->get_error_message() );
        }

        $response_data = json_decode( wp_remote_retrieve_body( $response ) );
        if ( ! $response_data || ! isset( $response_data->download_link ) ) {
            return new \WP_Error( 'invalid_response', __( 'Invalid response from server', 'bookster' ) );
        }

        try {
            $upgrader        = new \Plugin_Upgrader( new \WP_Ajax_Upgrader_Skin() );
            $filter_callback = function( $options ) {
                $options['abort_if_destination_exists'] = false;
                return $options;
            };
            add_filter( 'upgrader_package_options', $filter_callback );
            $result = $upgrader->install( $response_data->download_link );

            if ( empty( $result ) ) {
                $checking_result = $this->check_license();
                return new \WP_Error(
                    'plugin_installation_failed',
                    $checking_result ?? __( 'Plugin installation failed', 'bookster' )
                );
            }

            return true;
        } catch ( \Exception $e ) {
            return new \WP_Error(
                'plugin_installation_failed',
                $e->getMessage() ?? __( 'Plugin installation failed', 'bookster' )
            );
        } finally {
            remove_filter( 'upgrader_package_options', $filter_callback );
        }//end try
    }


    public function process_edd_plugin_updater( $slug, $item_id, $license_key = null ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
        require_once ABSPATH . 'wp-admin/includes/class-plugin-upgrader.php';

        // Try provided key, then addon-specific license (raw key, not masked)
        if ( empty( $license_key ) ) {
            $license_key = LicenseHelper::get_raw_addon_license_key( $item_id );
        }

        // Fall back to all-access license
        if ( empty( $license_key ) ) {
            $license_key = get_option( LicenseHelper::LICENSE_KEY_OPTION_NAME, '' );
        }

        if ( empty( $license_key ) ) {
            return new \WP_Error( 'license_key_missing', __( 'License key is missing', 'bookster' ) );
        }

        $api_params = [
            'edd_action'  => 'get_version',
            'license'     => $license_key,
            'item_id'     => $item_id,
            'url'         => home_url(),
            'environment' => wp_get_environment_type() ?? 'production',
        ];

        $response = wp_remote_post(
            LicenseHelper::STORE_URL,
            [
                'timeout'   => 15,
                'sslverify' => false,
                'body'      => $api_params,
                'headers'   => [ 'Accept' => 'application/json' ],
            ]
        );

        if ( is_wp_error( $response ) ) {
            return new \WP_Error( 'update_failed', __( 'Failed to check for updates', 'bookster' ) );
        }

        $license_data = json_decode( wp_remote_retrieve_body( $response ), false );

        if ( ! $license_data || ! isset( $license_data->download_link ) ) {
            $this->check_license();
            $error_message = $license_data->msg ?? __( 'Invalid response from update server', 'bookster' );
            return new \WP_Error( 'invalid_response', $error_message );
        }

        $plugin_file = "$slug/$slug.php";
        $was_active  = is_plugin_active( $plugin_file );

        try {
            $current = get_site_transient( 'update_plugins' );
            if ( ! isset( $current->response[ $plugin_file ] ) ) {
                delete_site_transient( 'update_plugins' );
                wp_update_plugins();
            }

            $upgrader = new \Plugin_Upgrader( new \WP_Ajax_Upgrader_Skin() );
            $result   = $upgrader->upgrade( $plugin_file );

            if ( empty( $result ) ) {
                $checking_result = $this->check_license();
                return new \WP_Error(
                    'plugin_update_failed',
                    $checking_result ?? __( 'Plugin installation failed', 'bookster' )
                );
            }

            if ( $was_active ) {
                activate_plugin( $plugin_file );
            }

            return true;
        } catch ( \Exception $e ) {
            return new \WP_Error( 'upgrade_exception', $e->getMessage() );
        }//end try
    }

    /**
     * Fetch the latest version for an EDD-licensed addon from the store API.
     *
     * @param int $edd_item_id
     * @return string|null
     */
    private function fetch_edd_version( $edd_item_id ) {

        $response = wp_remote_post(
            LicenseHelper::STORE_URL,
            [
                'timeout'   => 15,
                'sslverify' => false,
                'body'      => [
                    'edd_action'  => 'get_version',
                    'item_id'     => $edd_item_id,
                    'url'         => home_url(),
                    'environment' => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production',
                ],
                'headers'   => [ 'Accept' => 'application/json' ],
            ]
        );

        if ( is_wp_error( $response ) ) {
            return null;
        }

        $data = json_decode( wp_remote_retrieve_body( $response ) );
        return $data->new_version ?? null;
    }

    /**
     * Fetch the latest version for a WP-hosted addon via plugins_api.
     *
     * @param string $slug
     * @return string|null
     */
    private function fetch_wp_version( $slug ) {
        if ( ! function_exists( 'plugins_api' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
        }

        $api = plugins_api(
            'plugin_information',
            [
                'slug'   => $slug,
                'fields' => [
                    'short_description' => false,
                    'sections'          => false,
                    'requires'          => false,
                    'rating'            => false,
                    'ratings'           => false,
                    'downloaded'        => false,
                    'last_updated'      => false,
                    'added'             => false,
                    'tags'              => false,
                    'compatibility'     => false,
                    'homepage'          => false,
                    'donate_link'       => false,
                ],
            ]
        );

        if ( is_wp_error( $api ) || ! isset( $api->version ) ) {
            return null;
        }

        return $api->version;
    }

    private function set_license_status( $license_status ) {
        update_option(
            LicenseHelper::LICENSE_STATUS_OPTION_NAME,
            array_merge(
                get_option(
                    LicenseHelper::LICENSE_STATUS_OPTION_NAME,
                    [
                        'status'  => null,
                        'expires' => null,
                    ]
                ),
                $license_status
            )
        );
    }


    private function get_installed_plugins_slugs() {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        return array_unique( array_map( 'dirname', array_keys( get_plugins() ) ) );
    }
}
