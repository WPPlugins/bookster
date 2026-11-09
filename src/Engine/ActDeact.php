<?php
namespace Bookster\Engine;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\PageSetup;
use Bookster\Features\AgentBookingPage;
use Bookster\Features\AgentPageSync;
use Bookster\Features\RecordPages\ServicePage;
use Bookster\Features\RecordPages\ServicePageSync;
use Bookster\Models\Schema;
use Bookster\Models\Migrations\Migrations;
use Bookster\Features\Auth\AuthFns;
use Bookster\Services\SettingsService;
use Bookster\Services\JwtService;

/**
 * Activate and deactive method of the plugin and relates.
 */
class ActDeact {

    use SingletonTrait;

    public const CORE_DB_VERSION = 'bookster_core_db_version';
    private const MIGRATION_RETRY_TRANSIENT = 'bookster_migration_retry';

    /** @var SettingsService */
    private $settings_service;

    /** Hooks Initialization */
    protected function __construct() {
        $this->settings_service = SettingsService::get_instance();

        // Activate plugin when new blog is added
        add_action( 'wpmu_new_blog', [ $this, 'activate_new_site' ] );
        add_action( 'admin_init', [ $this, 'upgrade_procedure' ] );
        add_action( 'admin_notices', [ $this, 'render_migration_error_notice' ] );
        add_filter( 'bookster_agent_capabilities', [ $this, 'add_agent_setting_caps' ] );
    }

    /**
     * Fired when a new site is activated with a WPMU environment.
     *
     * @param int $blog_id ID of the new blog.
     */
    public function activate_new_site( int $blog_id ) {
        if ( 1 !== did_action( 'wpmu_new_blog' ) ) {
            return;
        }

        switch_to_blog( $blog_id );
        self::single_activate();
        restore_current_blog();
    }

    /**
     * Fired when the plugin is activated.
     *
     * @param bool $network_wide True if active in a multiste, false if classic site.
     */
    public static function activate( $network_wide ) {
        if ( function_exists( 'is_multisite' ) && is_multisite() ) {
            if ( $network_wide ) {
                // Get all blog ids
                /** @var array<\WP_Site> $blogs */
                $blogs = get_sites();

                foreach ( $blogs as $blog ) {
                    switch_to_blog( (int) $blog->blog_id );
                    self::single_activate();
                    restore_current_blog();
                }

                return;
            }
        }

        self::single_activate();
    }

    /**
     * Fired when the plugin is deactivated.
     *
     * @param bool $network_wide True if WPMU superadmin uses
     * "Network Deactivate" action, false if
     * WPMU is disabled or plugin is
     * deactivated on an individual blog.
     */
    public static function deactivate( $network_wide ) {
        if ( function_exists( 'is_multisite' ) && is_multisite() ) {
            if ( $network_wide ) {
                // Get all blog ids
                /** @var array<\WP_Site> $blogs */
                $blogs = get_sites();

                foreach ( $blogs as $blog ) {
                    switch_to_blog( (int) $blog->blog_id );
                    self::single_deactivate();
                    restore_current_blog();
                }

                return;
            }
        }

        self::single_deactivate();
    }

    /** Fired when the plugin is uninstalled. */
    public static function uninstall() {
        if ( function_exists( 'is_multisite' ) && is_multisite() ) {
                // Get all blog ids
                /** @var array<\WP_Site> $blogs */
                $blogs = get_sites();

            foreach ( $blogs as $blog ) {
                switch_to_blog( (int) $blog->blog_id );
                self::single_uninstall();
                restore_current_blog();
            }

            return;
        }

        self::single_uninstall();
    }

    /** Procedure run when version update */
    public static function upgrade_procedure() {
        if ( ! is_admin() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
            return;
        }

        $version = get_option( self::CORE_DB_VERSION, '0.0.0' );
        if ( ! version_compare( BOOKSTER_VERSION, $version, '>' ) ) {
            return;
        }

        // A failed migration retries after a pause, not on every admin request (heartbeats included).
        if ( false !== get_transient( self::MIGRATION_RETRY_TRANSIENT ) ) {
            return;
        }

        Schema::create_tables();
        AuthFns::install_roles();
        JwtService::get_instance()->ensure_secret();
        // The stored version stays behind until the migrations finish, so the update is retried. The
        // page backfills read migrated data.
        if ( ! Migrations::do_migrations( $version ) ) {
            set_transient( self::MIGRATION_RETRY_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS );
            return;
        }
        AgentPageSync::get_instance()->backfill_existing_agents();
        ServicePageSync::get_instance()->backfill_existing_services();
        update_option( self::CORE_DB_VERSION, BOOKSTER_VERSION );
    }

    public function render_migration_error_notice() {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }
        $error = get_option( Migrations::ERROR_OPTION );
        // Shown only while the update is pending; a site fixed by hand or rolled back has nothing to retry.
        $pending = version_compare( BOOKSTER_VERSION, get_option( self::CORE_DB_VERSION, '0.0.0' ), '>' );
        if ( ! $pending || ! isset( $error['slug'], $error['message'] ) ) {
            return;
        }
        ?>
        <div class="notice notice-error">
            <p><strong><?php esc_html_e( 'Bookster: the database update did not finish', 'bookster' ); ?></strong></p>
            <p><?php esc_html_e( 'Bookster tries again on an admin page load 5 minutes later, or at once when the plugin is activated. If this message stays, send it to Bookster support:', 'bookster' ); ?></p>
            <p><code><?php echo esc_html( $error['slug'] . ': ' . $error['message'] ); ?></code></p>
        </div>
        <?php
    }

    /** Fired for each blog when the plugin is activated. */
    private static function single_activate() {
        // Activating is a retry the admin asked for, so it does not wait out the pause.
        delete_transient( self::MIGRATION_RETRY_TRANSIENT );
        self::upgrade_procedure();
        PageSetup::get_instance()->maybe_create_pages();

        // Initialize setup wizard completion status on first activation
        if ( false === get_option( SettingsService::SETUP_WIZARD_COMPLETED_OPTION ) ) {
            add_option( SettingsService::SETUP_WIZARD_COMPLETED_OPTION, false );
            set_transient( SettingsService::SETUP_WIZARD_REDIRECT_TRANSIENT, true, 60 );
        }

        // Activation runs after `init`, so the CPTs are not registered yet and their rewrite rules would be missing.
        AgentBookingPage::get_instance()->register_cpt();
        ServicePage::get_instance()->register_cpt();
        flush_rewrite_rules();
    }

    /** Fired for each blog when the plugin is deactivated. */
    private static function single_deactivate() {
        delete_option( self::CORE_DB_VERSION );
        // AuthFns::remove_caps();
        // Clear the permalinks
        flush_rewrite_rules();
    }

    /** The plugin is uninstall single site. */
    private static function single_uninstall() {
        if ( ! is_plugin_active( 'bookster/bookster.php' ) && ! is_plugin_active( 'bookster-pro/bookster-pro.php' ) ) {
            AuthFns::uninstall_roles();
        }
        wp_cache_flush();
    }

    public function add_agent_setting_caps( $caps ) {
        $permissions_settings       = $this->settings_service->get_manager_data()['permissionsSettings'];
        $agents_allow_edit_settings = isset( $permissions_settings['agents_allow_edit_settings'] ) ? $permissions_settings['agents_allow_edit_settings'] : false;

        $caps['bookster_manage_agent_settings'] = $agents_allow_edit_settings;

        return $caps;
    }
}
