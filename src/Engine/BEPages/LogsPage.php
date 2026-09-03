<?php
namespace Bookster\Engine\BEPages;

use Bookster\Features\Utils\SingletonTrait;

/**
 * Debug Logs
 */
class LogsPage {
    use SingletonTrait;

    public const MENU_SLUG = 'bookster-logs';

    /** Hooks Initialization */
    protected function __construct() {
        $this->init_hooks();
    }

    protected function init_hooks() {
        add_action( 'admin_menu', [ $this, 'add_log_tool_sub_menu' ] );
        add_action( 'tool_box', [ $this, 'add_log_toolbox' ] );
    }

    public function add_log_tool_sub_menu() {
        add_submenu_page(
            'tools.php',
            __( 'Bookster Logs', 'bookster' ),
            __( 'Bookster Logs', 'bookster' ),
            'manage_options',
            self::MENU_SLUG,
            [ $this, 'render_logs_page' ],
            30
        );
    }

    public function add_log_toolbox() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        ?>
        <div class="card">
            <h2><?php esc_html_e( 'Bookster Logs', 'bookster' ); ?></h2>
            <p>For Admin and Developers to quickly troubleshooting plugin.</p>
            <p>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=bookster-logs' ) ); ?>" class="button button-primary"><?php esc_html_e( 'View Logs', 'bookster' ); ?></a>
            </p>
        </div>
        <?php
    }

    public function render_logs_page() {
        include_once BOOKSTER_PLUGIN_PATH . 'templates/pages/logs.php';
    }
}
