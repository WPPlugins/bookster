<?php
namespace Bookster\Engine\BEPages;

use Bookster\Features\Auth\Caps;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Scripts\EnqueueLogic;
use Bookster\Services\SettingsService;

/**
 * Backend Setup Wizard Page
 */
class SetupWizardPage {
    use SingletonTrait;

    /** @var EnqueueLogic */
    private $enqueue_logic;
    /** @var SettingsService */
    private $settings_service;

    public const MENU_SLUG = 'bookster-setup-wizard';
    private $page_suffix   = null;

    /** Hooks Initialization */
    protected function __construct() {
        $this->enqueue_logic    = EnqueueLogic::get_instance();
        $this->settings_service = SettingsService::get_instance();

        $this->init_hooks();
    }

    protected function init_hooks() {
        add_action( 'admin_menu', [ $this, 'add_setup_wizard_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
        add_action( 'current_screen', [ $this, 'redirect_to_setup_wizard' ] );
    }

    /**
     * Register the setup wizard menu under Settings
     *
     * @return void
     */
    public function add_setup_wizard_menu() {
        $this->page_suffix = add_submenu_page(
            'options-general.php',
            __( 'Bookster Setup Wizard', 'bookster' ),
            __( 'Bookster Setup Wizard', 'bookster' ),
            Caps::MANAGE_SHOP_SETTINGS_CAP,
            self::MENU_SLUG,
            [ $this, 'render_setup_wizard_page' ]
        );
    }

    /**
     * Render the setup wizard page.
     *
     * @return void
     */
    public function render_setup_wizard_page() {
        include_once BOOKSTER_PLUGIN_PATH . 'templates/pages/setup-wizard.php';
    }

    /**
     * Redirect to setup wizard on first activation
     *
     * @param \WP_Screen $current_screen
     * @return void
     */
    public function redirect_to_setup_wizard( \WP_Screen $current_screen ) {
        $wizard_exited = $this->settings_service->is_setup_wizard_completed()
            || $this->settings_service->is_setup_wizard_skipped();

        if ( get_transient( SettingsService::SETUP_WIZARD_REDIRECT_TRANSIENT ) ) {
            // After plugin activation, redirect to setup wizard if not completed/skipped
            delete_transient( SettingsService::SETUP_WIZARD_REDIRECT_TRANSIENT );
            if ( ! $wizard_exited ) {
                wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG ) );
                exit;
            }
        }

        if ( ManagerPage::is_manager_page( $current_screen ) && ! $wizard_exited ) {
            wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG ) );
            exit;
        }
    }

    public function admin_enqueue_scripts( $hook_suffix ) {
        if ( in_array( $hook_suffix, [ $this->page_suffix ], true ) ) {
            $this->enqueue_logic->enqueue_page_setup_wizard();
        }
    }
}
