<?php
namespace Bookster\Services;

use Bookster\Features\Auth\Caps;
use Bookster\Features\Auth\Jwt;
use Bookster\Features\Auth\JwtException;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Utils\RandomUtils;

/**
 * Issues and verifies staff JWT sessions: a short-lived access token plus a
 * rotating refresh token. Each access token carries its session id (`sid`),
 * so ending a session also ends its access tokens.
 *
 * Session writes for one user are serialized with a MySQL named lock and must
 * not run inside a DB transaction: the lock is released when the method
 * returns, and a later transaction commit would let another request read
 * stale sessions in between.
 *
 * @method static JwtService get_instance()
 */
class JwtService extends BaseService {
    use SingletonTrait;

    public const SECRET_OPTION = 'bookster_jwt_secret';

    public const ACCESS_TOKEN_TTL     = 15 * MINUTE_IN_SECONDS;
    public const REFRESH_TOKEN_TTL    = 30 * DAY_IN_SECONDS;
    public const QR_REFRESH_TOKEN_TTL = 5 * MINUTE_IN_SECONDS;

    /**
     * A rotated refresh token presented again within this window is treated
     * as a client race (two refreshes in flight), not as theft.
     */
    private const ROTATION_GRACE_SECONDS = 10;

    private const LOCK_TIMEOUT_SECONDS = 5;

    private const REFRESH_TOKEN_PATTERN = '/^brf_(\d+)_[a-f0-9]{64}$/';

    /**
     * @param  \WP_User|int $user
     * @return bool
     */
    public function is_staff( $user ) {
        foreach ( Caps::STAFF_CAPS as $cap ) {
            if ( user_can( $user, $cap ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Start a new session for a user.
     *
     * @param  \WP_User $user
     * @param  int      $refresh_ttl Lifetime of the session until its first refresh.
     * @return array|\WP_Error {accessToken, accessTokenExpiresAt, refreshToken, refreshTokenExpiresAt}
     */
    public function issue_tokens( \WP_User $user, $refresh_ttl = self::REFRESH_TOKEN_TTL ) {
        return $this->with_user_lock(
            $user->ID,
            function() use ( $user, $refresh_ttl ) {
                $now            = time();
                $refresh_tokens = $this->refresh_tokens_of( $user->ID );
                $secret         = $refresh_tokens->generate_secret( $this->refresh_token_prefix( $user->ID ) );
                $session        = [
                    'uuid'              => RandomUtils::gen_unique_id(),
                    'tokenHash'         => $refresh_tokens->hash_token( $secret['token'] ),
                    'previousTokenHash' => '',
                    'rotatedAt'         => 0,
                    'createdAt'         => $now,
                    'expiresAt'         => $now + (int) $refresh_ttl,
                    'lastUsed'          => $now,
                ];
                $refresh_tokens->add_record( $session );

                return $this->token_pair( $user, $session, $secret['token'], $now );
            }
        );
    }

    /**
     * Exchange a refresh token for a new token pair, rotating the refresh token.
     *
     * @param  string $raw_refresh_token
     * @return array|\WP_Error
     */
    public function refresh( $raw_refresh_token ) {
        $user = $this->user_of_refresh_token( $raw_refresh_token );
        if ( null === $user ) {
            return $this->invalid_refresh_token_error();
        }

        return $this->with_user_lock(
            $user->ID,
            function() use ( $user, $raw_refresh_token ) {
                $now            = time();
                $refresh_tokens = $this->refresh_tokens_of( $user->ID );
                $hash           = $refresh_tokens->hash_token( $raw_refresh_token );
                $session        = $refresh_tokens->find_by_hash( $hash );

                if ( null === $session ) {
                    return $this->handle_unknown_refresh_token( $refresh_tokens, $hash, $now );
                }

                if ( $session['expiresAt'] <= $now ) {
                    $refresh_tokens->delete_record( $session['uuid'] );
                    return new \WP_Error( 'bookster_refresh_token_expired', __( 'Your session has expired. Please log in again.', 'bookster' ), [ 'status' => 401 ] );
                }

                if ( ! $this->is_staff( $user ) ) {
                    $refresh_tokens->delete_all();
                    return $this->not_staff_error();
                }

                $secret  = $refresh_tokens->generate_secret( $this->refresh_token_prefix( $user->ID ) );
                $session = array_merge(
                    $session,
                    [
                        'tokenHash'         => $refresh_tokens->hash_token( $secret['token'] ),
                        'previousTokenHash' => $hash,
                        'rotatedAt'         => $now,
                        'expiresAt'         => $now + self::REFRESH_TOKEN_TTL,
                        'lastUsed'          => $now,
                    ]
                );
                $refresh_tokens->replace_record( $session );

                return $this->token_pair( $user, $session, $secret['token'], $now );
            }
        );
    }

    /**
     * End the session a refresh token belongs to. Unknown tokens are ignored.
     *
     * @param  string $raw_refresh_token
     * @return true|\WP_Error
     */
    public function revoke( $raw_refresh_token ) {
        $user = $this->user_of_refresh_token( $raw_refresh_token );
        if ( null === $user ) {
            return true;
        }

        return $this->with_user_lock(
            $user->ID,
            function() use ( $user, $raw_refresh_token ) {
                $refresh_tokens = $this->refresh_tokens_of( $user->ID );
                $session        = $refresh_tokens->find_by_hash( $refresh_tokens->hash_token( $raw_refresh_token ) );
                if ( null !== $session ) {
                    $refresh_tokens->delete_record( $session['uuid'] );
                }
                return true;
            }
        );
    }

    /**
     * Sign a user out on every site of the network (passwords are network-wide).
     *
     * @param  int $user_id
     * @return void
     */
    public function revoke_all( $user_id ) {
        RefreshTokensService::delete_all_sites( (int) $user_id );
    }

    /**
     * @param  string $raw_token
     * @return bool
     */
    public function is_own_access_token( $raw_token ) {
        $claims = Jwt::peek_claims( (string) $raw_token );
        return null !== $claims
            && 'access' === ( $claims['typ'] ?? null )
            && $this->issuer() === ( $claims['iss'] ?? null );
    }

    /**
     * @param  string $raw_access_token
     * @return \WP_User|\WP_Error
     */
    public function verify_access_token( $raw_access_token ) {
        try {
            $claims = Jwt::decode( $raw_access_token, $this->get_secret(), time() );
        } catch ( JwtException $ex ) {
            if ( JwtException::EXPIRED === $ex->getMessage() ) {
                return new \WP_Error( 'bookster_jwt_expired', __( 'Access token has expired.', 'bookster' ), [ 'status' => 401 ] );
            }
            return $this->invalid_access_token_error();
        }

        $is_valid_shape = ( $claims['iss'] ?? null ) === $this->issuer()
            && ( $claims['typ'] ?? null ) === 'access'
            && is_int( $claims['sub'] ?? null )
            && is_string( $claims['sid'] ?? null );
        if ( ! $is_valid_shape ) {
            return $this->invalid_access_token_error();
        }

        $user = get_user_by( 'id', $claims['sub'] );
        if ( false === $user ) {
            return $this->invalid_access_token_error();
        }

        $session = $this->refresh_tokens_of( $user->ID )->find_by_uuid( $claims['sid'] );
        if ( null === $session || $session['expiresAt'] <= time() ) {
            return new \WP_Error( 'bookster_session_ended', __( 'Your session has ended. Please log in again.', 'bookster' ), [ 'status' => 401 ] );
        }

        if ( ! $this->is_staff( $user ) ) {
            return $this->not_staff_error();
        }

        return $user;
    }

    public function not_staff_error() {
        return new \WP_Error(
            'bookster_not_staff',
            __( 'The mobile app is only available to Bookster managers and agents.', 'bookster' ),
            [ 'status' => 403 ]
        );
    }

    /**
     * Create this site's signing secret if it does not exist yet.
     * Run at activation/upgrade; also called lazily for sites that have not upgraded yet.
     *
     * @return void
     */
    public function ensure_secret() {
        global $wpdb;
        if ( $this->is_valid_secret( get_option( self::SECRET_OPTION ) ) ) {
            return;
        }

        do {
            $unique_site_secret = $this->generate_signing_secret();
        } while ( ! $this->is_valid_secret( $unique_site_secret ) );

        // INSERT IGNORE (not add_option, which upserts) so concurrent first requests all keep the first secret.
        $wpdb->query( // phpcs:ignore WordPress.DB
            $wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
                self::SECRET_OPTION,
                $unique_site_secret
            )
        );
        wp_cache_delete( self::SECRET_OPTION, 'options' );
        wp_cache_delete( 'notoptions', 'options' );
    }

    /**
     * Presented refresh token matches no live session: either it was already
     * rotated (possible theft) or it never existed.
     *
     * @param  RefreshTokensService $refresh_tokens
     * @param  string               $hash
     * @param  int                  $now
     * @return \WP_Error
     */
    private function handle_unknown_refresh_token( RefreshTokensService $refresh_tokens, $hash, $now ) {
        $rotated_session = $refresh_tokens->find_by_previous_hash( $hash );
        if ( null === $rotated_session ) {
            return $this->invalid_refresh_token_error();
        }

        if ( $now - $rotated_session['rotatedAt'] <= self::ROTATION_GRACE_SECONDS ) {
            return new \WP_Error( 'bookster_refresh_token_rotated', __( 'This refresh token was just used. Use the newest token.', 'bookster' ), [ 'status' => 401 ] );
        }

        $refresh_tokens->delete_record( $rotated_session['uuid'] );
        return new \WP_Error( 'bookster_refresh_token_reused', __( 'Your session is no longer valid. Please log in again.', 'bookster' ), [ 'status' => 401 ] );
    }

    /**
     * Run a read-modify-write of one user's sessions without interleaving
     * with another request for the same user.
     *
     * @param  int      $user_id
     * @param  callable $callback
     * @return mixed|\WP_Error
     */
    private function with_user_lock( $user_id, callable $callback ) {
        global $wpdb;
        $lock_name = 'bookster_jwt_' . get_current_blog_id() . '_' . $user_id;

        $acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock_name, self::LOCK_TIMEOUT_SECONDS ) ); // phpcs:ignore WordPress.DB
        if ( '1' !== (string) $acquired ) {
            return new \WP_Error( 'bookster_jwt_busy', __( 'Server is busy. Please try again.', 'bookster' ), [ 'status' => 503 ] );
        }

        try {
            // Meta may have been cached before another request's write; read it fresh.
            wp_cache_delete( $user_id, 'user_meta' );
            return $callback();
        } finally {
            $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) ); // phpcs:ignore WordPress.DB
        }
    }

    /**
     * @param  \WP_User $user
     * @param  array    $session
     * @param  string   $raw_refresh_token
     * @param  int      $now
     * @return array
     */
    private function token_pair( \WP_User $user, array $session, $raw_refresh_token, $now ) {
        $access_expires_at = $now + self::ACCESS_TOKEN_TTL;
        $access_token      = Jwt::encode(
            [
                'iss' => $this->issuer(),
                'sub' => $user->ID,
                'sid' => $session['uuid'],
                'iat' => $now,
                'exp' => $access_expires_at,
                'typ' => 'access',
            ],
            $this->get_secret()
        );

        return [
            'accessToken'           => $access_token,
            'accessTokenExpiresAt'  => $access_expires_at,
            'refreshToken'          => $raw_refresh_token,
            'refreshTokenExpiresAt' => $session['expiresAt'],
        ];
    }

    /**
     * @param  mixed $raw_refresh_token
     * @return \WP_User|null
     */
    private function user_of_refresh_token( $raw_refresh_token ) {
        if ( ! is_string( $raw_refresh_token ) || ! preg_match( self::REFRESH_TOKEN_PATTERN, $raw_refresh_token, $matches ) ) {
            return null;
        }
        $user = get_user_by( 'id', (int) $matches[1] );
        return false === $user ? null : $user;
    }

    /**
     * Stored site URL — unlike get_site_url(), it does not change with the request scheme.
     *
     * @return string
     */
    private function issuer() {
        return (string) get_option( 'siteurl' );
    }

    private function refresh_token_prefix( $user_id ) {
        return 'brf_' . $user_id . '_';
    }

    private function refresh_tokens_of( $user_id ) {
        return new RefreshTokensService( (int) $user_id );
    }

    /**
     * @return string
     */
    private function get_secret() {
        $this->ensure_secret();
        return (string) get_option( self::SECRET_OPTION );
    }

    private function is_valid_secret( $secret ) {
        return is_string( $secret ) && 1 === preg_match( '/^[a-f0-9]{64}$/', $secret );
    }

    private function generate_signing_secret() {
        return bin2hex( random_bytes( 32 ) );
    }

    private function invalid_refresh_token_error() {
        return new \WP_Error( 'bookster_invalid_refresh_token', __( 'Invalid refresh token.', 'bookster' ), [ 'status' => 401 ] );
    }

    private function invalid_access_token_error() {
        return new \WP_Error( 'bookster_invalid_jwt', __( 'Invalid access token.', 'bookster' ), [ 'status' => 401 ] );
    }
}
