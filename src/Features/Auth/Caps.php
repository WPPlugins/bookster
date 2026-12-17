<?php
namespace Bookster\Features\Auth;

use Bookster\Services\SettingsService;

/**
 * Bookster Capabilities
 */
class Caps {
    public const MANAGE_SHOP_SETTINGS_CAP = 'bookster_manage_shop_settings';
    public const MANAGE_SHOP_RECORDS_CAP  = 'bookster_manage_shop_records';

    public const MANAGE_AGENT_SETTINGS_CAP = 'bookster_manage_agent_settings';
    public const MANAGE_AGENT_RECORDS_CAP  = 'bookster_manage_agent_records';
    public const MANAGE_AGENT_PROFILE_CAP  = 'bookster_manage_agent_profile';

    public const STAFF_CAPS = [ self::MANAGE_SHOP_RECORDS_CAP, self::MANAGE_AGENT_RECORDS_CAP ];

    public const AGENT_EDIT_APPOINTMENT_CAP     = 'bookster_agent_edit_appointment';
    public const AGENT_MOVE_APPOINTMENT_CAP     = 'bookster_agent_move_appointment';
    public const AGENT_REASSIGN_APPOINTMENT_CAP = 'bookster_agent_reassign_appointment';

    public static function get_agent_caps() {
        $caps = [
            self::MANAGE_AGENT_RECORDS_CAP => true,
            self::MANAGE_AGENT_PROFILE_CAP => true,
            'read'                         => true,
        ];

        $settings                                = SettingsService::get_instance()->get_manager_data()['permissionsSettings'];
        $caps[ self::MANAGE_AGENT_SETTINGS_CAP ] = true === $settings['agents_allow_edit_settings'] ? true : false;
        $caps                                    = array_merge( $caps, AgentPermissions::caps_from_settings( $settings ) );

        return apply_filters( 'bookster_agent_capabilities', $caps );
    }

    /**
     * Agent appointment caps the current user holds. Managers hold all of them.
     *
     * @return string[]
     */
    public static function current_agent_appointment_caps(): array {
        $caps = [ self::AGENT_EDIT_APPOINTMENT_CAP, self::AGENT_MOVE_APPOINTMENT_CAP, self::AGENT_REASSIGN_APPOINTMENT_CAP ];
        if ( current_user_can( self::MANAGE_SHOP_RECORDS_CAP ) ) {
            return $caps;
        }
        return array_values( array_filter( $caps, 'current_user_can' ) );
    }

    public static function get_manager_additional_caps() {
        return [
            self::MANAGE_SHOP_SETTINGS_CAP => true,
            self::MANAGE_SHOP_RECORDS_CAP  => true,
        ];
    }

    public static function get_manager_caps() {
        $editor = get_role( 'editor' );
        $caps   = array_merge(
            $editor ? $editor->capabilities : [],
            [
                'manage_categories'  => true,
                'manage_links'       => true,
                'moderate_comments'  => true,
                'upload_files'       => true,
                'export'             => true,
                'import'             => true,
                'list_users'         => true,
                'edit_theme_options' => true,
            ],
            self::get_manager_additional_caps()
        );

        return apply_filters( 'bookster_manager_capabilities', $caps );
    }

    public static function get_current_user_caps() {
        if ( ! is_user_logged_in() ) {
            return [];
        }

        $user = wp_get_current_user();
        // A role stores off caps as `false` (`add_role()` with `get_agent_caps()`); the client must not read them as held.
        $all_caps = array_keys( array_filter( $user->allcaps ) );

        // Grant manager caps to super admins on multisite
        if ( is_multisite() && is_super_admin( $user->ID ) ) {
            $manager_caps = array_keys( array_filter( array_merge( self::get_manager_additional_caps(), self::get_agent_caps() ) ) );
            $all_caps     = array_unique( array_merge( $all_caps, $manager_caps ) );
        }

        return array_values( $all_caps );
    }
}
