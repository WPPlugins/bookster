<?php
namespace Bookster\Engine\BEPages;

use Bookster\Features\Auth\Caps;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Scripts\EnqueueLogic;

/**
 * Backend Manager Page
 */
class ManagerPage {
    use SingletonTrait;

    public const MENU_SLUG = 'bookster-manager';
    public const MENU_ICON = 'dashicons-calendar';

    /** @var EnqueueLogic */
    private $enqueue_logic;
    /** @var string */
    private $page_suffix = null;

    /** Hooks Initialization */
    protected function __construct() {
        $this->enqueue_logic = EnqueueLogic::get_instance();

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
     * An admin bar item's icon, the same as its page's menu item. WordPress 7.2 draws its own admin bar and menu
     * icons as SVGs and swaps a menu's Dashicon for one, but not an admin bar node's: this does that swap.
     *
     * @param string $dashicon A `dashicons-*` class.
     */
    public static function admin_bar_icon( string $dashicon ): string {
        if ( function_exists( 'wp_get_icon' ) && class_exists( 'WP_Icons_Registry' ) && method_exists( 'WP_Icons_Registry', 'get_admin_icon_name_for_dashicon' ) ) {
            $name = \WP_Icons_Registry::get_instance()->get_admin_icon_name_for_dashicon( $dashicon );
            $svg  = $name ? wp_get_icon( $name ) : '';
            if ( is_string( $svg ) && '' !== $svg ) {
                // wp_get_icon() returns core's own sanitized SVG, as core's admin bar prints it.
                return '<span class="ab-icon svg-icon" aria-hidden="true">' . $svg . '</span>';
            }
        }
        return '<span class="ab-icon dashicons-before ' . esc_attr( $dashicon ) . '" aria-hidden="true"></span>';
    }

    /**
     * Add Link to Bookster to admin bar
     *
     * @param \WP_Admin_Bar $wp_admin_bar
     * @return void
     */
    public function add_bookster_link_to_admin_bar( \WP_Admin_Bar $wp_admin_bar ) {
        $icon  = self::admin_bar_icon( self::MENU_ICON );
        $title = '<span class="ab-label" aria-hidden="true">' . __( 'Bookster', 'bookster' ) . '</span>';

        $wp_admin_bar->add_node(
            [
                'id'    => 'bookster_manager_top_link',
                'title' => '<span style="display: flex; align-items: center;">' . $icon . $title . '</span>',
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
        $today     = wp_date( 'Y-m-d' );
        $next_week = wp_date( 'Y-m-d', strtotime( '+7 days' ) );
        $wp_admin_bar->add_node(
            [
                'parent' => 'bookster_manager_top_link',
                'id'     => 'bookster_manager_appointments_link',
                'title'  => __( 'Appointments', 'bookster' ),
                'href'   => admin_url( 'admin.php?page=' . self::MENU_SLUG . '#/appointments?date-from=' . $today . '&date-to=' . $next_week ),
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
            self::MENU_ICON,
            30
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Dashboard', 'bookster' ),
            Caps::MANAGE_SHOP_RECORDS_CAP,
            Caps::MANAGE_SHOP_RECORDS_CAP === $default_cap ? self::MENU_SLUG : self::MENU_SLUG . '#/dashboard',
            [ $this, 'render_manager_page' ],
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Calendar', 'bookster' ),
            Caps::MANAGE_SHOP_RECORDS_CAP,
            self::MENU_SLUG . '#/calendar',
            [ $this, 'render_manager_page' ],
        );

        $today     = wp_date( 'Y-m-d' );
        $next_week = wp_date( 'Y-m-d', strtotime( '+7 days' ) );
        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Appointments', 'bookster' ),
            Caps::MANAGE_SHOP_RECORDS_CAP,
            self::MENU_SLUG . '#/appointments?date-from=' . $today . '&date-to=' . $next_week,
            [ $this, 'render_manager_page' ],
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Agents', 'bookster' ),
            Caps::MANAGE_SHOP_RECORDS_CAP,
            self::MENU_SLUG . '#/agents',
            [ $this, 'render_manager_page' ],
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Services', 'bookster' ),
            Caps::MANAGE_SHOP_RECORDS_CAP,
            self::MENU_SLUG . '#/services/list',
            [ $this, 'render_manager_page' ],
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Customers', 'bookster' ),
            Caps::MANAGE_SHOP_RECORDS_CAP,
            self::MENU_SLUG . '#/customers',
            [ $this, 'render_manager_page' ],
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Settings', 'bookster' ),
            Caps::MANAGE_SHOP_SETTINGS_CAP,
            Caps::MANAGE_SHOP_SETTINGS_CAP === $default_cap ? self::MENU_SLUG : self::MENU_SLUG . '#/settings',
            [ $this, 'render_manager_page' ],
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Customize', 'bookster' ),
            Caps::MANAGE_SHOP_SETTINGS_CAP,
            self::MENU_SLUG . '#/customize',
            [ $this, 'render_manager_page' ],
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Integrations', 'bookster' ),
            Caps::MANAGE_SHOP_SETTINGS_CAP,
            self::MENU_SLUG . '#/addons?tag=Integration',
            [ $this, 'render_manager_page' ],
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Bookster', 'bookster' ),
            __( 'Addons', 'bookster' ),
            Caps::MANAGE_SHOP_SETTINGS_CAP,
            self::MENU_SLUG . '#/addons',
            [ $this, 'render_manager_page' ],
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
            $this->enqueue_logic->enqueue_page_manager();
        }
    }

    /**
     * @param \WP_Screen $current_screen
     * @return bool
     */
    public static function is_manager_page( $current_screen = null ) {
        if ( ! $current_screen ) {
            $current_screen = get_current_screen();
        }
        if ( ! $current_screen ) {
            return false;
        }
        return 'toplevel_page_' . self::MENU_SLUG === $current_screen->base;
    }
}
