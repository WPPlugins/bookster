<?php
namespace Bookster\Controllers;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Auth\RestAuth;
use Bookster\Services\AddonsService;
use Bookster\Features\License\LicenseHelper;

/**
 * AddonsControllser
 *
 * @method static AddonsController get_instance()
 */
class AddonsController extends BaseRestController {
    use SingletonTrait;

    /** @var AddonsService */
    protected $addons_service;

    protected function __construct() {
        $this->addons_service = AddonsService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        register_rest_route(
            self::REST_NAMESPACE,
            '/addons/directory',
            [
                [
                    'methods'             => 'GET',
                    'callback'            => [ $this, 'exec_get_directory' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/addons/(?P<slug>[a-z-]+)/used-by',
            [
                [
                    'methods'             => 'GET',
                    'callback'            => [ $this, 'exec_get_used_by' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/addons/(?P<slug>[a-z-]+)/enabled',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_set_enabled' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                    'args'                => [
                        'enabled' => [
                            'type'     => 'boolean',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/addon/activate',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_activate_addon' ],
                    'permission_callback' => function () {
                        return current_user_can( 'activate_plugins' );
                    },
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/addon/deactivate',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_deactivate_addon' ],
                    'permission_callback' => function () {
                        return current_user_can( 'activate_plugins' );
                    },
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/addon/install',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_install_addon' ],
                    'permission_callback' => function () {
                        return current_user_can( 'install_plugins' );
                    },
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/addon/update',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_update_addon' ],
                    'permission_callback' => function () {
                        return current_user_can( 'update_plugins' );
                    },
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/license/activate',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_activate_license' ],
                    'permission_callback' => function () {
                        return current_user_can( 'manage_options' );
                    },
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/license/deactivate',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_deactivate_license' ],
                    'permission_callback' => function () {
                        return current_user_can( 'manage_options' );
                    },
                ],
            ]
        );
    }

    public function activate_addon( $request ) {
        $arg = $request->get_json_params();

        $addon_slug  = $arg['slug'];
        $plugin_name = $addon_slug . '/' . $addon_slug . '.php';

        return $this->activate_plugin( $plugin_name );
    }

    public function deactivate_addon( $request ) {
        $arg = $request->get_json_params();

        $addon_slug  = $arg['slug'];
        $plugin_name = $addon_slug . '/' . $addon_slug . '.php';

        if ( ! function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . '/wp-admin/includes/plugin.php';
        }

        if ( ! is_plugin_active( $plugin_name ) ) {
            return;
        }

        return deactivate_plugins( $plugin_name );
    }

    public function install_addon( $request ) {
        $arg = $request->get_json_params();

        $addon_slug = $arg['slug'];
        $item_id    = LicenseHelper::get_edd_item_id_from_slug( $addon_slug );
        if ( isset( $item_id ) ) {
            $result = $this->addons_service->process_edd_plugin_installer( $item_id );
        } else {
            $result = $this->addons_service->process_plugin_installer( $addon_slug );
        }

        if ( true === $result ) {
            $plugin_name = $addon_slug . '/' . $addon_slug . '.php';
            return $this->activate_plugin( $plugin_name );
        }

        return $result;
    }

    public function update_addon( $request ) {
        $arg = $request->get_json_params();

        $addon_slug = $arg['slug'];
        $item_id    = LicenseHelper::get_edd_item_id_from_slug( $addon_slug );
        if ( isset( $item_id ) ) {
            return $this->addons_service->process_edd_plugin_updater( $addon_slug, $item_id );
        }
        return $this->addons_service->process_plugin_updater( $addon_slug );
    }

    public function activate_license( $request ) {
        $arg = $request->get_json_params();

        $license     = $arg['license'];
        $edd_item_id = isset( $arg['edd_item_id'] ) ? intval( $arg['edd_item_id'] ) : null;

        return $this->addons_service->activate_license( $license, $edd_item_id );
    }

    public function deactivate_license( $request ) {
        $arg = $request->get_json_params();

        $edd_item_id = isset( $arg['edd_item_id'] ) ? intval( $arg['edd_item_id'] ) : null;

        return $this->addons_service->deactivate_license( $edd_item_id );
    }


    private function activate_plugin( $plugin_name ) {
        if ( ! function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . '/wp-admin/includes/plugin.php';
        }

        if ( is_plugin_active( $plugin_name ) ) {
            return;
        }

        if ( $plugin_name === 'bookster-pro/bookster-pro.php' && is_plugin_active( 'bookster/bookster.php' ) ) {
            deactivate_plugins( 'bookster/bookster.php' );
        }

        return activate_plugin( $plugin_name );
    }

    public function exec_get_directory( $request ) {
        return $this->exec_read( fn() => $this->addons_service->get_directory(), $request );
    }

    public function exec_get_used_by( $request ) {
        return $this->exec_read( fn() => $this->addons_service->get_used_by( $request->get_param( 'slug' ) ), $request );
    }

    public function exec_set_enabled( $request ) {
        return $this->exec_write(
            fn() => $this->addons_service->set_enabled( (string) $request->get_param( 'slug' ), (bool) $request->get_param( 'enabled' ) ),
            $request
        );
    }

    public function exec_activate_addon( $request ) {
        return $this->exec_write( [ $this, 'activate_addon' ], $request );
    }

    public function exec_deactivate_addon( $request ) {
        return $this->exec_write( [ $this, 'deactivate_addon' ], $request );
    }

    public function exec_install_addon( $request ) {
        return $this->exec_write( [ $this, 'install_addon' ], $request );
    }

    public function exec_update_addon( $request ) {
        return $this->exec_write( [ $this, 'update_addon' ], $request );
    }

    public function exec_activate_license( $request ) {
        return $this->exec_write( [ $this, 'activate_license' ], $request );
    }

    public function exec_deactivate_license( $request ) {
        return $this->exec_write( [ $this, 'deactivate_license' ], $request );
    }
}
