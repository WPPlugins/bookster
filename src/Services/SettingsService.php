<?php
namespace Bookster\Services;

use Bookster\Features\Constants\SettingsData;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Auth\AuthFns;
use Bookster\Features\Auth\Caps;
use Bookster\Features\Auth\Roles;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\License\LicenseHelper;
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

    public const SETUP_WIZARD_COMPLETED_OPTION   = 'bookster_setup_wizard_completed';
    public const SETUP_WIZARD_SKIPPED_OPTION     = 'bookster_setup_wizard_skipped';
    public const SETUP_WIZARD_REDIRECT_TRANSIENT = 'bookster_setup_wizard_redirect';

    private $public_data;
    private $manager_data;

    /** @var EmailSettingsService */
    private $email_settings_service;

    protected function __construct() {
        $this->email_settings_service = EmailSettingsService::get_instance();
    }

    private function load_data() {
        $general_settings                      = $this->get_general_settings();
        $schedule_settings                     = $this->get_schedule_settings();
        $holidays_settings                     = $this->get_holidays_settings();
        $permissions_settings                  = $this->get_permissions_settings();
        $payment_settings                      = $this->get_payment_settings();
        $customize_settings                    = $this->get_customize_settings();
        $customize_settings['content']['help'] = wp_kses_post( $customize_settings['content']['help'] );
        $email_settings                        = $this->email_settings_service->get_email_settings();
        $license_info                          = LicenseHelper::get_license_info();
        $public_license_info                   = LicenseHelper::get_public_license_info( $license_info );

        $this->public_data = [
            'generalSettings'     => $general_settings,
            'scheduleSettings'    => $schedule_settings,
            'holidaysSettings'    => $holidays_settings,
            'permissionsSettings' => $permissions_settings,
            'paymentSettings'     => $payment_settings,
            'customizeSettings'   => $customize_settings,
            'licenseInfo'         => $public_license_info,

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
            'customizeSettings'   => $customize_settings,
            'emailSettings'       => $email_settings,
            'licenseInfo'         => $license_info,
            'timezoneOptions'     => $this->get_timezone_options(),
            'wpTimezone'          => $this->get_current_wp_timezone(),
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

    /** Use filter, allow multiple addons to enable/customize core features */
    public function get_core_features() {
        $features = [
            'flags' => [
                'displayFields' => false,
            ],
            'brand' => [
                'logoUrl'      => null,
                'recordLabels' => [
                    'service'   => __( 'Service', 'bookster' ),
                    'services'  => __( 'Services', 'bookster' ),
                    'agent'     => __( 'Agent', 'bookster' ),
                    'agents'    => __( 'Agents', 'bookster' ),
                    'customer'  => __( 'Customer', 'bookster' ),
                    'customers' => __( 'Customers', 'bookster' ),
                    'location'  => __( 'Location', 'bookster' ),
                    'locations' => __( 'Locations', 'bookster' ),
                ],
            ],
        ];

        return apply_filters( 'bookster_core_features', $features );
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

    public function update_customize_settings( $customize ) {
        update_option( self::CORE_SETTINGS_CUSTOMIZE_OPTION, $customize );
    }

    public function is_setup_wizard_completed() {
        return (bool) get_option( self::SETUP_WIZARD_COMPLETED_OPTION, false );
    }

    public function mark_setup_wizard_completed() {
        update_option( self::SETUP_WIZARD_COMPLETED_OPTION, time() );
    }

    public function skip_setup_wizard() {
        InAppNotificationService::reset_system_notice_for_all_admins( 'wizard' );
        update_option( self::SETUP_WIZARD_SKIPPED_OPTION, time() );
    }

    public function is_setup_wizard_skipped() {
        return (bool) get_option( self::SETUP_WIZARD_SKIPPED_OPTION, false );
    }


    public function should_show_setup_wizard_notice() {
        return $this->is_setup_wizard_skipped() && ! $this->is_setup_wizard_completed();
    }


    private function get_timezone_options() {
        $groups = [];

        // ---- IANA timezone identifiers grouped by region ----
        $by_region = [];
        foreach ( timezone_identifiers_list() as $tz_id ) {
            $parts  = explode( '/', $tz_id, 2 );
            $region = $parts[0];
            $label  = str_replace( '_', ' ', $parts[1] ?? $tz_id );

            $by_region[ $region ][] = [
                'value' => $tz_id,
                'label' => $label,
            ];
        }

        $region_order = [
            'Africa',
            'America',
            'Antarctica',
            'Arctic',
            'Asia',
            'Atlantic',
            'Australia',
            'Europe',
            'Indian',
            'Pacific',
        ];

        foreach ( $region_order as $region ) {
            if ( ! empty( $by_region[ $region ] ) ) {
                $groups[] = [
                    'group'   => $region,
                    'options' => $by_region[ $region ],
                ];
            }
        }

        // Single GMT entry (matching WordPress behavior)
        $groups[] = [
            'group'   => 'UTC',
            'options' => [
                [
                    'value' => 'UTC',
                    'label' => 'UTC',
                ],
            ],
        ];

        // ---- Manual UTC offsets ----
        $manual = [];
        for ( $i = -12; $i <= 14; $i++ ) {
            $manual[] = [
                'value' => (string) $i,
                'label' => sprintf( 'UTC%+d', $i ),
            ];

            if ( $i > -12 && $i < 14 ) {
                $manual[] = [
                    'value' => (string) ( $i + 0.5 ),
                    'label' => sprintf( 'UTC%+d:30', $i ),
                ];
            }
        }
        $groups[] = [
            'group'   => 'Manual Offsets',
            'options' => $manual,
        ];

        return $groups;
    }

    private function get_current_wp_timezone() {
        $current = get_option( 'timezone_string' );

        if ( empty( $current ) ) {
            $current = (string) get_option( 'gmt_offset' );
        }

        return $current;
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

    private function get_customize_settings() {
        return array_replace_recursive(
            SettingsData::get_default_customize_settings(),
            get_option( self::CORE_SETTINGS_CUSTOMIZE_OPTION, [] )
        );
    }
}
