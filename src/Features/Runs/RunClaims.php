<?php
namespace Bookster\Features\Runs;

use Bookster\Models\Runs\RunClaimModel;

/**
 * "Once only" keys in `bookster_run_claims`. The unique `claim_key` decides between processes: the one
 * whose INSERT added the row, or whose UPDATE took over an expired one, holds it. A claim with `expires_at` can be taken again once that passes
 * ("once per 90 days"); one without never expires.
 */
class RunClaims {

    /**
     * @param string $claim_key Printable ASCII, at most 255 characters.
     * @param array  $claim     `workflow_key`, `subject_type`, `subject_id`, `run_id`, `expires_at` (UTC), all optional.
     * @return bool True when this call took the key.
     */
    public static function take( string $claim_key, array $claim = [] ): bool {
        global $wpdb;
        $table = RunClaimModel::get_tablename();
        $now   = RunStore::now();
        // The database would cut a longer key or mangle another byte with only a warning.
        if ( ! preg_match( '/^[\x20-\x7E]{1,255}$/', $claim_key ) ) {
            throw new \InvalidArgumentException( esc_html( 'A claim key is 1 to 255 printable ASCII characters: ' . $claim_key ) );
        }
        if ( strlen( (string) ( $claim['workflow_key'] ?? '' ) ) > 100 || strlen( (string) ( $claim['subject_type'] ?? '' ) ) > 32 ) {
            throw new \InvalidArgumentException( 'A claim\'s workflow_key is at most 100 characters, its subject_type 32' );
        }

        $values = [
            (string) ( $claim['workflow_key'] ?? '' ),
            (string) ( $claim['subject_type'] ?? '' ),
            (int) ( $claim['subject_id'] ?? 0 ),
            (int) ( $claim['run_id'] ?? 0 ),
            $now,
            (string) ( $claim['expires_at'] ?? '' ),
        ];

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        // An expired key is taken over in place, never deleted: after a delete, processes inserting the
        // same key deadlock on the deleted row. Of two processes, the second finds it no longer expired.
        $taken = $wpdb->query(
            $wpdb->prepare(
                "UPDATE $table SET workflow_key = %s, subject_type = NULLIF( %s, '' ), subject_id = NULLIF( %d, 0 ),
                run_id = NULLIF( %d, 0 ), claimed_at = %s, expires_at = NULLIF( %s, '' )
                WHERE claim_key = %s AND expires_at <= %s",
                array_merge( $values, [ $claim_key, $now ] )
            )
        );
        // IGNORE: a held key adds no row, so 0 rows, whatever the client's found-rows flag. The lengths
        // are checked above, so it hides no truncation.
        if ( 0 === $taken ) {
            $taken = $wpdb->query(
                $wpdb->prepare(
                    "INSERT IGNORE INTO $table ( workflow_key, subject_type, subject_id, run_id, claimed_at, expires_at, claim_key )
                    VALUES ( %s, NULLIF( %s, '' ), NULLIF( %d, 0 ), NULLIF( %d, 0 ), %s, NULLIF( %s, '' ), %s )",
                    array_merge( $values, [ $claim_key ] )
                )
            );
        }
        // phpcs:enable
        if ( false === $taken ) {
            throw new \RuntimeException( esc_html( 'Taking a claim: ' . $wpdb->last_error ) );
        }
        return 1 === $taken;
    }

    /**
     * Gives a key back, for a caller that took it and then failed before doing the work.
     *
     * @param string $claim_key
     */
    public static function release( string $claim_key ) {
        global $wpdb;
        $wpdb->delete( RunClaimModel::get_tablename(), [ 'claim_key' => $claim_key ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }
}
