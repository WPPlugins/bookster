<?php
namespace Bookster\Engine\Enqueue;

use Bookster\Features\Scripts\ScriptName;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Scripts\ViteApp\ViteApp;
use Bookster\Features\Scripts\ViteApp\ViteEntry;

/**
 * Enqueue Engine
 *
 * @method static EnqueueFacade get_instance()
 */
class EnqueueFacade {
    use SingletonTrait;

    private ViteApp $bookster_app;

    /** Hooks Initialization */
    protected function __construct() {
        if ( defined( 'BOOKSTER_IS_DEVELOPMENT' ) && BOOKSTER_IS_DEVELOPMENT === true && class_exists( '\Bookster\Engine\Enqueue\EnqueueDev' ) ) {
            \Bookster\Engine\Enqueue\EnqueueDev::get_instance();
        } else {
            \Bookster\Engine\Enqueue\EnqueueProd::get_instance();
        }

        if ( defined( 'BOOKSTER_IS_DEVELOPMENT' ) && BOOKSTER_IS_DEVELOPMENT === true && class_exists( '\Bookster\Features\Scripts\ViteApp\ViteAppDev' ) ) {
            $this->bookster_app = new \Bookster\Features\Scripts\ViteApp\ViteAppDev(
                $this->get_bookster_app_entries(),
                BOOKSTER_PLUGIN_URL . 'assets/dist/bookster/',
                BOOKSTER_PLUGIN_PATH . 'assets/dist/bookster/'
            );
        } else {
            $this->bookster_app = new \Bookster\Features\Scripts\ViteApp\ViteAppProd(
                $this->get_bookster_app_entries(),
                BOOKSTER_PLUGIN_URL . 'assets/dist/bookster/',
                BOOKSTER_PLUGIN_PATH . 'assets/dist/bookster/'
            );
        }

        add_action( 'wp_enqueue_scripts', [ $this, 'register_frontend_scripts' ], 5 );
        add_action( 'admin_enqueue_scripts', [ $this, 'register_admin_scripts' ], 5 );
    }

    public function register_frontend_scripts() {
        $this->register_libs_scripts();

        $this->bookster_app->register_scripts(
            [
                ScriptName::BLOCK_BOOKING_FORM,
                ScriptName::BLOCK_BOOKING_BUTTON,
                ScriptName::BLOCK_CUSTOMER_DASHBOARD,
            ]
        );
    }

    public function register_admin_scripts() {
        wp_register_style( ScriptName::STYLE_ADMIN_HIDDEN, BOOKSTER_PLUGIN_URL . 'assets/css/admin-hidden.css', [], BOOKSTER_VERSION );
        $this->register_libs_scripts();

        $this->bookster_app->register_scripts(
            [
                ScriptName::PAGE_MANAGER,
                ScriptName::PAGE_AGENT,
                ScriptName::PAGE_INTRO,
            ]
        );
    }

    private function register_libs_scripts() {
        wp_register_script( ScriptName::LIB_CORE, BOOKSTER_PLUGIN_URL . 'assets/dist/libs/core.js', [ 'wp-hooks' ], BOOKSTER_VERSION, false );
        wp_register_script( ScriptName::LIB_COMPONENTS, BOOKSTER_PLUGIN_URL . 'assets/dist/libs/booking.js', [ 'react', 'react-dom', 'wp-hooks' ], BOOKSTER_VERSION, false );
        wp_register_script( ScriptName::LIB_BOOKING, BOOKSTER_PLUGIN_URL . 'assets/dist/libs/components.js', [ 'react', 'react-dom', 'wp-hooks' ], BOOKSTER_VERSION, false );
    }

    private function get_bookster_app_entries() {
        $app_deps = [ ScriptName::LIB_CORE, ScriptName::LIB_COMPONENTS, ScriptName::LIB_BOOKING, 'react', 'react-dom', 'wp-hooks' ];

        return [
            ScriptName::BLOCK_BOOKING_FORM       => new ViteEntry( ScriptName::BLOCK_BOOKING_FORM, 'block-booking-form.tsx', $app_deps ),
            ScriptName::BLOCK_BOOKING_BUTTON     => new ViteEntry( ScriptName::BLOCK_BOOKING_BUTTON, 'block-booking-button.tsx', $app_deps ),
            ScriptName::BLOCK_CUSTOMER_DASHBOARD => new ViteEntry( ScriptName::BLOCK_CUSTOMER_DASHBOARD, 'block-customer-dashboard.tsx', $app_deps ),

            ScriptName::PAGE_MANAGER             => new ViteEntry( ScriptName::PAGE_MANAGER, 'page-manager.tsx', $app_deps ),
            ScriptName::PAGE_AGENT               => new ViteEntry( ScriptName::PAGE_AGENT, 'page-agent.tsx', $app_deps ),
            ScriptName::PAGE_INTRO               => new ViteEntry( ScriptName::PAGE_INTRO, 'page-intro.tsx', $app_deps ),
        ];
    }

    public function get_bookster_app() {
        return $this->bookster_app;
    }
}
