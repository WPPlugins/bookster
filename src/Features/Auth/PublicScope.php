<?php
namespace Bookster\Features\Auth;

/**
 * What non-staff may read of services, agents and locations: the page globals
 * and the `/public` REST routes print the same records for the same user.
 *
 * Private records stay: process presets book them from these lists.
 */
class PublicScope {

    private const AGENT_PERSONAL_FIELDS = [ 'email', 'phone', 'wp_user_id', 'wp_user_display_name' ];

    public static function is_staff(): bool {
        foreach ( Caps::STAFF_CAPS as $cap ) {
            if ( current_user_can( $cap ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Services, agents or locations as arrays.
     *
     * @param array[] $rows
     * @return array[]
     */
    public static function records( array $rows ): array {
        if ( self::is_staff() ) {
            return $rows;
        }
        return array_values(
            array_filter(
                $rows,
                function( $row ) {
                    return ! empty( $row['activated'] );
                }
            )
        );
    }

    /**
     * @param array[] $categories Each with a `services` list.
     * @return array[]
     */
    public static function services_by_category( array $categories ): array {
        if ( self::is_staff() ) {
            return $categories;
        }
        return array_map(
            function( $category ) {
                $category['services'] = self::records( $category['services'] ?? [] );
                return $category;
            },
            $categories
        );
    }

    /**
     * @param array[] $agents
     * @return array[]
     */
    public static function agents( array $agents ): array {
        if ( self::is_staff() ) {
            return $agents;
        }
        return array_map(
            function( $agent ) {
                return array_diff_key( $agent, array_flip( self::AGENT_PERSONAL_FIELDS ) );
            },
            self::records( $agents )
        );
    }
}
