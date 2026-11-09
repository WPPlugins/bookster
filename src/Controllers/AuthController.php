<?php
namespace Bookster\Controllers;

use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Services\CustomersService;
use Bookster\Services\AuthService;
use Bookster\Services\SettingsService;
use Bookster\Services\AppointmentsService;
use Bookster\Services\BookingMetasService;
use Bookster\Services\BookingRequestService;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Constants\DataKey;

/**
 * Authentication Controller
 *
 * @method static AuthController get_instance()
 */
class AuthController extends BaseRestController {
    use SingletonTrait;

    /** @var CustomersService */
    private $customers_service;
    /** @var AuthService */
    private $auth_service;
    /** @var SettingsService */
    private $settings_service;
    /** @var AppointmentsService */
    private $appointments_service;
    /** @var BookingMetasService */
    private $booking_metas_service;
    /** @var BookingRequestService */
    private $booking_request_service;

    protected function __construct() {
        $this->customers_service       = CustomersService::get_instance();
        $this->auth_service            = AuthService::get_instance();
        $this->settings_service        = SettingsService::get_instance();
        $this->appointments_service    = AppointmentsService::get_instance();
        $this->booking_metas_service   = BookingMetasService::get_instance();
        $this->booking_request_service = BookingRequestService::get_instance();

        $this->init_hooks();
    }

    protected function init_hooks() {

        register_rest_route(
            self::REST_NAMESPACE,
            'auth/login',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_login' ],
                    'permission_callback' => '__return_true',
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            'auth/logout',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_logout' ],
                    'permission_callback' => '__return_true',
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            'auth/wp-user/email-exists',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_email_exists' ],
                    'permission_callback' => '__return_true',
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            'auth/google-login',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_google_login' ],
                    'permission_callback' => '__return_true',
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            'auth/facebook-login',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_facebook_login' ],
                    'permission_callback' => '__return_true',
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/auth/create-account',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_create_account' ],
                    'permission_callback' => '__return_true',
                ],
            ]
        );
    }

    public function login( \WP_REST_Request $request ) {
        $args     = $request->get_json_params();
        $username = $args['username'];
        $password = $args['password'];
        $remember = $args['remember'];

        $this->auth_service->login( $username, $password, $remember );
        $customer = $this->auth_service->get_customer_record_of_current_user();
        $agent    = $this->auth_service->get_agent_record_of_current_user();

        $result = [
            'wpUserInfo'     => $this->auth_service->get_wp_user_info(),
            'customerRecord' => null !== $customer ? $customer->to_array() : null,
            'agentRecord'    => null !== $agent ? $agent->to_array() : null,
        ];

        if ( isset( $args['bookingRequestInput'] ) ) {
            $current_user                  = wp_get_current_user();
            $valid                         = $this->booking_request_service->validate_contact(
                $args['bookingRequestInput'],
                $current_user->user_email,
                $customer
            );
            $result['bookingRequestValid'] = $valid;
        }

        return $result;
    }

    public function logout() {
        wp_logout();
    }

    public function check_wp_user_email_exists( \WP_REST_Request $request ) {
        $args = (array) $request->get_json_params();
        if ( ! isset( $args['email'] ) || ! is_string( $args['email'] ) ) {
            throw new InvalidArgumentException( 'email must be a string.' );
        }
        $email_exists = email_exists( $args['email'] );
        $result       = [
            'emailExists' => false !== $email_exists && 0 !== $email_exists,
        ];

        if ( isset( $args['bookingRequestInput'] ) ) {
            $customer                      = $this->customers_service->find_one_with_info( [ 'email' => $args['email'] ] );
            $valid                         = $this->booking_request_service->validate_contact(
                $args['bookingRequestInput'],
                $args['email'],
                $customer
            );
            $result['bookingRequestValid'] = $valid;
        }

        return $result;
    }

    public function create_account( $request ) {
        $args           = $request->get_json_params();
        $email          = $args['email'];
        $appointment_id = $args['appointment_id'];
        $preview_code   = $args['preview_code'];

        $unauthorized_error = new \WP_Error(
            'bookster_unauthorized',
            __( 'Sorry, do not have permission to create account.', 'bookster' ),
            [ 'status' => 403 ]
        );

        $account_settings = $this->settings_service->get_permissions_settings()['account'];
        if ( true !== $account_settings['enable_guest_booking'] || true !== $account_settings['allow_account_create_when_booking'] ) {
            return $unauthorized_error;
        }

        $user = get_user_by( 'email', $email );
        if ( false !== $user ) {
            return $unauthorized_error;
        }

        $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        if ( null === $appointment ) {
            return $unauthorized_error;
        }

        $customer = false;
        foreach ( $appointment->bookings as $appt_booking ) {
            // Guest bookings have no customer record to attach an account to.
            if ( empty( $appt_booking->customer_id ) ) {
                continue;
            }
            if ( $appt_booking->customer->email === $email ) {
                $customer = $this->customers_service->find_by_id_with_info( $appt_booking->customer->customer_id );
                break;
            }
        }
        if ( false === $customer ) {
            return $unauthorized_error;
        }

        $preview_code_meta = $this->booking_metas_service->get_by_meta_key( $appointment_id, $customer->customer_id, DataKey::BOOKING_META_PREVIEW_CODE );
        if ( null === $preview_code_meta || $preview_code_meta->meta_value !== $preview_code ) {
            return $unauthorized_error;
        }

        // Validation Passed
        $first_name = $customer->first_name;
        $last_name  = $customer->last_name;

        $wp_user_id = $this->customers_service->connect( $email, $first_name, $last_name );
        do_action( 'register_new_user', $wp_user_id );

        $this->customers_service->update( $customer->customer_id, [ 'wp_user_id' => $wp_user_id ] );
        return [
            'customer_id' => $customer->customer_id,
        ];
    }

    public function google_login( \WP_REST_Request $request ) {
        $args = $request->get_json_params();
        $code = $args['code'];

        $this->auth_service->login_with_google( $code );
        $customer = $this->auth_service->get_customer_record_of_current_user();
        $agent    = $this->auth_service->get_agent_record_of_current_user();

        $result = [
            'wpUserInfo'     => $this->auth_service->get_wp_user_info(),
            'customerRecord' => null !== $customer ? $customer->to_array() : null,
            'agentRecord'    => null !== $agent ? $agent->to_array() : null,
        ];

        if ( isset( $args['bookingRequestInput'] ) ) {
            $current_user                  = wp_get_current_user();
            $valid                         = $this->booking_request_service->validate_contact(
                $args['bookingRequestInput'],
                $current_user->user_email,
                $customer
            );
            $result['bookingRequestValid'] = $valid;
        }

        return $result;
    }

    public function facebook_login( \WP_REST_Request $request ) {
        $args         = $request->get_json_params();
        $access_token = $args['accessToken'];

        $this->auth_service->login_with_facebook( $access_token );
        $customer = $this->auth_service->get_customer_record_of_current_user();
        $agent    = $this->auth_service->get_agent_record_of_current_user();

        $result = [
            'wpUserInfo'     => $this->auth_service->get_wp_user_info(),
            'customerRecord' => null !== $customer ? $customer->to_array() : null,
            'agentRecord'    => null !== $agent ? $agent->to_array() : null,
        ];

        if ( isset( $args['bookingRequestInput'] ) ) {
            $current_user                  = wp_get_current_user();
            $valid                         = $this->booking_request_service->validate_contact(
                $args['bookingRequestInput'],
                $current_user->user_email,
                $customer
            );
            $result['bookingRequestValid'] = $valid;
        }

        return $result;
    }

    public function exec_patch_google_login( $request ) {
        return $this->exec_write( [ $this, 'google_login' ], $request );
    }

    public function exec_patch_facebook_login( $request ) {
        return $this->exec_write( [ $this, 'facebook_login' ], $request );
    }

    public function exec_patch_login( $request ) {
        return $this->exec_write( [ $this, 'login' ], $request );
    }

    public function exec_patch_logout( $request ) {
        return $this->exec_write( [ $this, 'logout' ], $request );
    }

    public function exec_patch_email_exists( $request ) {
        return $this->exec_read( [ $this, 'check_wp_user_email_exists' ], $request );
    }

    public function exec_create_account( $request ) {
        return $this->exec_write( [ $this, 'create_account' ], $request );
    }
}
