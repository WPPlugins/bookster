<?php
namespace Bookster\Features\Auth;

use Bookster\Services\JwtService;

/**
 * Signs in the mobile app's Bearer access token for Bookster routes, before their permission checks run.
 * A Bearer token that is not one of ours is left alone, so the cookie session still applies.
 *
 * @parity none
 */
class BearerAuth {

    private const NAMESPACE_PREFIX = '/bookster/v1/';

    private const SKIPPED_PREFIXES = [ '/bookster/v1/external/', '/bookster/v1/auth/token/' ];

    private const CAPS_DENIED_TO_TOKENS = [ Caps::MANAGE_SHOP_SETTINGS_CAP, Caps::MANAGE_AGENT_SETTINGS_CAP ];
    private const TOKEN_CAP_PREFIX      = 'bookster_';

    /** @var int|null */
    private static $token_user_id = null;

    /**
     * @param  mixed            $result
     * @param  \WP_REST_Server  $server
     * @param  \WP_REST_Request $request
     * @return mixed
     */
    public static function authenticate_request( $result, $server, $request ) {
        if ( null !== $result || ! self::is_covered_route( $request->get_route() ) ) {
            return $result;
        }

        $raw_token   = RestAuth::extract_bearer_token( $request );
        $jwt_service = JwtService::get_instance();
        if ( empty( $raw_token ) || ! $jwt_service->is_own_access_token( $raw_token ) ) {
            return $result;
        }

        $user = $jwt_service->verify_access_token( $raw_token );
        if ( is_wp_error( $user ) ) {
            return $user;
        }

        wp_set_current_user( $user->ID );
        self::$token_user_id = (int) $user->ID;
        add_filter( 'user_has_cap', [ self::class, 'limit_token_caps' ], 10, 4 );
        return $result;
    }

    /**
     * @param  array    $allcaps
     * @param  string[] $caps
     * @param  array    $args
     * @param  \WP_User $user
     * @return array
     */
    public static function limit_token_caps( $allcaps, $caps, $args, $user ) {
        if ( (int) $user->ID !== self::$token_user_id ) {
            return $allcaps;
        }
        return self::token_caps( $allcaps );
    }

    /**
     * Keeps `read` and Bookster's own caps. An administrator's app token signs in on every Bookster
     * route, and would otherwise keep WordPress admin caps there (plugins, licenses).
     *
     * @param  array<string, bool> $allcaps
     * @return array<string, bool>
     */
    public static function token_caps( array $allcaps ): array {
        $kept = [];
        foreach ( $allcaps as $cap => $granted ) {
            $cap = (string) $cap;
            if ( 'read' === $cap || ( 0 === strpos( $cap, self::TOKEN_CAP_PREFIX ) && ! in_array( $cap, self::CAPS_DENIED_TO_TOKENS, true ) ) ) {
                $kept[ $cap ] = $granted;
            }
        }
        return $kept;
    }

    /**
     * @param  string $route
     * @return bool
     */
    private static function is_covered_route( $route ) {
        $route = strtolower( untrailingslashit( (string) $route ) ) . '/';
        if ( 0 !== strpos( $route, self::NAMESPACE_PREFIX ) ) {
            return false;
        }
        foreach ( self::SKIPPED_PREFIXES as $skipped_prefix ) {
            if ( 0 === strpos( $route, $skipped_prefix ) ) {
                return false;
            }
        }
        return true;
    }
}
