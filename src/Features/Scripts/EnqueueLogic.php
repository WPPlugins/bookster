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
        wp_enqueue_style( ScriptName::STYLE_BOOKSTER_FONT );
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
        $script_deps = [ 'react', 'react-dom', 'wp-hooks', 'wp-i18n', 'wp-date' ];
        $script_deps = apply_filters( 'bookster_scripts_dependencies', $script_deps );
        wp_register_script( ScriptName::CLASSIC_SCRIPT_LIBS, '', $script_deps, BOOKSTER_VERSION, true );
        wp_enqueue_script( ScriptName::CLASSIC_SCRIPT_LIBS );

        $this->localize_service->localize_public_data();
        $this->localize_service->localize_meta();
        $this->localize_service->localize_addons();

        do_action( 'bookster_after_localize_meta', $this->is_prod );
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
