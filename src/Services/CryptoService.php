<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;

/**
 * Ed25519 signing for the Bookster push relay. Framework-free so it can be unit tested
 * against the relay's shared vectors (servers/relay-server/test/vectors).
 *
 * Keys, signatures and tickets are unpadded base64url, the encoding the relay expects.
 *
 * @parity none
 * @method static CryptoService get_instance()
 */
class CryptoService extends BaseService {
    use SingletonTrait;

    public const SIGNATURE_VERSION = 'v1';
    public const TICKET_VERSION    = 1;
    public const TICKET_SCOPE      = 'push';
    public const TICKET_TTL        = 5 * 60;
    private const B64              = SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING;

    /**
     * @return array{secret: string, public: string}
     */
    public function generate_keypair() {
        return $this->export_keypair( sodium_crypto_sign_keypair() );
    }

    /**
     * Deterministic key pair from a 32-byte seed. Used by tests to reproduce the shared vectors.
     *
     * @param  string $seed Raw 32 bytes.
     * @return array{secret: string, public: string}
     */
    public function keypair_from_seed( string $seed ) {
        return $this->export_keypair( sodium_crypto_sign_seed_keypair( $seed ) );
    }

    /**
     * The exact string the relay rebuilds and verifies.
     *
     * @param  string $method
     * @param  string $path      Path as the relay receives it, including any query string.
     * @param  string $timestamp Unix seconds.
     * @param  string $nonce
     * @param  string $body      Exact body bytes; empty string for no body.
     * @return string
     */
    public function canonical( string $method, string $path, string $timestamp, string $nonce, string $body ) {
        return implode(
            "\n",
            [ self::SIGNATURE_VERSION, strtoupper( $method ), $path, $timestamp, $nonce, hash( 'sha256', $body ) ]
        );
    }

    public function sign( string $message, string $secret ) {
        return $this->encode( sodium_crypto_sign_detached( $message, $this->decode( $secret ) ) );
    }

    /**
     * Headers for a signed site → relay request. `$body` must be the exact bytes sent.
     *
     * @param  string      $method
     * @param  string      $path      Path as the relay receives it, e.g. /api/v1/sites.
     * @param  string      $body
     * @param  string      $secret
     * @param  string|null $site_id   Omitted for registration, which has no site id yet.
     * @param  int|null    $timestamp Unix seconds; defaults to now.
     * @param  string|null $nonce     Defaults to 16 random bytes.
     * @return array<string, string>
     */
    public function signed_headers(
        string $method,
        string $path,
        string $body,
        string $secret,
        ?string $site_id = null,
        ?int $timestamp = null,
        ?string $nonce = null
    ) {
        $timestamp = (string) ( $timestamp ?? time() );
        $nonce     = $nonce ?? $this->encode( random_bytes( 16 ) );
        $headers   = [
            'Content-Type'         => 'application/json',
            'X-Bookster-Timestamp' => $timestamp,
            'X-Bookster-Nonce'     => $nonce,
            'X-Bookster-Signature' => $this->sign( $this->canonical( $method, $path, $timestamp, $nonce, $body ), $secret ),
        ];
        if ( null !== $site_id ) {
            $headers['X-Bookster-Site'] = $site_id;
        }
        return $headers;
    }

    /**
     * `base64url(payload json) . '.' . base64url(signature over those bytes)`.
     * Valid for TICKET_TTL seconds from `$now`.
     *
     * @param  string   $site_id
     * @param  int      $user_id
     * @param  string   $secret
     * @param  int|null $expiry_ref Out: set to the ticket's expiry (unix seconds), so the caller can return it.
     * @param  int|null $now        Issue time (unix seconds); defaults to now. Tests pass it to reproduce the vectors.
     * @return string
     */
    public function create_ticket( string $site_id, int $user_id, string $secret, ?int &$expiry_ref = null, ?int $now = null ) {
        $now        = $now ?? time();
        $expiry_ref = $now + self::TICKET_TTL;

        $payload = [
            'v'       => self::TICKET_VERSION,
            'site_id' => $site_id,
            'user_id' => $user_id,
            'scope'   => self::TICKET_SCOPE,
            'iat'     => $now,
            'exp'     => $expiry_ref,
        ];
        // Plain json_encode: this class runs without WordPress in unit tests.
        $json = json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
        return $this->encode( $json ) . '.' . $this->sign( $json, $secret );
    }

    public function encode( string $bytes ) {
        return sodium_bin2base64( $bytes, self::B64 );
    }

    public function decode( string $text ) {
        return sodium_base642bin( $text, self::B64 );
    }

    /**
     * @param  string $keypair Raw sodium key pair.
     * @return array{secret: string, public: string}
     */
    private function export_keypair( string $keypair ) {
        return [
            'secret' => $this->encode( sodium_crypto_sign_secretkey( $keypair ) ),
            'public' => $this->encode( sodium_crypto_sign_publickey( $keypair ) ),
        ];
    }
}
