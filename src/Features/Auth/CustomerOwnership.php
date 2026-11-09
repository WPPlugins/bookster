<?php
namespace Bookster\Features\Auth;

/**
 * Whether the logged-in user may act as a customer record. A record linked to a live WordPress
 * user belongs to that user alone; an email match only claims a record no live user holds.
 * Emails drift apart (a manager edits the customer's, a user changes theirs), so matching
 * by email alone would hand a linked record to whoever registers its old address.
 *
 * @parity none — server-only authorization, no TS counterpart.
 */
class CustomerOwnership {

    /** The record is the user's. */
    public const OWN = 'own';
    /** The record is free and has the user's email: link it, then it is theirs. */
    public const LINK = 'link';
    public const DENY = 'deny';

    /**
     * `decide()` for a customer record and a WordPress user.
     *
     * @param int|string|null $linked_user_id The record's `wp_user_id`.
     * @param string          $record_email
     * @param \WP_User        $wp_user
     * @return string One of the constants.
     */
    public static function of_record( $linked_user_id, string $record_email, \WP_User $wp_user ): string {
        $linked_user_id = (int) $linked_user_id;
        return self::decide(
            $linked_user_id,
            $linked_user_id > 0 && false !== get_userdata( $linked_user_id ),
            (int) $wp_user->ID,
            (string) $wp_user->user_email,
            $record_email
        );
    }

    /**
     * @param int    $linked_user_id  The record's `wp_user_id`; 0 when unlinked.
     * @param bool   $linked_user_exists Whether that WordPress user still exists.
     * @param int    $user_id         The logged-in user.
     * @param string $user_email
     * @param string $customer_email
     * @return string One of the constants.
     */
    public static function decide( int $linked_user_id, bool $linked_user_exists, int $user_id, string $user_email, string $customer_email ): string {
        if ( $linked_user_id > 0 && $linked_user_exists ) {
            return $linked_user_id === $user_id ? self::OWN : self::DENY;
        }
        // Case-insensitive, as the email lookup that found the record.
        if ( '' !== $user_email && 0 === strcasecmp( $user_email, $customer_email ) ) {
            return self::LINK;
        }
        return self::DENY;
    }
}
