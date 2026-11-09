<?php
namespace Bookster\Controllers;

use Bookster\Features\Auth\HttpsAuth;
use Bookster\Features\Auth\RestAuth;
use Bookster\Services\AuthService;
use Bookster\Services\JwtService;
use Bookster\Services\LoginThrottleService;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Staff JWT session endpoints (mobile app login).
 *
 * @method static JwtController get_instance()
 */
class JwtController extends BaseRestController {
    use SingletonTrait;

    /** @var JwtService */
    private $jwt_service;
    /** @var AuthService */
    private $auth_service;
    /** @var LoginThrottleService */
    private $login_throttle;

    protected function __construct() {
        $this->jwt_service    = JwtService::get_instance();
        $this->auth_service   = AuthService::get_instance();
        $this->login_throttle = LoginThrottleService::get_instance();

        $this->init_hooks();
    }

    protected function init_hooks() {
        register_rest_route(
            self::REST_NAMESPACE,
            '/auth/token',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_jwt_login' ],
                    'permission_callback' => [ HttpsAuth::class, 'require_https' ],
                    'args'                => [
                        'username' => [
                            'type'     => 'string',
                            'required' => true,
                        ],
                        'password' => [
                            'type'     => 'string',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/auth/token/qr',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_create_qr_token' ],
                    'permission_callback' => [ HttpsAuth::class, 'require_https_and_login' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/auth/me',
            [
                [
                    'methods'             => 'GET',
                    'callback'            => [ $this, 'exec_get_me' ],
                    'permission_callback' => [ RestAuth::class, 'require_staff' ],
                ],
            ]
        );

        $refresh_token_args = [
            'refreshToken' => [
                'type'     => 'string',
                'required' => true,
            ],
        ];

        register_rest_route(
            self::REST_NAMESPACE,
            '/auth/token/refresh',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_refresh_token' ],
                    'permission_callback' => [ HttpsAuth::class, 'require_https' ],
                    'args'                => $refresh_token_args,
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/auth/token/revoke',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [ $this, 'exec_revoke_token' ],
                    'permission_callback' => '__return_true',
                    'args'                => $refresh_token_args,
                ],
            ]
        );
    }

    /**
     * @param  \WP_REST_Request $request
     * @param  string           $key
     * @return mixed|null
     */
    public static function read_body_param( \WP_REST_Request $request, $key ) {
        $json_params = $request->get_json_params();
        if ( is_array( $json_params ) && array_key_exists( $key, $json_params ) ) {
            return $json_params[ $key ];
        }
        return $request->get_body_params()[ $key ] ?? null;
    }

    public function jwt_login( \WP_REST_Request $request ) {
        $username = self::read_body_param( $request, 'username' );
        $password = self::read_body_param( $request, 'password' );
        if ( ! is_string( $username ) || '' === $username || ! is_string( $password ) || '' === $password ) {
            return new \WP_Error(
                'bookster_credentials_not_in_body',
                __( 'Send the username and password in the request body.', 'bookster' ),
                [ 'status' => 400 ]
            );
        }

        $client_ip   = $this->login_throttle->get_client_ip();
        $retry_after = $this->login_throttle->get_retry_after( $username, $client_ip );
        if ( $retry_after > 0 ) {
            return $this->too_many_attempts_response( $retry_after );
        }

        add_filter( 'application_password_is_api_request', '__return_false' );
        $user = wp_authenticate( $username, $password );
        remove_filter( 'application_password_is_api_request', '__return_false' );

        if ( is_wp_error( $user ) ) {
            $this->login_throttle->record_failure( $username, $client_ip );
            return new \WP_Error(
                'bookster_invalid_credentials',
                __( 'Incorrect username or password.', 'bookster' ),
                [ 'status' => 401 ]
            );
        }

        if ( ! $this->jwt_service->is_staff( $user ) ) {
            // A right password on a customer account still counts: the 403 confirms the password.
            $this->login_throttle->record_failure( $username, $client_ip );
            return $this->jwt_service->not_staff_error();
        }

        $this->login_throttle->clear( $username, $client_ip );
        return $this->jwt_service->issue_tokens( $user );
    }

    /**
     * WP_Error cannot carry headers, so the 429 is a response in the same { code, message, data } shape.
     *
     * @param  int $retry_after Seconds.
     * @return \WP_REST_Response
     */
    private function too_many_attempts_response( $retry_after ) {
        $minutes  = (int) ceil( $retry_after / MINUTE_IN_SECONDS );
        $response = new \WP_REST_Response(
            [
                'code'    => 'bookster_too_many_attempts',
                'message' => sprintf(
                    /* translators: %d: minutes until the next sign-in attempt */
                    _n( 'Too many sign-in attempts. Try again in %d minute.', 'Too many sign-in attempts. Try again in %d minutes.', $minutes, 'bookster' ),
                    $minutes
                ),
                'data'    => [ 'status' => 429 ],
            ],
            429
        );
        $response->header( 'Retry-After', (string) $retry_after );
        return $response;
    }

    /**
     * Issue a short-lived session for the logged-in user to hand to the
     * mobile app through a QR code. Cookie auth only counts with a valid
     * REST nonce, which also guards against CSRF.
     */
    public function create_qr_token() {
        $user = wp_get_current_user();
        if ( ! $this->jwt_service->is_staff( $user ) ) {
            return $this->jwt_service->not_staff_error();
        }

        $tokens = $this->jwt_service->issue_tokens( $user, JwtService::QR_REFRESH_TOKEN_TTL );
        if ( is_wp_error( $tokens ) ) {
            return $tokens;
        }

        // Only the refresh token goes into the QR; the browser never needs a usable access token.
        // expiresIn lets the client count down without trusting its own clock.
        return [
            'refreshToken'          => $tokens['refreshToken'],
            'refreshTokenExpiresAt' => $tokens['refreshTokenExpiresAt'],
            'expiresIn'             => JwtService::QR_REFRESH_TOKEN_TTL,
        ];
    }

    public function get_me() {
        $agent = $this->auth_service->get_agent_record_of_current_user();

        return [
            'wpUserInfo'  => $this->auth_service->get_wp_user_info(),
            'agentRecord' => null !== $agent ? $agent->to_array() : null,
        ];
    }

    public function refresh_token( \WP_REST_Request $request ) {
        return $this->jwt_service->refresh( self::read_body_param( $request, 'refreshToken' ) );
    }

    public function revoke_token( \WP_REST_Request $request ) {
        $result = $this->jwt_service->revoke( self::read_body_param( $request, 'refreshToken' ) );
        return is_wp_error( $result ) ? $result : [ 'revoked' => true ];
    }

    /*
     * These write, but run through exec_read (no DB transaction): JwtService
     * serializes session writes with a named lock that must not be released
     * before the writes are visible to other requests. See JwtService.
     */

    public function exec_jwt_login( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'jwt_login' ], $request );
    }

    public function exec_create_qr_token( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'create_qr_token' ], $request );
    }

    public function exec_get_me( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'get_me' ], $request );
    }

    public function exec_refresh_token( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'refresh_token' ], $request );
    }

    public function exec_revoke_token( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'revoke_token' ], $request );
    }
}
