<?php
namespace Bookster\Controllers;

use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\SetupWizardService;
use Bookster\Services\SettingsService;
use Bookster\Services\CleanService;
use Bookster\Services\InAppNotificationService;

/**
 * Setup Wizard Controller
 *
 * @method static SetupWizardController get_instance()
 */
class SetupWizardController extends BaseRestController {
    use SingletonTrait;

    /** @var SetupWizardService */
    private $setup_wizard_service;
    /** @var SettingsService */
    private $settings_service;
    /** @var CleanService */
    private $clean_service;
    /** @var InAppNotificationService */
    private $notification_service;

    protected function __construct() {
        $this->setup_wizard_service = SetupWizardService::get_instance();
        $this->settings_service     = SettingsService::get_instance();
        $this->clean_service        = CleanService::get_instance();
        $this->notification_service = InAppNotificationService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        register_rest_route(
            self::REST_NAMESPACE,
            '/setup-wizard/welcome',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_setup_welcome' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/setup-wizard/clean-data',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_clean_data' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/setup-wizard/install-addons',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_install_addons' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/setup-wizard/setup-plugin',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_setup_plugin' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/setup-wizard/setup-theme',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_setup_theme' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/setup-wizard/setup-services',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_setup_services' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/setup-wizard/setup-agents',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_setup_agents' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/setup-wizard/setup-extras',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_setup_extras' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/setup-wizard/setup-locations',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_setup_locations' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/setup-wizard/setup-custom-fields',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_setup_custom_fields' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/setup-wizard/setup-coupons',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_setup_coupons' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/setup-wizard/setup-landing-page',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_setup_landing_page' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/setup-wizard/apply-customization',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_apply_customization' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/setup-wizard/complete',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_complete_wizard' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );
    }

    /**
     * Clean all previously imported data
     *
     * @param \WP_REST_Request $request
     */
    public function clean_data( \WP_REST_Request $request ) {
        $this->clean_service->clean_all_imported_data();

        return [
            'success' => true,
            'result'  => true,
        ];
    }

    /**
     * Install and activate addons
     *
     * @param \WP_REST_Request $request
     */
    public function install_addons( \WP_REST_Request $request ) {
        // Extend PHP timeout for addon installation (2 minutes)
        set_time_limit( 120 );

        $args            = $request->get_json_params();
        $selected_addons = $args['selectedAddons'] ?? [];

        if ( empty( $selected_addons ) ) {
            return [
                'success' => true,
                'result'  => [
                    'installed' => [],
                    'failed'    => [],
                ],
            ];
        }

        $result = $this->setup_wizard_service->install_and_activate_addons( $selected_addons );

        return [
            'success' => true,
            'result'  => $result,
        ];
    }

    /**
     * Install and activate a WordPress theme by slug
     *
     * @param \WP_REST_Request $request
     */
    public function setup_theme( \WP_REST_Request $request ) {
        set_time_limit( 120 );

        $args = $request->get_json_params();
        $slug = $args['themeSlug'] ?? '';

        if ( empty( $slug ) ) {
            return [
                'success' => false,
                'error'   => 'Theme slug is required',
            ];
        }

        $result = $this->setup_wizard_service->install_theme( $slug );

        return [
            'success' => true,
            'result'  => $result,
        ];
    }

    /**
     * Setup services from template JSON
     *
     * @param \WP_REST_Request $request
     */
    public function setup_services( \WP_REST_Request $request ) {
        $args        = $request->get_json_params();
        $template_id = $args['templateId'] ?? '';

        if ( empty( $template_id ) ) {
            return [
                'success' => false,
                'error'   => 'Template ID is required',
            ];
        }

        $result = $this->setup_wizard_service->import_services( $template_id );

        return [
            'success' => true,
            'result'  => $result,
        ];
    }

    /**
     * Setup agents from template JSON
     *
     * @param \WP_REST_Request $request
     */
    public function setup_agents( \WP_REST_Request $request ) {
        $args        = $request->get_json_params();
        $template_id = $args['templateId'] ?? '';

        if ( empty( $template_id ) ) {
            return [
                'success' => false,
                'error'   => 'Template ID is required',
            ];
        }

        $result = $this->setup_wizard_service->import_agents( $template_id );

        return [
            'success' => true,
            'result'  => $result,
        ];
    }

    /**
     * Setup extras from template JSON
     *
     * @param \WP_REST_Request $request
     */
    public function setup_extras( \WP_REST_Request $request ) {
        $args        = $request->get_json_params();
        $template_id = $args['templateId'] ?? '';

        if ( empty( $template_id ) ) {
            return [
                'success' => false,
                'error'   => 'Template ID is required',
            ];
        }

        $result = $this->setup_wizard_service->import_extras( $template_id );

        return [
            'success' => true,
            'result'  => $result,
        ];
    }

    /**
     * Setup locations from template JSON
     *
     * @param \WP_REST_Request $request
     */
    public function setup_locations( \WP_REST_Request $request ) {
        $args        = $request->get_json_params();
        $template_id = $args['templateId'] ?? '';

        if ( empty( $template_id ) ) {
            return [
                'success' => false,
                'error'   => 'Template ID is required',
            ];
        }

        $result = $this->setup_wizard_service->import_locations( $template_id );

        return [
            'success' => true,
            'result'  => $result,
        ];
    }

    /**
     * Setup custom fields from template JSON
     *
     * @param \WP_REST_Request $request
     */
    public function setup_custom_fields( \WP_REST_Request $request ) {
        $args        = $request->get_json_params();
        $template_id = $args['templateId'] ?? '';

        if ( empty( $template_id ) ) {
            return [
                'success' => false,
                'error'   => 'Template ID is required',
            ];
        }

        $result = $this->setup_wizard_service->import_custom_fields( $template_id );

        return [
            'success' => true,
            'result'  => $result,
        ];
    }

    /**
     * Setup coupons from template JSON
     *
     * @param \WP_REST_Request $request
     */
    public function setup_coupons( \WP_REST_Request $request ) {
        $args        = $request->get_json_params();
        $template_id = $args['templateId'] ?? '';

        if ( empty( $template_id ) ) {
            return [
                'success' => false,
                'error'   => 'Template ID is required',
            ];
        }

        $result = $this->setup_wizard_service->import_coupons( $template_id );

        return [
            'success' => true,
            'result'  => $result,
        ];
    }

    /**
     * Install Brandy niche landing pages and menus
     *
     * @param \WP_REST_Request $request
     */
    public function setup_landing_page( \WP_REST_Request $request ) {
        set_time_limit( 120 );

        $args        = $request->get_json_params();
        $template_id = $args['templateId'] ?? '';

        if ( empty( $template_id ) ) {
            return [
                'success' => false,
                'error'   => 'Template ID is required',
            ];
        }

        $result = $this->setup_wizard_service->install_landing_page( $template_id );

        return [
            'success' => true,
            'result'  => $result,
        ];
    }

    /**
     * Apply customization from template JSON
     *
     * @param \WP_REST_Request $request
     */
    public function apply_customization( \WP_REST_Request $request ) {
        $args        = $request->get_json_params();
        $template_id = $args['templateId'] ?? '';

        if ( empty( $template_id ) ) {
            return [
                'success' => false,
                'error'   => 'Template ID is required',
            ];
        }

        $result = $this->setup_wizard_service->import_options( $template_id );

        return [
            'success' => true,
            'result'  => $result,
        ];
    }

    /**
     * Mark wizard as completed
     *
     * @param \WP_REST_Request $request
     */
    public function complete_wizard( \WP_REST_Request $request ) {
        $args    = $request->get_json_params();
        $skipped = isset( $args['skipped'] ) && true === $args['skipped'];

        if ( $skipped ) {
            $this->settings_service->skip_setup_wizard();
        } else {
            $this->settings_service->mark_setup_wizard_completed();
        }
        $this->notification_service->mark_as_read_or_unread( get_current_user_id(), -1, false );

        return [
            'success' => true,
            'result'  => true,
        ];
    }

    /**
     * Update WordPress timezone options
     *
     * @param \WP_REST_Request $request
     */
    public function setup_welcome( \WP_REST_Request $request ) {
        $json_params = $request->get_json_params();

        if ( isset( $json_params['schedule'] ) ) {
            $this->settings_service->update_schedule_settings( $json_params['schedule'] );
        }
        if ( isset( $json_params['general'] ) ) {
            $this->settings_service->update_general_settings( $json_params['general'] );
        }
        if ( isset( $json_params['payment'] ) ) {
            $this->settings_service->update_payment_settings( $json_params['payment'] );
        }

        $timezone = $json_params['timezone'] ?? '';
        if ( is_numeric( $timezone ) ) {
            // Numeric UTC offset (e.g. "0", "5.5", "-5")
            update_option( 'timezone_string', '' );
            update_option( 'gmt_offset', (float) $timezone );
        } else {
            // IANA timezone string (e.g. "America/New_York", "UTC")
            update_option( 'timezone_string', $timezone );
            update_option( 'gmt_offset', '' );
        }

        return [ 'success' => true ];
    }

    /**
     * Install and activate a WordPress plugin by slug
     *
     * @param \WP_REST_Request $request
     */
    public function setup_plugin( \WP_REST_Request $request ) {
        set_time_limit( 120 );

        $args = $request->get_json_params();
        $slug = $args['pluginSlug'] ?? '';

        if ( empty( $slug ) ) {
            return [
                'success' => false,
                'error'   => 'Plugin slug is required',
            ];
        }

        $result = $this->setup_wizard_service->install_and_activate_addons( [ $slug ] );

        return [
            'success' => true,
            'result'  => [
                'activated' => empty( $result['failed'] ),
            ],
        ];
    }

    public function exec_setup_plugin( $request ) {
        return $this->exec_write( [ $this, 'setup_plugin' ], $request );
    }

    public function exec_setup_services( $request ) {
        return $this->exec_write( [ $this, 'setup_services' ], $request );
    }

    public function exec_setup_agents( $request ) {
        return $this->exec_write( [ $this, 'setup_agents' ], $request );
    }

    public function exec_setup_extras( $request ) {
        return $this->exec_write( [ $this, 'setup_extras' ], $request );
    }

    public function exec_setup_locations( $request ) {
        return $this->exec_write( [ $this, 'setup_locations' ], $request );
    }

    public function exec_setup_custom_fields( $request ) {
        return $this->exec_write( [ $this, 'setup_custom_fields' ], $request );
    }

    public function exec_setup_coupons( $request ) {
        return $this->exec_write( [ $this, 'setup_coupons' ], $request );
    }

    public function exec_setup_landing_page( $request ) {
        return $this->exec_write( [ $this, 'setup_landing_page' ], $request );
    }

    public function exec_apply_customization( $request ) {
        return $this->exec_write( [ $this, 'apply_customization' ], $request );
    }

    public function exec_complete_wizard( $request ) {
        return $this->exec_write( [ $this, 'complete_wizard' ], $request );
    }

    public function exec_setup_welcome( $request ) {
        return $this->exec_write( [ $this, 'setup_welcome' ], $request );
    }

    public function exec_clean_data( $request ) {
        return $this->exec_write( [ $this, 'clean_data' ], $request );
    }

    public function exec_install_addons( $request ) {
        return $this->exec_write( [ $this, 'install_addons' ], $request );
    }

    public function exec_setup_theme( $request ) {
        return $this->exec_write( [ $this, 'setup_theme' ], $request );
    }
}
