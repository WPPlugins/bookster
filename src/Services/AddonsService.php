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

        $addon_infos  = AddonData::SUPPORTED_ADDONS;
        $update_cache = get_site_transient( 'update_plugins' );
        foreach ( $addon_infos as &$addon ) {
            if ( AddonStatusEnum::COMING_SOON === $addon['releaseStatus'] ) {
                continue;
            }
            $addon['newVersion']     = $update_cache->response[ $addon['slug'] . '/' . $addon['slug'] . '.php' ]->new_version ?? null;
            $addon['currentVersion'] = $update_cache->checked[ $addon['slug'] . '/' . $addon['slug'] . '.php' ] ?? $addon['currentVersion'];
        }

        $installed_plugins = [];
        if ( function_exists( 'get_plugins' ) ) {
            $installed_plugins = get_plugins();
        }
        $addon_infos = array_map(
            function( $addon_info ) use ( $installed_plugins ) {
                // Initialize the Addon Info
                $addon_info['link']          = null;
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
     * @param string $license The license key.
     *
     * @return \WP_Error|string
     */
    public function activate_license( $license ) {
        if ( empty( $license ) ) {
            return new \WP_Error( 'invalid_argument', __( 'Invalid arguments', 'bookster' ) );
        }

        $api_params = [
            'edd_action'  => 'activate_license',
            'license'     => $license,
            'item_id'     => LicenseHelper::ALL_ACCESS_ITEM_ID,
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

        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
            if ( is_wp_error( $response ) ) {
                $message = $response->get_error_message();
            } else {
                $message = __( 'An error occurred, please try again.', 'bookster' );
            }
        } else {

            $license_data = json_decode( wp_remote_retrieve_body( $response ) );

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
            update_option( LicenseHelper::LICENSE_KEY_OPTION_NAME, $license );
        }
        update_option(
            LicenseHelper::LICENSE_STATUS_OPTION_NAME,
            [
                'expires' => $license_data->expires,
            ]
        );

        if ( ! empty( $message ) ) {
            return new \WP_Error( 'license_activation_failed', $message );
        }

        return LicenseHelper::get_license_info();
    }

    /**
     * Deactivates the license key.
     * This will decrease the site count.
     *
     * @return void
     */
    public function deactivate_license() {
        $license = get_option( LicenseHelper::LICENSE_KEY_OPTION_NAME, null );

        if ( empty( $license ) ) {
            return;
        }

        $api_params = [
            'edd_action'  => 'deactivate_license',
            'license'     => $license,
            'item_id'     => LicenseHelper::ALL_ACCESS_ITEM_ID,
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
            return new \WP_Error( 'license_deactivation_failed', $response->get_error_message() );
        }

        if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
            return new \WP_Error( 'license_deactivation_failed', __( 'An error occurred, please try again.', 'bookster' ) );
        }

        $license_data = json_decode( wp_remote_retrieve_body( $response ) );

        if ( isset( $license_data->item_id ) ) {
            delete_option( LicenseHelper::LICENSE_KEY_OPTION_NAME );
            delete_option( LicenseHelper::LICENSE_STATUS_OPTION_NAME );
        }

        return LicenseHelper::get_license_info();
    }

    /**
     * Checks if a license key is still valid.
     * The updater does this for you, so this is only needed if you want
     * to do something custom.
     *
     * @return void
     */
    public function check_license() {

        $license = $license ?? get_option( LicenseHelper::LICENSE_KEY_OPTION_NAME, '' );

        if ( empty( $license ) ) {
            return;
        }

        $api_params = [
            'edd_action'  => 'check_license',
            'license'     => $license,
            'item_id'     => LicenseHelper::ALL_ACCESS_ITEM_ID,
            'item_name'   => rawurlencode( LicenseHelper::ALL_ACCESS_ITEM_NAME ),
            'url'         => home_url(),
            'environment' => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production',
        ];

        // Call the custom API.
        $response = wp_remote_post(
            LicenseHelper::STORE_URL,
            [
                'timeout'   => 15,
                'sslverify' => false,
                'body'      => $api_params,
            ]
        );

        if ( is_wp_error( $response ) ) {
            return false;
        }

        $license_data = json_decode( wp_remote_retrieve_body( $response ) );

        $this->set_license_status(
            [
                'status'  => $license_data->license,
                'expires' => $license_data->expires,
            ]
        );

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

    public function process_edd_plugin_installer( $item_id ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
        require_once ABSPATH . 'wp-admin/includes/class-plugin-upgrader.php';

        $license_key = get_option( LicenseHelper::LICENSE_KEY_OPTION_NAME, '' );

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


    public function process_edd_plugin_updater( $slug, $item_id ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
        require_once ABSPATH . 'wp-admin/includes/class-plugin-upgrader.php';

        $license_key = get_option( LicenseHelper::LICENSE_KEY_OPTION_NAME, '' );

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
