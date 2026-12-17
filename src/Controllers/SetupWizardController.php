<?php
namespace Bookster\Controllers;

use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Logger;
use Bookster\Features\RecordPages\RecordPageSettings;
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
    private const INSTALL_PLUGINS_CAPS = [ 'install_plugins', 'activate_plugins' ];
    private const INSTALL_THEMES_CAPS  = [ 'install_themes', 'switch_themes' ];
    private const SITE_OPTIONS_CAPS    = [ 'manage_options', 'edit_theme_options' ];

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
                    'permission_callback' => [ $this, 'require_install_addons_cap' ],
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
                    'permission_callback' => [ $this, 'require_install_plugins_cap' ],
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
                    'permission_callback' => [ $this, 'require_install_themes_cap' ],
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
                    'permission_callback' => [ $this, 'require_site_options_cap' ],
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

        return SetupWizardService::step( 'done' );
    }

    /**
     * Install and activate addons
     *
     * @param \WP_REST_Request $request
     */
    public function install_addons( \WP_REST_Request $request ) {
        // Extend PHP timeout for addon installation (2 minutes)
        set_time_limit( 120 );

        $args = $request->get_json_params();

        return $this->setup_wizard_service->install_addons_step( (array) ( $args['selectedAddons'] ?? [] ) );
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
            return $this->missing_param_error( 'themeSlug' );
        }

        return $this->setup_wizard_service->install_theme( $slug );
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
            return $this->missing_param_error( 'templateId' );
        }

        return $this->setup_wizard_service->import_services( $template_id, $this->run_id( $args ) );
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
            return $this->missing_param_error( 'templateId' );
        }

        return $this->setup_wizard_service->import_agents( $template_id, $this->run_id( $args ) );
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
            return $this->missing_param_error( 'templateId' );
        }

        return $this->setup_wizard_service->import_extras( $template_id, $this->run_id( $args ) );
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
            return $this->missing_param_error( 'templateId' );
        }

        return $this->setup_wizard_service->import_locations( $template_id, $this->run_id( $args ) );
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
            return $this->missing_param_error( 'templateId' );
        }

        return $this->setup_wizard_service->import_custom_fields( $template_id, $this->run_id( $args ) );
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
            return $this->missing_param_error( 'templateId' );
        }

        return $this->setup_wizard_service->import_coupons( $template_id, $this->run_id( $args ) );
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
            return $this->missing_param_error( 'templateId' );
        }

        return $this->setup_wizard_service->install_landing_page( $template_id );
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
            return $this->missing_param_error( 'templateId' );
        }

        return $this->setup_wizard_service->import_options( $template_id );
    }

    /**
     * Mark wizard as completed
     *
     * @param \WP_REST_Request $request
     */
    public function complete_wizard( \WP_REST_Request $request ) {
        $args    = $request->get_json_params();
        $skipped = isset( $args['skipped'] ) && true === $args['skipped'];

        // A failed placeholder must not keep the wizard from being marked done.
        $placeholders = 0;
        try {
            $placeholders = $this->setup_wizard_service->ensure_minimum_records();
        } catch ( \Throwable $e ) {
            Logger::log_throwable( $e );
        }

        if ( $skipped ) {
            $this->settings_service->skip_setup_wizard();
        } else {
            $this->settings_service->mark_setup_wizard_completed();
        }
        $this->notification_service->mark_as_read_or_unread( get_current_user_id(), -1, false );

        return SetupWizardService::step( 'done', '', $placeholders );
    }

    /**
     * Update WordPress timezone options
     *
     * @param \WP_REST_Request $request
     */
    public function setup_welcome( \WP_REST_Request $request ) {
        $json_params = $request->get_json_params();
        if ( ! is_array( $json_params ) ) {
            return new \WP_Error( 'invalid_params', 'The welcome step needs a JSON object.', [ 'status' => 400 ] );
        }

        // Checked before any save, so a refused slug leaves the other steps unsaved too.
        $general = null;
        if ( array_key_exists( 'general', $json_params ) ) {
            $general = RecordPageSettings::sanitize_slugs( $json_params['general'] );
            if ( is_wp_error( $general ) ) {
                return $general;
            }
        }

        if ( isset( $json_params['schedule'] ) ) {
            $this->settings_service->update_schedule_settings( $json_params['schedule'] );
            do_action( 'bookster_update_schedule_settings', [ 'schedule' => $json_params['schedule'] ] );
        }
        if ( null !== $general ) {
            $this->settings_service->update_general_settings( $general );
            do_action( 'bookster_update_general_settings', [ 'general' => $json_params['general'] ] );
        }
        if ( isset( $json_params['payment'] ) ) {
            $this->settings_service->update_payment_settings( $json_params['payment'] );
            do_action( 'bookster_update_payment_settings', [ 'payment' => $json_params['payment'] ] );
        }

        // The site timezone is a WordPress setting: Bookster managers may lack `manage_options`.
        if ( current_user_can( 'manage_options' ) ) {
            $this->settings_service->update_site_timezone( $json_params['timezone'] ?? '' );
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
            return $this->missing_param_error( 'pluginSlug' );
        }

        return $this->setup_wizard_service->install_addons_step( [ $slug ] );
    }

    private function missing_param_error( string $param ): \WP_Error {
        /* translators: %s: request parameter name */
        return ( new InvalidArgumentException( sprintf( __( 'Missing %s.', 'bookster' ), $param ) ) )->get_response_error();
    }

    /**
     * The wizard installs and activates code, which a Bookster manager role alone must not do.
     *
     * @return true|\WP_Error
     */
    public function require_install_plugins_cap() {
        return self::require_wp_caps( self::INSTALL_PLUGINS_CAPS );
    }

    /**
     * Add-ons that are already active only count as done, so they need no install caps.
     *
     * @param \WP_REST_Request $request
     * @return true|\WP_Error
     */
    public function require_install_addons_cap( $request ) {
        if ( ! function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $slugs    = (array) ( ( (array) $request->get_json_params() )['selectedAddons'] ?? [] );
        $inactive = array_filter(
            $slugs,
            static fn( $slug ) => ! is_string( $slug ) || ! is_plugin_active( $slug . '/' . $slug . '.php' )
        );
        return $inactive ? $this->require_install_plugins_cap() : RestAuth::require_manage_shop_settings_cap();
    }

    /** @return true|\WP_Error */
    public function require_install_themes_cap() {
        return self::require_wp_caps( self::INSTALL_THEMES_CAPS );
    }

    /**
     * The landing page import sets the front page and resets the site's global styles.
     *
     * @return true|\WP_Error
     */
    public function require_site_options_cap() {
        return self::require_wp_caps( self::SITE_OPTIONS_CAPS );
    }

    /**
     * Which wizard steps the current user may run, so the wizard offers only those.
     * The landing page also installs the Brandy theme and the Brandy Blocks plugin.
     *
     * @return array{installAddons: bool, landingPage: bool}
     */
    public static function wizard_caps(): array {
        return [
            'installAddons' => true === self::require_wp_caps( self::INSTALL_PLUGINS_CAPS ),
            'landingPage'   => true === self::require_wp_caps( array_merge( self::INSTALL_PLUGINS_CAPS, self::INSTALL_THEMES_CAPS, self::SITE_OPTIONS_CAPS ) ),
        ];
    }

    /**
     * @param string[] $caps WordPress caps needed on top of the manager cap.
     * @return true|\WP_Error
     */
    private static function require_wp_caps( array $caps ) {
        $manager = RestAuth::require_manage_shop_settings_cap();
        if ( true !== $manager ) {
            return $manager;
        }
        foreach ( $caps as $cap ) {
            if ( ! current_user_can( $cap ) ) {
                return new \WP_Error(
                    'bookster_forbidden',
                    __( 'Sorry, only a site administrator can do this.', 'bookster' ),
                    [ 'status' => rest_authorization_required_code() ]
                );
            }
        }
        return true;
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

    /**
     * The id the wizard sends with every step of one import, so the steps share their IdMap.
     *
     * @param array $args Request JSON.
     */
    private function run_id( $args ): string {
        $run_id = $args['runId'] ?? '';
        return is_string( $run_id ) ? sanitize_key( $run_id ) : '';
    }
}
