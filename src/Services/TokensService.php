<?php
namespace Bookster\Services;

use Bookster\Features\Utils\RandomUtils;

/**
 * Base logic for opaque bearer tokens stored as hashed records.
 *
 * A record is an associative array with at least `uuid` and `tokenHash`.
 * Subclasses decide where the record list lives (option, user meta, ...).
 */
abstract class TokensService extends BaseService {

    protected const LAST_USED_THROTTLE_SECONDS = 60;

    /**
     * @return array[]
     */
    abstract protected function load_records();

    /**
     * @param  array[] $records
     * @return void
     */
    abstract protected function save_records( array $records );

    /**
     * Hash a raw token for storage/lookup. The raw token is a high-entropy
     * random value, so a plain hash (no HMAC secret) is sufficient.
     *
     * @param  string $raw_token
     * @return string
     */
    public function hash_token( $raw_token ) {
        return hash( 'sha256', $raw_token );
    }

    /**
     * Generate a new raw token and its last-4 preview.
     *
     * @param  string $prefix Prepended for identifiability (e.g. in secret scanners/logs).
     * @return array{token: string, last4: string}
     */
    public function generate_secret( $prefix = '' ) {
        $token = $prefix . RandomUtils::gen_random_string( 32 );
        return [
            'token' => $token,
            'last4' => substr( $token, -4 ),
        ];
    }

    /**
     * Find a stored token record by its hash.
     *
     * @param  string $hash
     * @return array|null
     */
    public function find_by_hash( $hash ) {
        foreach ( $this->load_records() as $record ) {
            if ( isset( $record['tokenHash'] ) && hash_equals( $record['tokenHash'], $hash ) ) {
                return $record;
            }
        }
        return null;
    }

    /**
     * @param  string $uuid
     * @return array|null
     */
    public function find_by_uuid( $uuid ) {
        foreach ( $this->load_records() as $record ) {
            if ( isset( $record['uuid'] ) && $record['uuid'] === $uuid ) {
                return $record;
            }
        }
        return null;
    }

    /**
     * @param  array $record
     * @return void
     */
    public function add_record( array $record ) {
        $records   = $this->load_records();
        $records[] = $record;
        $this->save_records( $records );
    }

    /**
     * Replace the record with the same uuid.
     *
     * @param  array $record
     * @return void
     */
    public function replace_record( array $record ) {
        $records = array_map(
            function( $existing ) use ( $record ) {
                return isset( $existing['uuid'] ) && $existing['uuid'] === $record['uuid'] ? $record : $existing;
            },
            $this->load_records()
        );
        $this->save_records( $records );
    }

    /**
     * @param  string $uuid
     * @return void
     */
    public function delete_record( $uuid ) {
        $records = array_values(
            array_filter(
                $this->load_records(),
                function( $record ) use ( $uuid ) {
                    return ! isset( $record['uuid'] ) || $record['uuid'] !== $uuid;
                }
            )
        );
        $this->save_records( $records );
    }

    /**
     * Record that a token was just used. Throttled so a burst of requests
     * does not rewrite the whole record list on every call.
     *
     * @param  string $uuid
     * @return void
     */
    public function touch_last_used( $uuid ) {
        $now     = time();
        $changed = false;
        $records = $this->load_records();
        foreach ( $records as &$record ) {
            if ( ! isset( $record['uuid'] ) || $record['uuid'] !== $uuid ) {
                continue;
            }
            $last_used = is_int( $record['lastUsed'] ?? null ) ? $record['lastUsed'] : 0;
            if ( $now - $last_used >= self::LAST_USED_THROTTLE_SECONDS ) {
                $record['lastUsed'] = $now;
                $changed            = true;
            }
            break;
        }
        unset( $record );

        if ( $changed ) {
            $this->save_records( $records );
        }
    }

    /**
     * @return array[] All records with sensitive fields stripped.
     */
    public function list_public() {
        return array_map( [ $this, 'to_public_array' ], $this->load_records() );
    }

    /**
     * Strip sensitive fields before a token record is returned to the client.
     *
     * @param  array $record
     * @return array
     */
    public function to_public_array( array $record ) {
        unset( $record['tokenHash'] );
        return $record;
    }
}
