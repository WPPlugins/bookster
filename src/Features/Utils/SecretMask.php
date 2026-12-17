<?php
namespace Bookster\Features\Utils;

/**
 * Secrets sent to the browser go masked; a form that sends the mask (or nothing) back keeps the stored secret.
 */
class SecretMask {

    /**
     * Shows the first quarter of the secret (at most 16 characters) and stars the rest.
     *
     * @param string $secret
     * @return string
     */
    public static function mask( $secret ) {
        if ( empty( $secret ) ) {
            return '';
        }

        $length      = strlen( $secret );
        $show_length = (int) min( ceil( $length / 4 ), 16 );

        return substr( $secret, 0, $show_length ) . str_repeat( '*', $length - $show_length );
    }

    /**
     * The secret to save or use: the stored one when the form sent it empty or masked, else the one sent.
     *
     * @param string|null $sent
     * @param string      $stored
     * @return string
     */
    public static function keep_stored( $sent, $stored ) {
        if ( ! is_string( $sent ) || '' === $sent || self::mask( $stored ) === $sent ) {
            return (string) $stored;
        }
        return $sent;
    }
}
