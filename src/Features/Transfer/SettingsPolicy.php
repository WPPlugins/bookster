<?php
namespace Bookster\Features\Transfer;

use Bookster\Initialize;

/**
 * Which options a site export may carry, and which parts of them stay with each site.
 *
 * Options not listed here are never exported: licenses, API tokens, webhooks,
 * payment gateway credentials, setup wizard state, logs.
 *
 * A private path is removed on export, and on import the target keeps its own value there.
 * It covers secrets, and also account- or site-bound values (a connected Google client,
 * an SMS sender account, a page ID, manager contacts, a media URL on the source site)
 * that would break or leak if copied to another site.
 */
class SettingsPolicy {

    /** `requires` value for Pro-only options. Pro code always loads, so a class check is not enough. */
    public const REQUIRES_PRO = 'pro';

    /**
     * Allowed options: name => [ 'requires' => class that must exist (add-on active), 'private' => dot paths ].
     * An optional 'public' list of top-level keys makes the option allowlist-only: every other key is private.
     */
    public const OPTIONS = [
        'bookster_core_settings_general'     => [
            'requires' => null,
            'private'  => [],
        ],
        'bookster_core_settings_schedule'    => [
            'requires' => null,
            'private'  => [],
        ],
        'bookster_core_settings_permissions' => [
            'requires' => null,
            'private'  => [ 'customer_dashboard_page_id' ],
        ],
        'bookster_core_settings_holidays'    => [
            'requires' => null,
            'private'  => [],
        ],
        // Currency, price format and pay later only. A payment method must be connected on each site.
        'bookster_core_settings_payment'     => [
            'requires' => null,
            'private'  => [],
            'public'   => [ 'currency', 'currency_symbol', 'currency_position', 'thousand_separator', 'decimal_separator', 'number_of_decimals', 'payment-later' ],
        ],
        'bookster_core_settings_customize'   => [
            'requires' => null,
            'private'  => [],
        ],
        'bookster_core_settings_email'       => [
            'requires' => null,
            'private'  => [ 'general_options.sender_name', 'general_options.sender_email', 'manager_email' ],
        ],
        'bookster_pro_features_settings'     => [
            'requires' => self::REQUIRES_PRO,
            'private'  => [ 'recaptcha', 'socialLogin', 'brand.logoUrl' ],
        ],
        'bookster_core_settings_twilio'      => [
            'requires' => 'Bookster_Twilio\Services\TwilioSettingsService',
            'private'  => [ 'general_options', 'manager_phone_number' ],
        ],
        'bookster_google_settings'           => [
            'requires' => 'Bookster_Google\Services\GoogleSettingsService',
            'private'  => [ 'connect', 'calendar.is_enabled', 'calendar.two_way_sync', 'meet' ],
        ],
        'bookster_template_settings'         => [
            'requires' => 'Bookster_Template\Services\TemplateSettingsService',
            'private'  => [],
        ],
        'bookster_process_settings'          => [
            'requires' => 'Bookster_Process\Services\BookingProcessSettingsService',
            'private'  => [],
        ],
        'bookster_tax_settings'              => [
            'requires' => 'Bookster_Taxation\Services\TaxesService',
            'private'  => [],
        ],
        'bookster_reminder_settings'         => [
            'requires' => 'Bookster_Reminder\Services\ReminderService',
            'private'  => [],
        ],
        'bookster_extra_customize_settings'  => [
            'requires' => 'Bookster_Extra_Options\Services\ExtrasService',
            'private'  => [],
        ],
    ];

    public static function is_allowed( string $option ): bool {
        return isset( self::OPTIONS[ $option ] );
    }

    /**
     * @return string[] Allowed option names whose add-on is active.
     */
    public static function available_options(): array {
        $options = [];
        foreach ( self::OPTIONS as $option => $policy ) {
            if ( self::is_requirement_met( $policy['requires'] ) ) {
                $options[] = $option;
            }
        }
        return $options;
    }

    /**
     * True when the option is allowed and its add-on is active here.
     *
     * @param string $option
     */
    public static function is_available( string $option ): bool {
        return self::is_allowed( $option ) && self::is_requirement_met( self::OPTIONS[ $option ]['requires'] );
    }

    /**
     * @param string|null $requires
     */
    private static function is_requirement_met( $requires ): bool {
        if ( null === $requires ) {
            return true;
        }
        if ( self::REQUIRES_PRO === $requires ) {
            return Initialize::get_instance()->is_pro_activated;
        }
        return class_exists( $requires );
    }

    /**
     * The exportable part of an option value.
     *
     * @param  string $option
     * @param  mixed  $value
     * @return mixed  Null when the option is not allowed.
     */
    public static function strip( string $option, $value ) {
        if ( ! self::is_allowed( $option ) ) {
            return null;
        }
        if ( ! is_array( $value ) ) {
            return $value;
        }
        if ( isset( self::OPTIONS[ $option ]['public'] ) ) {
            $value = array_intersect_key( $value, array_flip( self::OPTIONS[ $option ]['public'] ) );
        }
        foreach ( self::OPTIONS[ $option ]['private'] as $path ) {
            self::unset_path( $value, explode( '.', $path ) );
        }
        return $value;
    }

    /**
     * The value to save on the target: the imported value, with the target's private parts kept.
     *
     * @param  string $option
     * @param  mixed  $incoming Value from the export file.
     * @param  mixed  $current  Value on the target site (false when unset).
     * @return mixed  Null when the option is not allowed.
     */
    public static function merge( string $option, $incoming, $current ) {
        $value = self::strip( $option, $incoming );
        if ( ! is_array( $value ) || ! is_array( $current ) ) {
            return $value;
        }
        if ( isset( self::OPTIONS[ $option ]['public'] ) ) {
            $value = array_replace( $value, array_diff_key( $current, array_flip( self::OPTIONS[ $option ]['public'] ) ) );
        }
        foreach ( self::OPTIONS[ $option ]['private'] as $path ) {
            $segments = explode( '.', $path );
            if ( self::has_path( $current, $segments ) ) {
                self::set_path( $value, $segments, self::get_path( $current, $segments ) );
            }
        }
        return $value;
    }

    private static function unset_path( array &$data, array $segments ): void {
        $key = array_shift( $segments );
        if ( ! array_key_exists( $key, $data ) ) {
            return;
        }
        if ( empty( $segments ) ) {
            unset( $data[ $key ] );
            return;
        }
        if ( is_array( $data[ $key ] ) ) {
            self::unset_path( $data[ $key ], $segments );
        }
    }

    private static function has_path( array $data, array $segments ): bool {
        foreach ( $segments as $key ) {
            if ( ! is_array( $data ) || ! array_key_exists( $key, $data ) ) {
                return false;
            }
            $data = $data[ $key ];
        }
        return true;
    }

    /**
     * @param  array    $data
     * @param  string[] $segments
     * @return mixed
     */
    private static function get_path( array $data, array $segments ) {
        foreach ( $segments as $key ) {
            $data = $data[ $key ];
        }
        return $data;
    }

    /**
     * @param array    $data
     * @param string[] $segments
     * @param mixed    $value
     */
    private static function set_path( array &$data, array $segments, $value ): void {
        $key = array_shift( $segments );
        if ( empty( $segments ) ) {
            $data[ $key ] = $value;
            return;
        }
        if ( ! isset( $data[ $key ] ) || ! is_array( $data[ $key ] ) ) {
            $data[ $key ] = [];
        }
        self::set_path( $data[ $key ], $segments, $value );
    }
}
