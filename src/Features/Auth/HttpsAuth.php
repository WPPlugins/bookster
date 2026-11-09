<?php
namespace Bookster\Features\Auth;

/**
 * Permission callbacks for the routes that hand out app sessions (password login, refresh, QR).
 * Like WP Application Passwords, they need HTTPS unless the site is a local environment,
 * so passwords and tokens never travel in plain text.
 *
 * @parity none
 */
class HttpsAuth {

    /**
     * Filter `bookster_auth_https_required` to override, e.g. behind a proxy that ends TLS
     * without setting the forwarded headers WordPress reads for is_ssl().
     *
     * @return bool
     */
    public static function is_https_required() {
        $required = ! ( is_ssl() || 'local' === wp_get_environment_type() );
        return (bool) apply_filters( 'bookster_auth_https_required', $required );
    }

    /**
     * @return true|\WP_Error
     */
    public static function require_https() {
        if ( ! self::is_https_required() ) {
            return true;
        }
        return new \WP_Error(
            'bookster_https_required',
            __( 'The Bookster app signs in only over HTTPS. Turn on HTTPS for this site to use the app.', 'bookster' ),
            [ 'status' => 403 ]
        );
    }

    /**
     * @return true|\WP_Error
     */
    public static function require_https_and_login() {
        $https = self::require_https();
        return is_wp_error( $https ) ? $https : RestAuth::require_login();
    }
}
