<?php
namespace Bookster\Engine\BEPages;

use Bookster\Features\Auth\Caps;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Engine\Enqueue\EnqueueFacade;
use Bookster\Features\Scripts\ScriptName;
use Bookster\Services\LocalizeService;

/**
 * Backend Agent Page
 */
class AgentPage {
    use SingletonTrait;

    /** @var LocalizeService */
    private $localize_service;

    public const MENU_SLUG = 'bookster-agent';
    private $page_suffix   = null;

    /** Hooks Initialization */
    protected function __construct() {
        $this->localize_service = LocalizeService::get_instance();

        $this->init_hooks();
    }

    protected function init_hooks() {
        if ( current_user_can( Caps::MANAGE_AGENT_RECORDS_CAP ) ) {
            add_action( 'admin_bar_menu', [ $this, 'add_my_bookster_link_to_admin_bar' ], 999 );
        }

        add_action( 'admin_menu', [ $this, 'add_my_bookster_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
    }

    /**
     * Add Link to Bookster to admin bar
     *
     * @param \WP_Admin_Bar $wp_admin_bar
     * @return void
     */
    public function add_my_bookster_link_to_admin_bar( \WP_Admin_Bar $wp_admin_bar ) {
        $icon  = '<span class="ab-icon dashicons-before dashicons-calendar" aria-hidden="true"></span>';
        $title = '<span class="ab-label" aria-hidden="true">' . __( 'My Bookster', 'bookster' ) . '</span>';

        $wp_admin_bar->add_node(
            [
                'id'    => 'bookster_agent_top_link',
                'title' => $icon . $title,
                'href'  => admin_url( 'admin.php?page=' . self::MENU_SLUG ),
            ]
        );
        $wp_admin_bar->add_node(
            [
                'parent' => 'bookster_agent_top_link',
                'id'     => 'bookster_agent_dashboard_link',
                'title'  => __( 'My Dashboard', 'bookster' ),
                'href'   => admin_url( 'admin.php?page=' . self::MENU_SLUG . '#/my-dashboard' ),
            ]
        );
        $wp_admin_bar->add_node(
            [
                'parent' => 'bookster_agent_top_link',
                'id'     => 'bookster_agent_calendar_link',
                'title'  => __( 'My Calendar', 'bookster' ),
                'href'   => admin_url( 'admin.php?page=' . self::MENU_SLUG . '#/my-calendar' ),
            ]
        );
        $wp_admin_bar->add_node(
            [
                'parent' => 'bookster_agent_top_link',
                'id'     => 'bookster_agent_appointments_link',
                'title'  => __( 'My Appointments', 'bookster' ),
                'href'   => admin_url( 'admin.php?page=' . self::MENU_SLUG . '#/my-appointments?book-status=pending&book-status=approved' ),
            ]
        );
        $wp_admin_bar->add_node(
            [
                'parent' => 'bookster_agent_top_link',
                'id'     => 'bookster_agent_profile_link',
                'title'  => __( 'My Profile', 'bookster' ),
                'href'   => admin_url( 'admin.php?page=' . self::MENU_SLUG . '#/my-profile' ),
            ]
        );
        $wp_admin_bar->add_node(
            [
                'parent' => 'bookster_agent_top_link',
                'id'     => 'bookster_agent_settings_link',
                'title'  => __( 'My Settings', 'bookster' ),
                'href'   => admin_url( 'admin.php?page=' . self::MENU_SLUG . '#/my-settings' ),
            ]
        );
    }

    /**
     * Register the administration menu for this plugin into the WordPress Dashboard menu.
     *
     * @return void
     */
    public function add_my_bookster_menu() {
        $default_cap = current_user_can( Caps::MANAGE_AGENT_RECORDS_CAP )
            ? Caps::MANAGE_AGENT_RECORDS_CAP
            : ( current_user_can( Caps::MANAGE_AGENT_PROFILE_CAP )
                ? Caps::MANAGE_AGENT_PROFILE_CAP
                : Caps::MANAGE_AGENT_SETTINGS_CAP );

        $this->page_suffix = add_menu_page(
            __( 'My Bookster', 'bookster' ),
            __( 'My Bookster', 'bookster' ),
            $default_cap,
            self::MENU_SLUG,
            [ $this, 'render_agent_page' ],
            'dashicons-calendar',
            30
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'My Bookster', 'bookster' ),
            __( 'My Dashboard', 'bookster' ),
            Caps::MANAGE_AGENT_RECORDS_CAP,
            Caps::MANAGE_AGENT_RECORDS_CAP === $default_cap ? self::MENU_SLUG : self::MENU_SLUG . '#/my-dashboard',
            [ $this, 'render_agent_page' ],
            3
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'My Bookster', 'bookster' ),
            __( 'My Calendar', 'bookster' ),
            Caps::MANAGE_AGENT_RECORDS_CAP,
            self::MENU_SLUG . '#/my-calendar',
            [ $this, 'render_agent_page' ],
            6
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'My Bookster', 'bookster' ),
            __( 'My Appointments', 'bookster' ),
            Caps::MANAGE_AGENT_RECORDS_CAP,
            self::MENU_SLUG . '#/my-appointments?book-status=pending&book-status=approved',
            [ $this, 'render_agent_page' ],
            9
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'My Bookster', 'bookster' ),
            __( 'My Profile', 'bookster' ),
            Caps::MANAGE_AGENT_PROFILE_CAP,
            Caps::MANAGE_AGENT_PROFILE_CAP === $default_cap ? self::MENU_SLUG : self::MENU_SLUG . '#/my-profile',
            [ $this, 'render_agent_page' ],
            50
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'My Bookster', 'bookster' ),
            __( 'My Settings', 'bookster' ),
            Caps::MANAGE_AGENT_RECORDS_CAP,
            self::MENU_SLUG . '#/my-settings',
            [ $this, 'render_agent_page' ],
            12
        );
    }

    /**
     * Render the agent page.
     *
     * @return void
     */
    public function render_agent_page() {
        include_once BOOKSTER_PLUGIN_PATH . 'templates/pages/agent.php';
    }

    public function admin_enqueue_scripts( $hook_suffix ) {
        if ( in_array( $hook_suffix, [ $this->page_suffix ], true ) ) {
            EnqueueFacade::get_instance()->get_bookster_app()->enqueue_script( ScriptName::PAGE_AGENT );
            wp_enqueue_media();
            wp_enqueue_style( ScriptName::STYLE_ADMIN_HIDDEN );

            $this->localize_service->localize_public_data( ScriptName::PAGE_AGENT );
            $this->localize_service->localize_meta( ScriptName::PAGE_AGENT );
            $this->localize_service->localize_addons( ScriptName::PAGE_AGENT );
        }
    }
}
