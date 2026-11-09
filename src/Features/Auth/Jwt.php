<?php
namespace Bookster\Features\Auth;

/**
 * Minimal HS256 JSON Web Token codec. Framework-free so it can be unit tested.
 *
 * Only HS256 is accepted: the header `alg` is pinned, never trusted, which
 * rules out `alg: none` and algorithm-confusion attacks.
 *
 * @parity none
 */
class Jwt {
    public const ALG = 'HS256';

    /**
     * @param  array  $claims
     * @param  string $secret
     * @return string
     */
    public static function encode( array $claims, string $secret ): string {
        self::assert_secret( $secret );

        $header  = self::base64url_encode(
            self::json_encode(
                [
                    'alg' => self::ALG,
                    'typ' => 'JWT',
                ]
            )
        );
        $payload = self::base64url_encode( self::json_encode( $claims ) );

        return $header . '.' . $payload . '.' . self::sign( $header . '.' . $payload, $secret );
    }

    /**
     * Verify the signature and time claims, then return the payload.
     *
     * @param  string $token
     * @param  string $secret
     * @param  int    $now    Unix timestamp.
     * @param  int    $leeway Allowed clock skew in seconds.
     * @return array
     * @throws JwtException When the token is malformed, forged, or outside its validity window.
     */
    public static function decode( string $token, string $secret, int $now, int $leeway = 30 ): array {
        self::assert_secret( $secret );

        $parts = explode( '.', $token );
        if ( 3 !== count( $parts ) ) {
            throw new JwtException( JwtException::MALFORMED );
        }
        [ $header_b64, $payload_b64, $signature_b64 ] = $parts;

        $header = self::json_decode( self::base64url_decode( $header_b64 ) );
        if ( null === $header || ( $header['alg'] ?? null ) !== self::ALG ) {
            throw new JwtException( JwtException::BAD_ALGORITHM );
        }

        if ( ! hash_equals( self::sign( $header_b64 . '.' . $payload_b64, $secret ), $signature_b64 ) ) {
            throw new JwtException( JwtException::BAD_SIGNATURE );
        }

        $claims = self::json_decode( self::base64url_decode( $payload_b64 ) );
        if ( null === $claims ) {
            throw new JwtException( JwtException::MALFORMED );
        }

        if ( ! isset( $claims['exp'] ) || ! is_int( $claims['exp'] ) ) {
            throw new JwtException( JwtException::MALFORMED );
        }
        if ( $now - $leeway >= $claims['exp'] ) {
            throw new JwtException( JwtException::EXPIRED );
        }
        if ( isset( $claims['nbf'] ) && ( ! is_int( $claims['nbf'] ) || $now + $leeway < $claims['nbf'] ) ) {
            throw new JwtException( JwtException::NOT_YET_VALID );
        }

        return $claims;
    }

    private static function sign( string $signing_input, string $secret ): string {
        return self::base64url_encode( hash_hmac( 'sha256', $signing_input, $secret, true ) );
    }

    private static function assert_secret( string $secret ) {
        if ( strlen( $secret ) < 32 ) {
            throw new \InvalidArgumentException( 'JWT secret must be at least 32 bytes.' );
        }
    }

    /**
     * @param  string $token
     * @return array|null
     */
    public static function peek_claims( string $token ) {
        $parts = explode( '.', $token );
        if ( 3 !== count( $parts ) ) {
            return null;
        }
        return self::json_decode( self::base64url_decode( $parts[1] ) );
    }

    private static function base64url_encode( string $data ): string {
        return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
    }

    private static function base64url_decode( string $data ) {
        if ( '' === $data || preg_match( '/[^A-Za-z0-9_-]/', $data ) ) {
            return false;
        }
        return base64_decode( strtr( $data, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
    }

    private static function json_encode( array $data ): string {
        return (string) json_encode( $data, JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
    }

    /**
     * @param  string|false $json
     * @return array|null
     */
    private static function json_decode( $json ) {
        if ( false === $json ) {
            return null;
        }
        $data = json_decode( $json, true );
        return is_array( $data ) ? $data : null;
    }
}
