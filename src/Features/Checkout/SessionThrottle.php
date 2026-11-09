<?php
namespace Bookster\Features\Checkout;

use Bookster\Services\LoginThrottleService;

/**
 * New checkout sessions per visitor IP. The session route is public and each new session opens a payment
 * at the provider (a Stripe PaymentIntent), so a loop on it is how card testing starts.
 */
class SessionThrottle {

    public const OPTION_PREFIX = 'bookster_checkout_sessions_';

    /**
     * Counts a new session for this IP in the current window.
     *
     * @return \WP_Error|null A 429 `too_many_sessions` over the limit.
     */
    public static function count_new_session(): ?\WP_Error {
        global $wpdb;
        /**
         * Behind a proxy that hides visitor IPs, every visitor shares one count: raise the limit, or return
         * the visitor's IP from the `bookster_checkout_client_ip` filter.
         *
         * @param array{max_sessions: int, live_time: int} $limits 0 sessions turns the limit off.
         */
        $limits = (array) apply_filters(
            'bookster_checkout_session_rate_limit',
            [
                'max_sessions' => 60,
                'live_time'    => 10 * MINUTE_IN_SECONDS,
            ]
        );
        $max    = max( 0, (int) ( $limits['max_sessions'] ?? 60 ) );
        $live   = max( 1, (int) ( $limits['live_time'] ?? 10 * MINUTE_IN_SECONDS ) );
        if ( 0 === $max ) {
            return null;
        }

        $ip     = (string) apply_filters( 'bookster_checkout_client_ip', LoginThrottleService::get_instance()->get_client_ip() );
        $prefix = self::OPTION_PREFIX . md5( $ip ) . '_';
        $name   = $prefix . (int) floor( time() / $live );
        // This IP's ended windows; other IPs' go with the transaction cleanup task.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name <> %s",
                $wpdb->esc_like( $prefix ) . '%',
                $name
            )
        );
        // One atomic statement, so parallel requests can't each read the same count.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query(
            $wpdb->prepare(
                "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'off')
                ON DUPLICATE KEY UPDATE option_value = option_value + 1",
                $name
            )
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
        if ( $count <= $max ) {
            return null;
        }
        return new \WP_Error(
            'too_many_sessions',
            __( 'Too many payment attempts. Please wait a few minutes and try again.', 'bookster' ),
            [ 'status' => 429 ]
        );
    }

    /** Every IP's count, the current window's too; run by the transaction cleanup task. */
    public static function delete_counts(): void {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like( self::OPTION_PREFIX ) . '%'
            )
        );
    }
}
