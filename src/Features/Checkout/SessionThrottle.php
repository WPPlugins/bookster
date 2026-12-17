<?php
namespace Bookster\Features\Checkout;

use Bookster\Services\LoginThrottleService;

/**
 * New checkout sessions, and quotes, per visitor IP. The session route is public and each new session opens a payment
 * at the provider (a Stripe PaymentIntent), so a loop on it is how card testing starts.
 */
class SessionThrottle {

    public const OPTION_PREFIX = 'bookster_checkout_sessions_';
    /** Quotes count apart from sessions: a price check opens nothing at the provider and must not use up the payment allowance. */
    public const QUOTE_OPTION_PREFIX = 'bookster_checkout_quotes_';

    /**
     * Counts a new session for this IP in the current window.
     *
     * @return \WP_Error|null A 429 `too_many_sessions` over the limit.
     */
    public static function count_new_session(): ?\WP_Error {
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
        return self::count(
            self::OPTION_PREFIX,
            (int) ( $limits['max_sessions'] ?? 60 ),
            (int) ( $limits['live_time'] ?? 10 * MINUTE_IN_SECONDS ),
            new \WP_Error(
                'too_many_sessions',
                __( 'Too many payment attempts. Please wait a few minutes and try again.', 'bookster' ),
                [ 'status' => 429 ]
            )
        );
    }

    /**
     * Counts a `checkout/quote` call for this IP in the current window.
     *
     * @return \WP_Error|null A 429 `too_many_quotes` over the limit.
     */
    public static function count_quote(): ?\WP_Error {
        /**
         * @param array{max_quotes: int, live_time: int} $limits 0 quotes turns the limit off.
         */
        $limits = (array) apply_filters(
            'bookster_checkout_quote_rate_limit',
            [
                'max_quotes' => 300,
                'live_time'  => 10 * MINUTE_IN_SECONDS,
            ]
        );
        return self::count(
            self::QUOTE_OPTION_PREFIX,
            (int) ( $limits['max_quotes'] ?? 300 ),
            (int) ( $limits['live_time'] ?? 10 * MINUTE_IN_SECONDS ),
            new \WP_Error(
                'too_many_quotes',
                __( 'Too many price checks. Please wait a few minutes and try again.', 'bookster' ),
                [ 'status' => 429 ]
            )
        );
    }

    /**
     * Counts one call for this IP in the current window. Add-ons use their own prefix and add it to
     * `bookster_throttle_option_prefixes`, so the cleanup task deletes their rows too.
     *
     * @param string    $option_prefix
     * @param int       $max     0 turns the limit off.
     * @param int       $live    Window length in seconds.
     * @param \WP_Error $refused Returned over the limit.
     */
    public static function count( string $option_prefix, int $max, int $live, \WP_Error $refused ): ?\WP_Error {
        global $wpdb;
        $max  = max( 0, $max );
        $live = max( 1, $live );
        if ( 0 === $max ) {
            return null;
        }

        $ip     = (string) apply_filters( 'bookster_checkout_client_ip', LoginThrottleService::get_instance()->get_client_ip() );
        $prefix = $option_prefix . md5( $ip ) . '_';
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
        return $count <= $max ? null : $refused;
    }

    /** Every IP's counts, the current window's too; run by the transaction cleanup task. */
    public static function delete_counts(): void {
        global $wpdb;
        $prefixes = (array) apply_filters( 'bookster_throttle_option_prefixes', [ self::OPTION_PREFIX, self::QUOTE_OPTION_PREFIX ] );
        foreach ( $prefixes as $prefix ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                    $wpdb->esc_like( $prefix ) . '%'
                )
            );
        }
    }
}
