<?php
namespace Bookster\Services;

use Bookster\Features\Order\OrderKinds;
use Bookster\Features\Constants\SettingsData;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Auth\AgentPermissions;
use Bookster\Features\Auth\AuthFns;
use Bookster\Features\Auth\Caps;
use Bookster\Features\Auth\Roles;
use Bookster\Features\Enums\BookStatusEnum;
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
    /** @var bool */
    private $loading = false;

    /** @var EmailSettingsService */
    private $email_settings_service;

    /** General settings keys only the admin app reads. */
    private const ADMIN_ONLY_GENERAL_KEYS = [ 'show_feature_tips' ];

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
            // Admin-only preferences stay out of the payload every booking form loads.
            'generalSettings'            => array_diff_key( $general_settings, array_flip( self::ADMIN_ONLY_GENERAL_KEYS ) ),
            'scheduleSettings'           => $schedule_settings,
            'holidaysSettings'           => $holidays_settings,
            'permissionsSettings'        => $permissions_settings,
            'paymentSettings'            => $payment_settings,
            'customizeSettings'          => $customize_settings,
            'licenseInfo'                => $public_license_info,

            'paymentGateway'             => [
                'later'   => $this->is_pay_later_enabled() ? PaymentGatewayEnum::LATER : null,
                'now'     => null,
                'choices' => [],
            ],

            'agentBookingEditableFields' => $this->get_agent_booking_editable_fields(),
            // An object even when empty, so the client reads it by kind.
            'orderKinds'                 => (object) OrderKinds::registered(),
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
            'dismissedTips'       => $this->get_dismissed_tips(),
        ];

        // Before `init`, a filter that reads the data it is building must not see it forgotten and rebuild it.
        $this->loading = true;
        try {
            $this->public_data  = apply_filters( 'bookster_public_data', $this->public_data );
            $this->manager_data = apply_filters( 'bookster_manager_data', $this->manager_data );
        } finally {
            $this->loading = false;
        }
    }

    public function get_public_data() {
        if ( ! $this->public_data ) {
            $this->load_data();
        }

        $public_data = $this->public_data;
        $this->forget_before_init();
        return $public_data;
    }

    public function get_manager_data() {
        if ( ! $this->manager_data ) {
            $this->load_data();
        }

        $manager_data = $this->manager_data;
        $this->forget_before_init();
        return $manager_data;
    }

    /** Add-ons hook the data filters and register gateways while plugins load; a read before `init` must not keep a copy without them. */
    private function forget_before_init(): void {
        if ( ! $this->loading && ! did_action( 'init' ) ) {
            $this->public_data  = null;
            $this->manager_data = null;
        }
    }

    /**
     * Addon hints the current user hid. Stored in WordPress core's
     * `dismissed_wp_pointers` user meta (written by the `dismiss-wp-pointer` ajax action).
     *
     * @return string[]
     */
    private function get_dismissed_tips(): array {
        $dismissed = explode( ',', (string) get_user_meta( get_current_user_id(), 'dismissed_wp_pointers', true ) );
        return array_values( array_filter( $dismissed, static fn( $pointer ) => 0 === strpos( $pointer, 'bookster_tips_' ) ) );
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

    /**
     * Booking fields agents may edit from the appointment drawer. The agent app picks the same list.
     *
     * @return string[]
     */
    /**
     * @return string Status of a new booking that sends none: the site default, pending when unset.
     */
    public function get_default_book_status(): string {
        $status = $this->get_public_data()['generalSettings']['default_appointment_status'] ?? BookStatusEnum::PENDING;
        return in_array( $status, [ BookStatusEnum::PENDING, BookStatusEnum::APPROVED ], true ) ? $status : BookStatusEnum::PENDING;
    }

    public function get_agent_booking_editable_fields(): array {
        /**
         * @param string[] $fields
         */
        $fields = (array) apply_filters( 'bookster_agent_booking_editable_fields', AgentPermissions::BOOKING_EDITABLE_FIELDS );
        return array_values( array_unique( array_merge( AgentPermissions::BOOKING_IDENTIFIERS, $fields ) ) );
    }

    /**
     * Keys the caller leaves out keep their saved value: the setup wizard and the General tab each send only the
     * keys they edit.
     *
     * @param array $settings
     */
    public function update_general_settings( $settings ) {
        update_option( self::CORE_SETTINGS_GENERAL_OPTION, array_merge( (array) get_option( self::CORE_SETTINGS_GENERAL_OPTION, [] ), $settings ) );
    }

    public function update_schedule_settings( $settings ) {
        update_option( self::CORE_SETTINGS_SCHEDULE_OPTION, $settings );
    }

    public function update_permissions_settings( $settings ) {
        update_option( self::CORE_SETTINGS_PERMISSIONS_OPTION, $settings );
        // Role caps derive from these settings; drop the cached copy so they read the saved values.
        $this->public_data  = null;
        $this->manager_data = null;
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

    /**
     * Writes the WordPress site timezone from an IANA name or a numeric UTC offset ("5.5").
     *
     * @param string $timezone
     * @return bool false when the value is neither.
     */
    public function update_site_timezone( $timezone ) {
        $timezone = (string) $timezone;
        if ( is_numeric( $timezone ) ) {
            $offset = (float) $timezone;
            if ( $offset < -12 || $offset > 14 ) {
                return false;
            }
            update_option( 'timezone_string', '' );
            update_option( 'gmt_offset', $offset );
            return true;
        }
        if ( ! in_array( $timezone, timezone_identifiers_list( \DateTimeZone::ALL_WITH_BC ), true ) ) {
            return false;
        }
        update_option( 'timezone_string', $timezone );
        update_option( 'gmt_offset', '' );
        return true;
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
        $stored = get_option( self::CORE_SETTINGS_PERMISSIONS_OPTION, [] );
        $stored = is_array( $stored ) ? $stored : [];

        return AgentPermissions::resolve_settings(
            array_replace_recursive( SettingsData::DEFAULT_PERMISSION_SETTINGS, $stored ),
            $stored
        );
    }

    /** Read from the saved setting, not the public data: Pay later's switch is checked while that data is built. */
    public function is_pay_later_enabled(): bool {
        return true === ( $this->get_payment_settings()['payment-later']['enabled'] ?? null );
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
