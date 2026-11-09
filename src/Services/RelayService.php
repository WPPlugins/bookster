<?php
namespace Bookster\Services;

use Bookster\Features\Errors\RelayException;
use Bookster\Features\Logger;
use Bookster\Features\Utils\SingletonTrait;

/**
 * The site's account with the Bookster relay: an Ed25519 key pair, created on first use and
 * registered lazily. The relay knows only the public key; the secret never leaves this option.
 *
 * The key is tied to the site's home URL through a hash. Clone and migration tools rewrite URLs inside
 * serialized options but not hashes, so a staging copy notices the change, gets a fresh key and registers
 * as its own site — a copy can never sign for the original.
 *
 * @method static RelayService get_instance()
 */
class RelayService extends BaseService {
    use SingletonTrait;

    public const RELAY_ACCOUNT_OPTION = 'bookster_relay_account';

    /** After a failed registration, skip the relay for this long instead of blocking every request. */
    public const FAILURE_COOLDOWN = 2 * MINUTE_IN_SECONDS;
    /** A re-registration request within this long of the last registration reuses its result. */
    public const REREGISTER_MIN_INTERVAL = MINUTE_IN_SECONDS;

    private const FAILURE_TRANSIENT = 'bookster_relay_failed';
    private const REQUEST_TIMEOUT   = 10;
    private const UUID_PATTERN      = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';
    private const UNAVAILABLE       = 'Relay Server is temporarily unavailable.';

    /** @var CryptoService */
    private $crypto_service;

    protected function __construct() {
        $this->crypto_service = CryptoService::get_instance();
    }

    /**
     * Signed ticket that lets the app bind its device to this user on the relay.
     *
     * @param  int  $user_id
     * @param  bool $reregister Register again, e.g. after the relay forgot this site.
     * @return array{ticket: string, expiresAt: int}
     * @throws RelayException When the relay is unreachable or refuses the site.
     */
    public function issue_ticket( int $user_id, bool $reregister = false ) {
        $relay_account = $this->get_registered_relay_account( $reregister );

        $expiry = 0;
        return [
            'ticket'    => $this->crypto_service->create_ticket(
                $relay_account['site_id'],
                $user_id,
                $relay_account['secret'],
                $expiry
            ),
            'expiresAt' => $expiry,
        ];
    }

    /**
     * Asks the relay to push to this site's users. Does nothing when the site never connected.
     * The relay forgets idle sites, so an `unknown_site` answer registers again and resends once.
     *
     * @param  array<int, array{user_id: int, title: string, body: string, data: array}> $messages
     * @return void
     * @throws RelayException When the relay is unreachable or refuses the request.
     */
    public function notify( array $messages ) {
        $relay_account = $this->get_connected_account();
        if ( null === $relay_account || empty( $messages ) ) {
            return;
        }
        if ( false !== get_transient( self::FAILURE_TRANSIENT ) ) {
            throw new RelayException( self::UNAVAILABLE );
        }

        $response = $this->post_notify( $relay_account, $messages );
        if ( 401 === $response['status'] && 'unknown_site' === $response['code'] ) {
            $response = $this->post_notify( $this->get_registered_relay_account( true ), $messages );
        }
        if ( 202 !== $response['status'] ) {
            Logger::log_error(
                'Relay refused notify',
                [
                    'status' => $response['status'],
                    'code'   => $response['code'],
                ]
            );
            throw new RelayException( self::UNAVAILABLE );
        }
    }

    /**
     * Stamps each message with the site id it is sent under, which changes when the site registers again:
     * the app ignores pushes for a site id it does not know.
     *
     * @param  array   $relay_account
     * @param  array[] $messages
     * @return array{status: int, code: string, data: mixed}
     * @throws RelayException When the relay is unreachable.
     */
    private function post_notify( array $relay_account, array $messages ) {
        foreach ( $messages as &$message ) {
            $message['data']['site'] = $relay_account['site_id'];
        }
        unset( $message );

        $body = wp_json_encode( [ 'messages' => $messages ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        return $this->signed_post( '/notify', (string) $body, $relay_account['secret'], $relay_account['site_id'] );
    }

    /**
     * Signed site → relay POST.
     *
     * @param  string      $endpoint Path under the relay base URL, e.g. /sites.
     * @param  string      $body     Exact JSON bytes sent and signed.
     * @param  string      $secret
     * @param  string|null $site_id  Null for registration, which has no site id yet.
     * @return array{status: int, code: string, data: mixed}
     * @throws RelayException When the relay is unreachable; also starts the cooldown.
     */
    private function signed_post( string $endpoint, string $body, string $secret, ?string $site_id = null ) {
        $url      = BOOKSTER_RELAY_SERVER_URL . $endpoint;
        $path     = (string) wp_parse_url( $url, PHP_URL_PATH );
        $response = wp_remote_post(
            $url,
            [
                'body'        => $body,
                'headers'     => $this->crypto_service->signed_headers( 'POST', $path, $body, $secret, $site_id ),
                'timeout'     => self::REQUEST_TIMEOUT,
                'redirection' => 0,
            ]
        );
        if ( is_wp_error( $response ) ) {
            $this->fail( 'Relay unreachable', [ 'error' => $response->get_error_message() ] );
        }

        $data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        return [
            'status' => (int) wp_remote_retrieve_response_code( $response ),
            'code'   => is_array( $data ) ? (string) ( $data['error']['code'] ?? '' ) : '',
            'data'   => $data,
        ];
    }

    /**
     * Current relay account with a site id, registering when needed.
     *
     * @param  bool $reregister
     * @return array{secret: string, public: string, home_hash: string, site_id: string, registered_at: int}
     * @throws RelayException When the relay is unreachable or refuses the site.
     */
    private function get_registered_relay_account( bool $reregister ) {
        // Two attempts: a concurrent request may rotate the key while this one registers.
        for ( $attempt = 0; $attempt < 2; $attempt++ ) {
            $relay_account = $this->get_relay_account();

            if ( empty( $relay_account ) ) {
                $relay_account = $this->create_relay_account();
            }

            if ( ! $this->needs_registration( $relay_account, $reregister ) ) {
                return $relay_account;
            }
            if ( false !== get_transient( self::FAILURE_TRANSIENT ) ) {
                throw new RelayException( self::UNAVAILABLE );
            }

            $site_id = $this->register( $relay_account );

            // Store the site id only if the key it was registered with is still current.
            $current = $this->get_relay_account();
            if ( null !== $current && $current['public'] === $relay_account['public'] ) {
                $current['site_id']       = $site_id;
                $current['registered_at'] = time();
                $this->save_relay_account( $current );
                return $current;
            }
            $reregister = false;
        }//end for
        throw new RelayException( self::UNAVAILABLE );
    }

    private function needs_registration( array $relay_account, bool $reregister ) {
        if ( ! $this->is_relay_registered( $relay_account ) ) {
            return true;
        }
        return $reregister && time() - (int) ( $relay_account['registered_at'] ?? 0 ) >= self::REREGISTER_MIN_INTERVAL;
    }

    public function is_relay_registered( array $relay_account ) {
        return ! empty( $relay_account['site_id'] );
    }

    /**
     * Registers the public key and returns the site id the relay assigns.
     *
     * @param  array{secret: string, public: string} $relay_account
     * @return string
     * @throws RelayException When the relay is unreachable or refuses the site.
     */
    private function register( array $relay_account ) {
        $body     = wp_json_encode(
            [
                'url'        => $this->home(),
                'public_key' => $relay_account['public'],
            ],
            JSON_UNESCAPED_SLASHES
        );
        $response = $this->signed_post( '/sites', (string) $body, $relay_account['secret'] );

        $data    = $response['data'];
        $site_id = is_array( $data ) ? ( $data['site_id'] ?? null ) : null;
        if ( ! in_array( $response['status'], [ 200, 201 ], true ) || ! is_string( $site_id ) || ! preg_match( self::UUID_PATTERN, $site_id ) ) {
            $this->fail(
                'Relay refused registration',
                [
                    'status' => $response['status'],
                    'code'   => $response['code'],
                ]
            );
        }
        return $site_id;
    }

    /**
     * Logs the details for the site owner, starts the cooldown, and throws a generic error:
     * transport messages can carry internal hosts and IPs that app users must not see.
     *
     * @param  string $message
     * @param  array  $detail
     * @throws RelayException Always.
     */
    private function fail( string $message, array $detail ) {
        Logger::log_error( $message, $detail );
        set_transient( self::FAILURE_TRANSIENT, 1, self::FAILURE_COOLDOWN );
        throw new RelayException( self::UNAVAILABLE );
    }

    /**
     * A new key pair for this home URL, stored in place of any earlier one (missing, unreadable, or made
     * for another URL). Not registered yet.
     *
     * @return array{secret: string, public: string, home_hash: string}
     */
    private function create_relay_account() {
        $relay_account = array_merge( $this->crypto_service->generate_keypair(), [ 'home_hash' => $this->home_hash() ] );
        $this->save_relay_account( $relay_account );
        $this->flush_option_cache();
        return $relay_account;
    }

    /**
     * The registered account for this home URL, or null when the site never connected to the relay.
     * Never creates a key or calls the relay: sites that no app has connected to stay offline.
     *
     * @return array{secret: string, public: string, home_hash: string, site_id: string, registered_at: int}|null
     */
    public function get_connected_account() {
        $relay_account = $this->get_relay_account();
        return null !== $relay_account && $this->is_relay_registered( $relay_account ) ? $relay_account : null;
    }

    /**
     * The stored account when it is readable and made for this home URL, else null. A clone keeps the
     * original's option, so its hash differs.
     *
     * @return array{secret: string, public: string, home_hash: string, site_id?: string, registered_at?: int}|null
     */
    private function get_relay_account() {
        $relay_account = get_option( self::RELAY_ACCOUNT_OPTION );
        $is_current    = is_array( $relay_account )
            && is_string( $relay_account['secret'] ?? null )
            && is_string( $relay_account['public'] ?? null )
            && ( $relay_account['home_hash'] ?? null ) === $this->home_hash();
        return $is_current ? $relay_account : null;
    }

    public function save_relay_account( array $account ) {
        update_option( self::RELAY_ACCOUNT_OPTION, $account, false );
    }

    private function flush_option_cache() {
        wp_cache_delete( self::RELAY_ACCOUNT_OPTION, 'options' );
        wp_cache_delete( 'notoptions', 'options' );
    }

    /**
     * The stored `home` option, not the filtered home_url(): multilingual plugins and host-based
     * WP_HOME make home_url() vary per request, which would rotate the key back and forth.
     */
    private function home() {
        return untrailingslashit( (string) get_option( 'home' ) );
    }

    private function home_hash() {
        return hash( 'sha256', strtolower( $this->home() ) );
    }
}
