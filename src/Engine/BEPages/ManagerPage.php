<?php
namespace Bookster\Engine\BEPages;

use Bookster\Features\Auth\Caps;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Engine\Enqueue\EnqueueFacade;
use Bookster\Features\Scripts\ScriptName;
use Bookster\Services\LocalizeService;

/**
 * Backend Manager Page
 */
class ManagerPage {
    use SingletonTrait;

    /** @var LocalizeService */
    private $localize_service;

    public const MENU_SLUG = 'bookster-manager';
    private $page_suffix   = null;

    /** Hooks Initialization */
    protected function __construct() {
        $this->localize_service = LocalizeService::get_instance();

        $this->init_hooks();
    }

    protected function init_hooks() {
        if ( current_user_can( Caps::MANAGE_SHOP_RECORDS_CAP ) ) {
            add_filter( 'plugin_action_links_' . plugin_basename( BOOKSTER_PLUGIN_FILE ), [ $this, 'add_action_links' ] );
            add_action( 'admin_bar_menu', [ $this, 'add_bookster_link_to_admin_bar' ], 999 );
        }

        add_action( 'admin_menu', [ $this, 'add_bookster_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
    }

    /**
     * Add Link to Bookster to admin bar
     *
     * @param \WP_Admin_Bar $wp_admin_bar
     * @return void
     */
    public function add_bookster_link_to_admin_bar( \WP_Admin_Bar $wp_admin_bar ) {
        $icon  = '<span class="ab-icon dashicons-before dashicons-calendar" aria-hidden="true"></span>';
        $title = '<span class="ab-label" aria-hidden="true">' . __( 'Bookster', 'bookster' ) . '</span>';

        $wp_admin_bar->add_node(
            [
                'id'    => 'bookster_manager_top_link',
                'title' => $icon . $title,
                'href'  => admin_url( 'admin.php?page=' . self::MENU_SLUG ),
            ]
        );
        $wp_admin_bar->add_node(
            [
                'parent' => 'bookster_manager_top_link',
                'id'     => 'bookster_manager_dashboard_link',
                'title'  => __( 'Dashboard', 'bookster' ),
                'href'   => admin_url( 'admin.php?page=' . self::MENU_SLUG . '#/dashboard' ),
            ]
        );
        $wp_admin_bar->add_node(
            [
                'parent' => 'bookster_manager_top_link',
                'id'     => 'bookster_manager_calendar_link',
                'title'  => __( 'Calendar', 'bookster' ),
                'href'   => admin_url( 'admin.php?page=' . self::MENU_SLUG . '#/calendar' ),
            ]
        );
        $wp_admin_bar->add_node(
            [
                'parent' => 'bookster_manager_top_link',
                'id'     => 'bookster_manager_appointments_link',
                'title'  => __( 'Appointments', 'bookster' ),
                'href'   => admin_url( 'admin.php?page=' . self::MENU_SLUG . '#/appointments?book-status=pending&book-status=approved' ),
            ]
        );
    }

    /**
     * Register the administration menu for this plugin into the WordPress Dashboard menu.
     *
     * @return void
     */
    public function add_bookster_menu() {
        $default_cap = current_user_can( Caps::MANAGE_SHOP_RECORDS_CAP ) ? Caps::MANAGE_SHOP_RECORDS_CAP : Caps::MANAGE_SHOP_SETTINGS_CAP;

        $this->page_suffix = add_menu_page(
            __( 'Bookster', 'bookster' ),
            __( 'Bookster', 'bookster' ),
            $default_cap,
            self::MENU_SLUG,
            [ $this, 'render_manager_page' ],
            'dashicons-calendar',
            30
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Dashboard', 'bookster' ),
            Caps::MANAGE_SHOP_RECORDS_CAP,
            Caps::MANAGE_SHOP_RECORDS_CAP === $default_cap ? self::MENU_SLUG : self::MENU_SLUG . '#/dashboard',
            [ $this, 'render_manager_page' ],
            3
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Calendar', 'bookster' ),
            Caps::MANAGE_SHOP_RECORDS_CAP,
            self::MENU_SLUG . '#/calendar',
            [ $this, 'render_manager_page' ],
            6
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Appointments', 'bookster' ),
            Caps::MANAGE_SHOP_RECORDS_CAP,
            self::MENU_SLUG . '#/appointments?book-status=pending&book-status=approved',
            [ $this, 'render_manager_page' ],
            9
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Agents', 'bookster' ),
            Caps::MANAGE_SHOP_RECORDS_CAP,
            self::MENU_SLUG . '#/agents',
            [ $this, 'render_manager_page' ],
            20
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Services', 'bookster' ),
            Caps::MANAGE_SHOP_RECORDS_CAP,
            self::MENU_SLUG . '#/services',
            [ $this, 'render_manager_page' ],
            25
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Customers', 'bookster' ),
            Caps::MANAGE_SHOP_RECORDS_CAP,
            self::MENU_SLUG . '#/customers',
            [ $this, 'render_manager_page' ],
            30
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Settings', 'bookster' ),
            Caps::MANAGE_SHOP_SETTINGS_CAP,
            Caps::MANAGE_SHOP_SETTINGS_CAP === $default_cap ? self::MENU_SLUG : self::MENU_SLUG . '#/settings',
            [ $this, 'render_manager_page' ],
            50
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Customize', 'bookster' ),
            Caps::MANAGE_SHOP_RECORDS_CAP,
            self::MENU_SLUG . '#/customize',
            [ $this, 'render_manager_page' ],
            30
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Addons', 'bookster' ),
            Caps::MANAGE_SHOP_SETTINGS_CAP,
            self::MENU_SLUG . '#/addons',
            [ $this, 'render_manager_page' ],
            55
        );
    }

    /**
     * Render the manager page.
     *
     * @return void
     */
    public function render_manager_page() {
        include_once BOOKSTER_PLUGIN_PATH . 'templates/pages/manager.php';
    }

    /**
     * Add manage action link to the plugins page.
     *
     * @param array $links Array of links.
     * @return array
     */
    public function add_action_links( array $links ) {
        return array_merge(
            [
                'manage' => '<a href="' . admin_url( 'admin.php?page=' . self::MENU_SLUG ) . '">' . __( 'Manage', 'bookster' ) . '</a>',
            ],
            $links
        );
    }

    public function admin_enqueue_scripts( $hook_suffix ) {
        if ( in_array( $hook_suffix, [ $this->page_suffix ], true ) ) {
            EnqueueFacade::get_instance()->get_bookster_app()->enqueue_script( ScriptName::PAGE_MANAGER );
            wp_enqueue_media();
            wp_enqueue_style( ScriptName::STYLE_ADMIN_HIDDEN );

            $this->localize_service->localize_public_data( ScriptName::PAGE_MANAGER );
            $this->localize_service->localize_manager_data( ScriptName::PAGE_MANAGER );
            $this->localize_service->localize_meta( ScriptName::PAGE_MANAGER );
            $this->localize_service->localize_addons( ScriptName::PAGE_MANAGER );
            $this->localize_service->localize_preload( ScriptName::PAGE_MANAGER );
        }
    }

    public static function is_manager_page( \WP_Screen $current_screen = null ) {
        if ( ! $current_screen ) {
            $current_screen = get_current_screen();
        }
        if ( ! $current_screen ) {
            return false;
        }
        return 'toplevel_page_' . self::MENU_SLUG === $current_screen->base;
    }
}
