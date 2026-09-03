<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Auth\Caps;
use Bookster\Models\CustomerModel;
use Bookster\Models\AgentModel;
use Bookster\Features\Errors\WpErrorException;
use Bookster\Features\Errors\ForbiddenException;

/**
 * Auth Service
 *
 * @method static AuthService get_instance()
 */
class AuthService extends BaseService {
    use SingletonTrait;

    /** @var AgentsService */
    private $agents_service;
    /** @var CustomersService */
    private $customers_service;
    /** @var AgentModel|null|false */
    private $agent_record_of_current_user = false;

    protected function __construct() {
        $this->agents_service    = AgentsService::get_instance();
        $this->customers_service = CustomersService::get_instance();
    }

    public function login( $username, $password, $remember = true ) {
        $wp_user = wp_signon(
            [
                'user_login'    => $username,
                'user_password' => $password,
                'remember'      => $remember,
            ]
        );

        if ( is_wp_error( $wp_user ) ) {
            throw new WpErrorException( $wp_user );
        }

        wp_set_current_user( $wp_user->ID );
        wp_set_auth_cookie( $wp_user->ID, true );
        return $wp_user;
    }

    public function login_with_google( string $code ) {
        $credentials = apply_filters(
            'bookster_google_oauth_credentials',
            [
                'client_id'     => '',
                'client_secret' => '',
            ]
        );

        $token_response = wp_remote_post(
            'https://oauth2.googleapis.com/token',
            [
                'body' => [
                    'code'          => $code,
                    'client_id'     => $credentials['client_id'],
                    'client_secret' => $credentials['client_secret'],
                    'redirect_uri'  => 'postmessage',
                    'grant_type'    => 'authorization_code',
                ],
            ]
        );

        if ( is_wp_error( $token_response ) ) {
            throw new ForbiddenException( __( 'Could not connect to Google.', 'bookster' ) );
        }

        $token_body = json_decode( wp_remote_retrieve_body( $token_response ), true );

        if ( empty( $token_body['access_token'] ) ) {
            throw new ForbiddenException( __( 'Google authorization failed.', 'bookster' ) );
        }

        $userinfo_response = wp_remote_get(
            'https://www.googleapis.com/oauth2/v1/userinfo?access_token=' . rawurlencode( $token_body['access_token'] )
        );

        if ( is_wp_error( $userinfo_response ) ) {
            throw new ForbiddenException( __( 'Could not retrieve Google user info.', 'bookster' ) );
        }

        $userinfo = json_decode( wp_remote_retrieve_body( $userinfo_response ), true );

        if ( empty( $userinfo['email'] ) || empty( $userinfo['verified_email'] ) ) {
            throw new ForbiddenException( __( 'Google account email not verified.', 'bookster' ) );
        }

        $email      = sanitize_email( $userinfo['email'] );
        $first_name = $userinfo['given_name'] ?? '';
        $last_name  = $userinfo['family_name'] ?? '';

        $wp_user = get_user_by( 'email', $email );
        if ( ! $wp_user ) {
            $wp_user_id = $this->customers_service->connect( $email, $first_name, $last_name );
            $wp_user    = get_user_by( 'id', $wp_user_id );
        }

        wp_set_current_user( $wp_user->ID );
        wp_set_auth_cookie( $wp_user->ID, true );
        return $wp_user;
    }

    public function login_with_facebook( string $access_token ) {
        $fb_credentials = apply_filters( 'bookster_facebook_oauth_credentials', [] );
        if ( ! empty( $fb_credentials['client_id'] ) && ! empty( $fb_credentials['client_secret'] ) ) {
            $app_token      = $fb_credentials['client_id'] . '|' . $fb_credentials['client_secret'];
            $debug_response = wp_remote_get(
                add_query_arg(
                    [
                        'input_token'  => $access_token,
                        'access_token' => $app_token,
                    ],
                    'https://graph.facebook.com/debug_token'
                )
            );
            if ( is_wp_error( $debug_response ) ) {
                throw new ForbiddenException( __( 'Could not verify Facebook token.', 'bookster' ) );
            }
            $debug_data = json_decode( wp_remote_retrieve_body( $debug_response ), true );
            if ( empty( $debug_data['data']['is_valid'] ) || $debug_data['data']['app_id'] !== $fb_credentials['client_id'] ) {
                throw new ForbiddenException( __( 'Invalid Facebook access token.', 'bookster' ) );
            }
        }

        $userinfo_response = wp_remote_get(
            add_query_arg(
                [
                    'fields'       => 'id,first_name,last_name,email',
                    'access_token' => $access_token,
                ],
                'https://graph.facebook.com/me'
            )
        );

        if ( is_wp_error( $userinfo_response ) ) {
            throw new ForbiddenException( __( 'Could not retrieve Facebook user info.', 'bookster' ) );
        }

        $userinfo = json_decode( wp_remote_retrieve_body( $userinfo_response ), true );

        if ( ! empty( $userinfo['error']['message'] ) ) {
            throw new ForbiddenException( $userinfo['error']['message'] );
        }

        if ( empty( $userinfo['email'] ) ) {
            throw new ForbiddenException( __( 'Facebook account email not available.', 'bookster' ) );
        }

        $email      = sanitize_email( $userinfo['email'] );
        $first_name = sanitize_text_field( $userinfo['first_name'] ?? '' );
        $last_name  = sanitize_text_field( $userinfo['last_name'] ?? '' );

        $wp_user = get_user_by( 'email', $email );
        if ( ! $wp_user ) {
            $wp_user_id = $this->customers_service->connect( $email, $first_name, $last_name );
            $wp_user    = get_user_by( 'id', $wp_user_id );
        }

        wp_set_current_user( $wp_user->ID );
        wp_set_auth_cookie( $wp_user->ID, true );
        return $wp_user;
    }

    public function get_wp_user_info() {
        $is_user_logged_in = is_user_logged_in();
        if ( ! $is_user_logged_in ) {
            return [
                'isLoggedIn' => false,
            ];
        }

        $current_user = wp_get_current_user();
        return [
            'isLoggedIn'  => true,
            'avatarUrl'   => get_avatar_url( $current_user->ID ),
            'firstName'   => $current_user->first_name,
            'lastName'    => $current_user->last_name,
            'displayName' => $current_user->display_name,
            'email'       => $current_user->user_email,
            'role'        => $this->get_user_role_name(),
            'caps'        => Caps::get_current_user_caps(),
        ];
    }

    private function get_user_role_name() {
        $current_user = wp_get_current_user();
        if ( empty( $current_user->roles ) ) {
            return null;
        }
        global $wp_roles;
        return translate_user_role( $wp_roles->roles[ $current_user->roles[0] ]['name'] );
    }

    /**
     * @return AgentModel|null
     */
    public function get_agent_record_of_current_user() {
        if ( ! is_user_logged_in() ) {
            return;
        }

        if ( $this->agent_record_of_current_user !== false ) {
            return $this->agent_record_of_current_user;
        }

        $current_user                       = wp_get_current_user();
        $this->agent_record_of_current_user = $this->agents_service->find_one_with_info( [ 'email' => $current_user->user_email ] );
        return $this->agent_record_of_current_user;
    }

    /**
     * @return CustomerModel|null
     */
    public function get_customer_record_of_current_user() {
        if ( ! is_user_logged_in() ) {
            return null;
        }
        $current_user = wp_get_current_user();
        return $this->customers_service->find_one_with_info( [ 'email' => $current_user->user_email ] );
    }
}
