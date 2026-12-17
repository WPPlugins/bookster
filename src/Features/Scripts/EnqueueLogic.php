<?php
namespace Bookster\Features\Scripts;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\LocalizeService;
use Bookster\Services\SettingsService;
use Bookster\Services\AppointmentPreviewService;
use Bookster\Features\Scripts\ScriptName;

/**
 * Enqueue Logic
 */
class EnqueueLogic {
    use SingletonTrait;

    const VAR_PREVIEW_APPT = 'booksterPreviewAppt';

    /** @var LocalizeService */
    private $localize_service;
    /** @var SettingsService */
    private $settings_service;
    /** @var AppointmentPreviewService */
    private $appointment_preview_service;

    private $is_prod = true;

    protected function __construct() {
        $this->localize_service            = LocalizeService::get_instance();
        $this->settings_service            = SettingsService::get_instance();
        $this->appointment_preview_service = AppointmentPreviewService::get_instance();

        $this->is_prod = ! defined( 'BOOKSTER_IS_DEVELOPMENT' ) || BOOKSTER_IS_DEVELOPMENT !== true;
    }

    public function enqueue_page_manager() {
        wp_enqueue_script_module( ScriptName::PAGE_MANAGER );
        $this->enqueue_bookster_style();
        $this->enqueue_classic_scripts_and_localize_meta();

        wp_enqueue_style( ScriptName::STYLE_ADMIN_HIDDEN );
        $this->localize_service->localize_manager_data();
        wp_enqueue_media();
        remove_all_actions( 'admin_notices' );

        do_action( 'bookster_after_enqueue_script', ScriptName::PAGE_MANAGER, $this->is_prod );
    }

    public function enqueue_page_agent() {
        wp_enqueue_script_module( ScriptName::PAGE_AGENT );
        $this->enqueue_bookster_style();
        $this->enqueue_classic_scripts_and_localize_meta();

        wp_enqueue_style( ScriptName::STYLE_ADMIN_HIDDEN );
        wp_enqueue_media();
        remove_all_actions( 'admin_notices' );

        do_action( 'bookster_after_enqueue_script', ScriptName::PAGE_AGENT, $this->is_prod );
    }

    public function enqueue_page_setup_wizard() {
        wp_enqueue_script_module( ScriptName::PAGE_SETUP_WIZARD );
        $this->enqueue_bookster_style();
        $this->enqueue_classic_scripts_and_localize_meta();

        wp_enqueue_style( ScriptName::STYLE_ADMIN_HIDDEN );
        $this->localize_service->localize_manager_data();
        wp_enqueue_media();
        remove_all_actions( 'admin_notices' );

        do_action( 'bookster_after_enqueue_script', ScriptName::PAGE_SETUP_WIZARD, $this->is_prod );
    }

    public function enqueue_block_booking_button() {
        wp_enqueue_script_module( ScriptName::BLOCK_BOOKING_BUTTON );
        $this->enqueue_bookster_style();
        $this->enqueue_classic_scripts_and_localize_meta();

        do_action( 'bookster_after_enqueue_script', ScriptName::BLOCK_BOOKING_BUTTON, $this->is_prod );
    }

    public function enqueue_block_booking_button_lazy() {
        wp_enqueue_script_module( ScriptName::LAZY_LOAD_BOOKING_BUTTON );
        $this->enqueue_bookster_style();
        $this->enqueue_classic_scripts_and_localize_meta();

        do_action( 'bookster_after_enqueue_script', ScriptName::LAZY_LOAD_BOOKING_BUTTON, $this->is_prod );
    }

    public function enqueue_block_booking_form() {
        wp_enqueue_script_module( ScriptName::BLOCK_BOOKING_FORM );
        $this->enqueue_bookster_style();
        $this->enqueue_classic_scripts_and_localize_meta();

        do_action( 'bookster_after_enqueue_script', ScriptName::BLOCK_BOOKING_FORM, $this->is_prod );
    }

    public function enqueue_block_customer_dashboard() {
        wp_enqueue_script_module( ScriptName::BLOCK_CUSTOMER_DASHBOARD );
        $this->enqueue_bookster_style();
        $this->enqueue_classic_scripts_and_localize_meta();

        $this->check_customer_dashboard_preview_appt();

        do_action( 'bookster_after_enqueue_script', ScriptName::BLOCK_CUSTOMER_DASHBOARD, $this->is_prod );
    }

    public function enqueue_bookster_style() {
        wp_enqueue_style( ScriptName::STYLE_INCLUDE );
        if ( ! is_admin() ) {
            wp_enqueue_style( ScriptName::STYLE_RESET_THEME );
        }
        if ( $this->is_prod ) {
            wp_enqueue_style( ScriptName::STYLE_BOOKSTER );
        }

        do_action( 'bookster_after_enqueue_style', $this->is_prod );
    }

    public function enqueue_classic_scripts_and_localize_meta() {
        // Not the default 'enqueued' check: that also counts a queued add-on script listing this handle
        // as a dependency, so an add-on hooked first would skip the registration and localization here.
        if ( wp_script_is( ScriptName::CLASSIC_SCRIPT_LIBS, 'registered' ) ) {
            return;
        }

        $script_deps = [ 'react', 'react-dom', 'react-jsx-runtime', 'wp-hooks', 'wp-i18n', 'wp-date' ];
        $script_deps = self::without_broken_deps( apply_filters( 'bookster_scripts_dependencies', $script_deps ) );
        wp_register_script( ScriptName::CLASSIC_SCRIPT_LIBS, '', $script_deps, BOOKSTER_VERSION, true );
        wp_enqueue_script( ScriptName::CLASSIC_SCRIPT_LIBS );

        $this->localize_service->localize_public_data();
        $this->localize_service->localize_meta();
        $this->localize_service->localize_addons();
        $this->localize_service->localize_services();
        $this->localize_service->localize_agents();

        $this->add_inline_script_translations( 'bookster' );

        do_action( 'bookster_after_localize_meta', $this->is_prod );
    }

    /**
     * Add-ons before 3.3 and custom snippets add scripts that depend on the `bookster/module/*` handles
     * core stopped registering in 3.3. WordPress skips a script with a missing dependency and every script
     * depending on it, so classic-libs and the data localized on it would vanish and the booking form
     * throw. Drop those scripts instead; their own features are lost until they are updated.
     * A handle not registered yet is kept: it may still be registered before the footer prints.
     *
     * @param string[] $deps
     * @return string[]
     */
    private static function without_broken_deps( array $deps ): array {
        $scripts = wp_scripts();
        return array_values(
            array_filter(
                $deps,
                static fn( $handle ) => ! isset( $scripts->registered[ $handle ] ) || self::resolves( $scripts, $handle, [] )
            )
        );
    }

    private static function resolves( \WP_Scripts $scripts, string $handle, array $seen ): bool {
        if ( isset( $seen[ $handle ] ) ) {
            return true;
        }
        if ( ! isset( $scripts->registered[ $handle ] ) ) {
            return false;
        }
        $seen[ $handle ] = true;
        foreach ( $scripts->registered[ $handle ]->deps as $dep ) {
            if ( ! self::resolves( $scripts, $dep, $seen ) ) {
                return false;
            }
        }
        return true;
    }

    /**
     * Attach the domain locale data to the classic libs script; wp.i18n shares it with every script.
     * Before WP 7 this is how all Bookster scripts get translations. WP 7 translates the entry modules,
     * but the block editor loads none: its block, bindings and add-on editor scripts are classic scripts,
     * whose JSON files Bookster doesn't ship, and add-ons bundle shared editor code that uses the
     * `bookster` domain. So on WP 7 only the editor gets the inline data.
     * Must be called after enqueue_classic_scripts_and_localize_meta().
     *
     * @param string $domain
     */
    public function add_inline_script_translations( string $domain ) {
        if ( 'en_US' === determine_locale() ) {
            return;
        }
        if ( function_exists( 'wp_set_script_module_translations' ) && ! self::is_block_editor() ) {
            return;
        }

        $translations = ScriptLocaleData::for_domain( $domain );
        if ( empty( $translations ) ) {
            return;
        }

        $locale_data = array_merge(
            [
                '' => [
                    'domain' => $domain,
                ],
            ],
            $translations
        );

        wp_add_inline_script(
            ScriptName::CLASSIC_SCRIPT_LIBS,
            sprintf( 'wp.i18n.setLocaleData( %s, %s );', wp_json_encode( $locale_data ), wp_json_encode( $domain ) ),
            'before'
        );
    }

    /** The hook covers the Customizer's widgets editor too, whose screen isn't a block editor. */
    private static function is_block_editor(): bool {
        if ( doing_action( 'enqueue_block_editor_assets' ) ) {
            return true;
        }
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        return null !== $screen && $screen->is_block_editor();
    }

    private function check_customer_dashboard_preview_appt() {
        if ( is_user_logged_in() ) {
            return;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $customer_id    = isset( $_GET['customerId'] ) ? intval( $_GET['customerId'] ) : 0;
        $appointment_id = isset( $_GET['apptId'] ) ? intval( $_GET['apptId'] ) : 0;
        $preview_code   = isset( $_GET['previewCode'] ) ? sanitize_text_field( wp_unslash( $_GET['previewCode'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ( 0 === $customer_id || 0 === $appointment_id || '' === $preview_code ) {
            return;
        }

        $account_settings = $this->settings_service->get_permissions_settings()['account'];
        if ( true !== $account_settings['enable_guest_booking'] ) {
            return;
        }

        $appointment = $this->appointment_preview_service->get_preview_appt_booking( $appointment_id, $customer_id, $preview_code );
        if ( false === $appointment ) {
            return;
        }

        wp_localize_script(
            ScriptName::CLASSIC_SCRIPT_LIBS,
            self::VAR_PREVIEW_APPT,
            [
                'previewAppt' => $appointment->to_array_for_customer_role( $customer_id ),
            ]
        );
    }

    public function is_prod() {
        return $this->is_prod;
    }
}
