<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;

/**
 * Limits app sign-in failures per account and client IP. Keying on both keeps an attacker from
 * locking a real user out from another network. The live_time is fixed from the first failure.
 * Only `auth/token` uses it; wp-login.php and xmlrpc.php are left to security plugins.
 *
 * @method static LoginThrottleService get_instance()
 */
class LoginThrottleService extends BaseService {
    use SingletonTrait;

    private const TRANSIENT_PREFIX = 'bookster_login_fail_';

    /**
     * Filter `bookster_auth_rate_limit` to tune; `max_attempts` of 0 turns the limit off.
     *
     * @return array{max_attempts: int, live_time: int}
     */
    public function get_limits() {
        $limits = (array) apply_filters(
            'bookster_auth_rate_limit',
            [
                'max_attempts' => 5,
                'live_time'    => 15 * MINUTE_IN_SECONDS,
            ]
        );
        return [
            'max_attempts' => max( 0, (int) ( $limits['max_attempts'] ?? 5 ) ),
            'live_time'    => max( 1, (int) ( $limits['live_time'] ?? 15 * MINUTE_IN_SECONDS ) ),
        ];
    }

    /**
     * REMOTE_ADDR only, since forwarded headers can be set by anyone. Sites behind a proxy or CDN
     * filter `bookster_auth_client_ip` to read the header their proxy sets.
     *
     * @return string
     */
    public function get_client_ip() {
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        return (string) apply_filters( 'bookster_auth_client_ip', $ip );
    }

    /**
     * @param  string $username
     * @param  string $ip
     * @return int Seconds until the next attempt is allowed; 0 when not locked.
     */
    public function get_retry_after( $username, $ip ) {
        $limits = $this->get_limits();
        if ( 0 === $limits['max_attempts'] ) {
            return 0;
        }
        $record = $this->get_record( $username, $ip, $limits['live_time'] );
        if ( null === $record || $record['count'] < $limits['max_attempts'] ) {
            return 0;
        }
        return max( 1, $record['start'] + $limits['live_time'] - time() );
    }

    /**
     * @param string $username
     * @param string $ip
     */
    public function record_failure( $username, $ip ) {
        $limits = $this->get_limits();
        if ( 0 === $limits['max_attempts'] ) {
            return;
        }
        $record = $this->get_record( $username, $ip, $limits['live_time'] ) ?? [
            'count' => 0,
            'start' => time(),
        ];
        ++$record['count'];
        set_transient( $this->get_key( $username, $ip ), $record, max( 1, $record['start'] + $limits['live_time'] - time() ) );
    }

    /**
     * @param string $username
     * @param string $ip
     */
    public function clear( $username, $ip ) {
        delete_transient( $this->get_key( $username, $ip ) );
    }

    /**
     * @param  string $username
     * @param  string $ip
     * @param  int    $live_time
     * @return array{count: int, start: int}|null
     */
    private function get_record( $username, $ip, $live_time ) {
        $record = get_transient( $this->get_key( $username, $ip ) );
        if ( ! is_array( $record ) || ! isset( $record['count'], $record['start'] ) ) {
            return null;
        }
        if ( (int) $record['start'] + $live_time <= time() ) {
            return null;
        }
        return [
            'count' => (int) $record['count'],
            'start' => (int) $record['start'],
        ];
    }

    /**
     * @param  string $username
     * @param  string $ip
     * @return string
     */
    private function get_key( $username, $ip ) {
        return self::TRANSIENT_PREFIX . md5( $this->get_account_key( $username ) . '|' . $ip );
    }

    /**
     * @param  string $username Login or email, as typed.
     * @return string
     */
    private function get_account_key( $username ) {
        $username = trim( (string) $username );
        $user     = is_email( $username )
            ? get_user_by( 'email', $username )
            : get_user_by( 'login', sanitize_user( $username ) );

        return false === $user ? 'login:' . strtolower( sanitize_user( $username ) ) : 'user:' . $user->ID;
    }
}
