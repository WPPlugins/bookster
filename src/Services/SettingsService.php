<?php
namespace Bookster\Services;

use Bookster\Features\Constants\SettingsData;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Auth\AuthFns;
use Bookster\Features\Auth\Caps;
use Bookster\Features\Auth\Roles;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Services\EmailsService;
use Bookster\Services\AuthService;


/**
 * Settings Service
 *
 * @method static SettingsService get_instance()
 */
class SettingsService extends BaseService {
    use SingletonTrait;

    public const CORE_SETTINGS_GENERAL_OPTION     = 'bookster_core_settings_general';
    public const CORE_SETTINGS_SCHEDULE_OPTION    = 'bookster_core_settings_schedule';
    public const CORE_SETTINGS_PERMISSIONS_OPTION = 'bookster_core_settings_permissions';
    public const CORE_SETTINGS_HOLIDAYS_OPTION    = 'bookster_core_settings_holidays';
    public const CORE_SETTINGS_PAYMENT_OPTION     = 'bookster_core_settings_payment';
    public const CORE_SETTINGS_CUSTOMIZE_OPTION   = 'bookster_core_settings_customize';

    public const CORE_NOTICE_OPTION      = 'bookster_core_notice';
    public const CORE_INTRO_STATE_OPTION = 'bookster_core_intro_state';

    private $public_data;
    private $manager_data;

    private function load_data() {
        $general_settings     = $this->get_general_settings();
        $schedule_settings    = $this->get_schedule_settings();
        $holidays_settings    = $this->get_holidays_settings();
        $permissions_settings = $this->get_permissions_settings();
        $payment_settings     = $this->get_payment_settings();
        $notice_settings      = $this->get_notice_settings();
        $customize_settings   = $this->get_customize_settings();

        $this->public_data = [
            'generalSettings'     => $general_settings,
            'scheduleSettings'    => $schedule_settings,
            'holidaysSettings'    => $holidays_settings,
            'permissionsSettings' => $permissions_settings,
            'paymentSettings'     => $payment_settings,
            'customizeSettings'   => $customize_settings,

            'paymentGateway'      => [
                'later' => true === $payment_settings['payment-later']['enabled'] ? PaymentGatewayEnum::LATER : null,
                'now'   => null,
            ],
        ];

        $this->manager_data = [
            'generalSettings'     => $general_settings,
            'scheduleSettings'    => $schedule_settings,
            'holidaysSettings'    => $holidays_settings,
            'permissionsSettings' => $permissions_settings,
            'paymentSettings'     => $payment_settings,
            'noticeSettings'      => $notice_settings,
            'customizeSettings'   => $customize_settings,
        ];

        $this->public_data  = apply_filters( 'bookster_public_data', $this->public_data );
        $this->manager_data = apply_filters( 'bookster_manager_data', $this->manager_data );
    }

    public function get_public_data() {
        if ( ! $this->public_data ) {
            $this->load_data();
        }

        return $this->public_data;
    }

    public function get_manager_data() {
        if ( ! $this->manager_data ) {
            $this->load_data();
        }

        return $this->manager_data;
    }

    public function update_general_settings( $settings ) {
        update_option( self::CORE_SETTINGS_GENERAL_OPTION, $settings );
    }

    public function update_schedule_settings( $settings ) {
        update_option( self::CORE_SETTINGS_SCHEDULE_OPTION, $settings );
    }

    public function update_permissions_settings( $settings ) {
        update_option( self::CORE_SETTINGS_PERMISSIONS_OPTION, $settings );
        AuthFns::update_role_caps( Roles::AGENT_ROLE, Caps::get_agent_caps() );
    }

    public function update_payment_settings( $settings ) {
        update_option( self::CORE_SETTINGS_PAYMENT_OPTION, $settings );
    }

    public function update_holidays_settings( $settings ) {
        update_option( self::CORE_SETTINGS_HOLIDAYS_OPTION, $settings );
    }

    public function update_notice_settings( $notice_settings ) {
        update_option( self::CORE_NOTICE_OPTION, $notice_settings );
    }

    public function update_customize_settings( $customize ) {
        update_option( self::CORE_SETTINGS_CUSTOMIZE_OPTION, $customize );
    }

    public function get_intro_state() {
        return get_option(
            self::CORE_INTRO_STATE_OPTION,
            [
                'skipped'   => false,
                'completed' => false,
            ]
        );
    }

    public function need_to_run_intro() {
        $intro_state = $this->get_intro_state();

        return ! $intro_state['skipped'] && ! $intro_state['completed'];
    }

    public function update_intro_state( $args ) {
        update_option(
            self::CORE_INTRO_STATE_OPTION,
            [
                'skipped'   => $args['skipped'] ?? false,
                'completed' => $args['completed'] ?? false,
            ]
        );
    }

    private function get_general_settings() {
        return array_replace_recursive(
            SettingsData::DEFAULT_GENERAL_SETTINGS,
            get_option( self::CORE_SETTINGS_GENERAL_OPTION, [] )
        );
    }

    private function get_schedule_settings() {
        $schedule_settings_option = get_option( self::CORE_SETTINGS_SCHEDULE_OPTION, [] );
        if ( count( $schedule_settings_option ) > 0 ) {
            return $schedule_settings_option;
        }
        return array_replace_recursive(
            [ 'weekly' => SettingsData::DEFAULT_WEEKLY_SETTINGS ],
            $schedule_settings_option
        );
    }

    public function get_permissions_settings() {
        return array_replace_recursive(
            SettingsData::DEFAULT_PERMISSION_SETTINGS,
            get_option( self::CORE_SETTINGS_PERMISSIONS_OPTION, [] )
        );
    }

    private function get_payment_settings() {
        return array_replace_recursive(
            SettingsData::DEFAULT_PAYMENT_SETTINGS,
            get_option( self::CORE_SETTINGS_PAYMENT_OPTION, [] )
        );
    }

    private function get_holidays_settings() {
        return array_replace_recursive(
            SettingsData::get_default_holidays_settings(),
            get_option( self::CORE_SETTINGS_HOLIDAYS_OPTION, [] )
        );
    }

    private function get_notice_settings() {
        $notice_option = get_option( self::CORE_NOTICE_OPTION, [] );

        $email_test = get_bloginfo( 'admin_email' );
        if ( is_user_logged_in() ) {
            $current_user_email  = AuthService::get_instance()->get_wp_user_info()['email'];
            $current_user_id     = get_current_user_id();
            $bookster_email_test = get_user_meta( $current_user_id, 'bookster_email_test', true );

            $email_test = '' !== $bookster_email_test && $bookster_email_test !== $current_user_email ? $bookster_email_test : $current_user_email;
        }

        $notice_option['notice_email_test'] = $email_test;

        return array_replace_recursive(
            SettingsData::get_default_notice_settings(),
            $notice_option
        );
    }

    private function get_customize_settings() {
        return array_replace_recursive(
            SettingsData::DEFAULT_CUSTOMIZE_SETTINGS,
            get_option( self::CORE_SETTINGS_CUSTOMIZE_OPTION, [] )
        );
    }
}
