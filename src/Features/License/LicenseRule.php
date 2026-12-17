<?php
namespace Bookster\Features\License;

/**
 * What a key may do, from the store's last answer alone. The expiry date never decides: a key the
 * store calls deactivated stays off after its date, and only the store says `expired`.
 *
 * Takes the stored store word (`valid`, `site_inactive`…), not LicenseHelper's display status
 * (`active`, `deactivated`), which renames `valid` to `active`.
 */
class LicenseRule {

    public const VALID   = 'valid';
    public const EXPIRED = 'expired';

    /**
     * Paid features run: valid or expired.
     *
     * @param mixed $store_status The store's `license` answer.
     */
    public static function features( $store_status ): bool {
        return in_array( $store_status, [ self::VALID, self::EXPIRED ], true );
    }

    /**
     * Updates and installs: valid only.
     *
     * @param mixed $store_status The store's `license` answer.
     */
    public static function updates( $store_status ): bool {
        return self::VALID === $store_status;
    }

    /**
     * The store's decoded answer, or null when it is not one: a non-200 status, or a body that is
     * not JSON with a `license` word (an HTML error page, a cache or firewall page). A null answer
     * must change nothing stored.
     *
     * @param int|string $code HTTP status.
     * @param string     $body Response body.
     */
    public static function answer( $code, string $body ): ?object {
        if ( 200 !== (int) $code ) {
            return null;
        }
        $data = json_decode( $body );
        if ( ! is_object( $data ) || ! isset( $data->license ) || ! is_string( $data->license ) || '' === $data->license ) {
            return null;
        }
        return $data;
    }
}
