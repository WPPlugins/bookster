<?php
namespace Bookster\Services;

/**
 * One user's JWT refresh tokens — one record per signed-in device/session.
 *
 * Stored as a per-site user option so a token issued on one site of a
 * multisite network is never accepted by another.
 */
class RefreshTokensService extends TokensService {

    public const USER_OPTION_KEY = 'bookster_jwt_refresh_tokens';

    /** Oldest sessions beyond this count are dropped on save. */
    private const MAX_SESSIONS = 20;

    /** @var int */
    private $user_id;

    public function __construct( int $user_id ) {
        $this->user_id = $user_id;
    }

    protected function load_records() {
        $records = get_user_option( self::USER_OPTION_KEY, $this->user_id );
        return is_array( $records ) ? $records : [];
    }

    protected function save_records( array $records ) {
        $records = $this->prune( $records );
        if ( empty( $records ) ) {
            $this->delete_all();
            return;
        }
        update_user_option( $this->user_id, self::USER_OPTION_KEY, $records );
    }

    /**
     * Find the session whose token was rotated away from this hash.
     *
     * @param  string $hash
     * @return array|null
     */
    public function find_by_previous_hash( $hash ) {
        foreach ( $this->load_records() as $record ) {
            if ( ! empty( $record['previousTokenHash'] ) && hash_equals( $record['previousTokenHash'], $hash ) ) {
                return $record;
            }
        }
        return null;
    }

    /**
     * Whether the user is still signed in to the app on any device of this site.
     *
     * @return bool
     */
    public function has_live_session() {
        $now = time();
        foreach ( $this->load_records() as $record ) {
            if ( isset( $record['expiresAt'] ) && $record['expiresAt'] > $now ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Sign the user out of every device on this site.
     *
     * @return void
     */
    public function delete_all() {
        delete_user_option( $this->user_id, self::USER_OPTION_KEY );
    }

    /**
     * Sign a user out on every site of the network, including sites they
     * reached as super admin without being a member.
     *
     * @param  int $user_id
     * @return void
     */
    public static function delete_all_sites( int $user_id ) {
        global $wpdb;
        $wpdb->query( // phpcs:ignore WordPress.DB
            $wpdb->prepare(
                "DELETE FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key LIKE %s",
                $user_id,
                '%' . $wpdb->esc_like( self::USER_OPTION_KEY )
            )
        );
        wp_cache_delete( $user_id, 'user_meta' );
    }

    /**
     * @param  array[] $records
     * @return array[]
     */
    private function prune( array $records ) {
        $now     = time();
        $records = array_filter(
            $records,
            function( $record ) use ( $now ) {
                return isset( $record['expiresAt'] ) && $record['expiresAt'] > $now;
            }
        );

        usort(
            $records,
            function( $a, $b ) {
                return ( $b['createdAt'] ?? 0 ) <=> ( $a['createdAt'] ?? 0 );
            }
        );
        return array_slice( $records, 0, self::MAX_SESSIONS );
    }
}
