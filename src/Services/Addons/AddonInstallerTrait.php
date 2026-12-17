<?php
namespace Bookster\Services\Addons;

use Bookster\Features\License\LicenseHelper;
use YayExtra\License\License;

/**
 * Installs and updates add-ons from wordpress.org and the license store.
 */
trait AddonInstallerTrait {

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

    public function process_edd_plugin_installer( $item_id, $license_key = null ) {
        $bundled = $this->pro_bundled_error( $item_id );
        if ( $bundled ) {
            return $bundled;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
        require_once ABSPATH . 'wp-admin/includes/class-plugin-upgrader.php';

        // Try provided key, then the add-on's own key while it is valid (raw key, not masked)
        if ( empty( $license_key ) ) {
            $license_key = LicenseHelper::get_usable_addon_license_key( $item_id );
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

        $upgrader        = new \Plugin_Upgrader( new \WP_Ajax_Upgrader_Skin() );
        $filter_callback = function( $options ) {
            $options['abort_if_destination_exists'] = false;
            return $options;
        };
        add_filter( 'upgrader_package_options', $filter_callback );
        $result = $upgrader->install( $response_data->download_link );
        remove_filter( 'upgrader_package_options', $filter_callback );

        if ( $result !== true ) {

            $this->check_single_license( $license_key, $item_id );

            if ( is_wp_error( $result ) ) {
                return $result;
            }

            if ( is_wp_error( $upgrader->result ) ) {
                return $upgrader->result;
            }

            return new \WP_Error( 'api_error', __( 'Plugin installation failed', 'bookster' ) );
        }//end if

        return true;
    }

    public function process_edd_plugin_updater( $slug, $item_id, $license_key = null ) {
        $bundled = $this->pro_bundled_error( $item_id );
        if ( $bundled ) {
            return $bundled;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
        require_once ABSPATH . 'wp-admin/includes/class-plugin-upgrader.php';

        // Try provided key, then the add-on's own key while it is valid (raw key, not masked)
        if ( empty( $license_key ) ) {
            $license_key = LicenseHelper::get_usable_addon_license_key( $item_id );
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
            $this->check_single_license( $license_key, $item_id );
            $error_message = $license_data->msg ?? __( 'Invalid response from update server', 'bookster' );
            throw new \Exception( $error_message, 500 );
        }

        $plugin_file = "$slug/$slug.php";
        $was_active  = is_plugin_active( $plugin_file );
        $current     = get_site_transient( 'update_plugins' );
        if ( ! isset( $current->response[ $plugin_file ] ) ) {
            delete_site_transient( 'update_plugins' );
            wp_update_plugins();
        }

        $upgrader = new \Plugin_Upgrader( new \WP_Ajax_Upgrader_Skin() );
        $result   = $upgrader->upgrade( $plugin_file );

        if ( $result !== true ) {
            $this->check_single_license( $license_key, $item_id );

            if ( is_wp_error( $result ) ) {
                return $result;
            }

            if ( is_wp_error( $upgrader->result ) ) {
                return $upgrader->result;
            }

            return new \WP_Error( 'api_error', __( 'Plugin update failed', 'bookster' ) );
        }

        if ( $was_active ) {
            activate_plugin( $plugin_file );
        }

        return true;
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
}
