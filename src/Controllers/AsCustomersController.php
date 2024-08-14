<?php
namespace Bookster\Controllers;

use Bookster\Services\CustomersService;
use Bookster\Services\AppointmentsService;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Errors\ForbiddenException;
use Bookster\Models\CustomerModel;
use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Utils\ArrayUtils;

/**
 * As Customer Controller
 *
 * @method static AsCustomersController get_instance()
 */
class AsCustomersController extends BaseRestController {
    use SingletonTrait;

    /** @var CustomersService */
    private $customers_service;
    /** @var AppointmentsService */
    private $appointments_service;

    protected function __construct() {
        $this->customers_service    = CustomersService::get_instance();
        $this->appointments_service = AppointmentsService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        $customer_id_args = [
            'customer_id' => [
                'type'     => 'number',
                'required' => true,
            ],
        ];

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-customer/(?P<customer_id>\d+)/profile',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_profile' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                    'args'                => $customer_id_args,
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-customer/profile',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_profile' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-customer/(?P<customer_id>\d+)/appointments',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_get_appointments_by_customer' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                    'args'                => $customer_id_args,
                ],
            ]
        );
    }

    public function get_profile( \WP_REST_Request $request ) {
        $customer = $this->require_customer_is_current_user( $request->get_param( 'customer_id' ) );

        return $customer->to_array_for_customer_role();
    }

    public function patch_profile( \WP_REST_Request $request ) {
        $customer_id  = $request->get_param( 'customer_id' );
        $args         = $request->get_json_params();
        $current_user = wp_get_current_user();

        $update_args               = ArrayUtils::pick(
            $args,
            [ 'first_name', 'last_name', 'phone', 'customer_note' ]
        );
        $update_args['wp_user_id'] = $current_user->ID;

        if ( null !== $customer_id ) {
            // update record with customer_id
            $customer = $this->require_customer_is_current_user( $customer_id );
            $customer->update( $update_args );

            return $customer->to_array_for_customer_role();
        }

        $customer = $this->customers_service->find_one_with_info( [ 'email' => $current_user->user_email ] );

        if ( null === $customer ) {
            // create new customer record
            $update_args['email'] = $current_user->user_email;
            $customer             = $this->customers_service->insert( $update_args );
        } else {
            // customer record existed
            $customer->update( $update_args );
        }

        return $customer->to_array_for_customer_role();
    }

    public function get_appointments_by_customer( \WP_REST_Request $request ) {
        $customer_id = $request->get_param( 'customer_id' );
        $this->require_customer_is_current_user( $customer_id );

        $args         = $request->get_json_params();
        $args         = array_merge( $args, [ 'appt_customer.customer_id' => $customer_id ] );
        $appointments = $this->appointments_service->query_where_with_info( $args );
        $total        = $this->appointments_service->count_where_with_info( $args );

        $data = array_map(
            function( $appointment ) {
                return $appointment->to_array_for_customer_role();
            },
            $appointments
        );

        return [
            'data'  => $data,
            'total' => $total,
        ];
    }

    public function exec_get_profile( $request ) {
        return $this->exec_read( [ $this, 'get_profile' ], $request );
    }

    public function exec_patch_profile( $request ) {
        return $this->exec_write( [ $this, 'patch_profile' ], $request );
    }

    public function exec_get_appointments_by_customer( $request ) {
        return $this->exec_read( [ $this, 'get_appointments_by_customer' ], $request );
    }

    private function require_customer_is_current_user( int $customer_id ): CustomerModel {
        if ( ! is_user_logged_in() ) {
            throw new ForbiddenException( 'Please Login !!' );
        }

        $customer = $this->customers_service->find_by_id_with_info( $customer_id );

        if ( get_current_user_id() !== $customer->wp_user_id ) {
            throw new ForbiddenException( "You don't have Permisson to do this !!" );
        }

        return $customer;
    }
}
