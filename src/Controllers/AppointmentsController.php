<?php
namespace Bookster\Controllers;

use Bookster\Services\RecordRefsService;
use Bookster\Models\Database\WhereArgs;
use Bookster\Services\AppointmentsService;
use Bookster\Services\OrdersService;
use Bookster\Services\BookingsService;
use Bookster\Services\BookingEventService;
use Bookster\Services\AppointmentMetasService;
use Bookster\Services\TransactionsService;
use Bookster\Services\CustomersService;
use Bookster\Services\ServicesService;
use Bookster\Services\OrderGuardService;
use Bookster\Services\StaffSlotCheckService;
use Bookster\Services\EmailService;
use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Booking\BookingContact;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Enums\PaymentStatusEnum;
use Bookster\Models\AppointmentModel;
use Bookster\Controllers\Appointments\BookedAppointmentRoutesTrait;
use Bookster\Controllers\Appointments\AppointmentBatchRoutesTrait;

/**
 * API Controller for Appointment Models
 *
 * @method static AppointmentsController get_instance()
 */
class AppointmentsController extends BaseRestController {
    use SingletonTrait;
    use BookedAppointmentRoutesTrait;
    use AppointmentBatchRoutesTrait;

    /** @var AppointmentsService */
    private $appointments_service;
    /** @var BookingsService */
    private $bookings_service;
    /** @var BookingEventService */
    private $booking_event_service;
    /** @var AppointmentMetasService */
    private $appointment_metas_service;
    /** @var CustomersService */
    private $customers_service;
    /** @var TransactionsService */
    private $transactions_service;
    /** @var EmailService */
    private $email_service;

    protected function __construct() {
        $this->appointments_service      = AppointmentsService::get_instance();
        $this->bookings_service          = BookingsService::get_instance();
        $this->booking_event_service     = BookingEventService::get_instance();
        $this->appointment_metas_service = AppointmentMetasService::get_instance();
        $this->customers_service         = CustomersService::get_instance();
        $this->transactions_service      = TransactionsService::get_instance();
        $this->email_service             = EmailService::get_instance();

        $this->init_hooks();
    }

    protected function init_hooks() {
        register_rest_route(
            self::REST_NAMESPACE,
            '/refs',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_ref' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => [
                        'code' => [
                            'type'     => 'string',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/appointments',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_post_appointment' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/appointments/booked-by-agent',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_query_booked_appointments_by_agent' ],
                    'permission_callback' => '__return_true',
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/appointments/booked-by-user',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_query_booked_appointments_by_user' ],
                    'permission_callback' => '__return_true',
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/appointments/query',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_query_appointments' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/appointments/counter',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_counter_appointments' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/appointments/count',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_count_appointments' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/appointments/bulk-action',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_appointments_bulk' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                ],
                [
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => [ $this, 'exec_delete_appointments_bulk' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                ],
            ]
        );

        $appointment_id_args = [
            'appointment_id' => [
                'type'              => 'number',
                'required'          => true,
                'sanitize_callback' => 'absint',
            ],
        ];
        register_rest_route(
            self::REST_NAMESPACE,
            '/appointments/(?P<appointment_id>\d+)',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_appointment' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => $appointment_id_args,
                ],
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_appointment' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => $appointment_id_args,
                ],
                [
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => [ $this, 'exec_delete_appointment' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => $appointment_id_args,
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/appointments/(?P<appointment_id>\d+)/details',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_appointment_details' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => $appointment_id_args,
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/appointments/(?P<appointment_id>\d+)/bookings',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_appointment_bookings' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => $appointment_id_args,
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/appointments/(?P<appointment_id>\d+)/bookings/book-status',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_appointment_bookings_book_status' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => $appointment_id_args,
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/appointments/(?P<appointment_id>\d+)/resend-email-to-customer',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_send_appointment_details_to_customer' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => $appointment_id_args,
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/appointments/(?P<appointment_id>\d+)/resend-email-to-agent',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_send_appointment_details_to_agent' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => $appointment_id_args,
                ],
            ]
        );
    }

    public function query_appointments( \WP_REST_Request $request ) {
        $params                   = (array) $request->get_json_params();
        $group_orders             = ! empty( $params['group_orders'] );
        $args                     = WhereArgs::from_request( array_diff_key( $params, [ 'group_orders' => 1 ] ) );
        [ $appointments, $total ] = $this->appointments_service->query_list_page( $args, $group_orders );

        $appointments = apply_filters( 'bookster_query_appointments_models', $appointments );
        $data         = array_map(
            function( $appointment ) {
                return $appointment->to_array();
            },
            $appointments
        );
        if ( $group_orders ) {
            $data = OrdersService::get_instance()->with_groups( $data );
        }

        return [
            'data'  => $data,
            'total' => $total,
        ];
    }

    public function count_appointments( \WP_REST_Request $request ) {
        $args  = WhereArgs::from_request( (array) $request->get_json_params() );
        $count = $this->appointments_service->count_where_with_info( $args );

        return $count;
    }

    public function counter_appointments( \WP_REST_Request $request ) {
        $pending_args     = [
            'in_args' => [
                'book_status' => [
                    'values'      => [
                        BookStatusEnum::PENDING,
                    ],
                    'placeholder' => '%s',
                    'alias'       => 'booking',
                ],
            ],
        ];
        $incomplete_args  = [
            'in_args' => [
                'payment_status' => [
                    'values'      => [
                        PaymentStatusEnum::INCOMPLETE,
                    ],
                    'placeholder' => '%s',
                    'alias'       => 'booking',
                ],
            ],
        ];
        $pending_count    = $this->appointments_service->count_where_with_info( $pending_args );
        $incomplete_count = $this->appointments_service->count_where_with_info( $incomplete_args );

        return [
            'book_status_pending'       => $pending_count,
            'payment_status_incomplete' => $incomplete_count,
        ];
    }

    public function get_appointment( \WP_REST_Request $request ) {
        $appointment_id = $request->get_param( 'appointment_id' );
        $appointment    = $this->appointments_service->find_by_id_with_info( $appointment_id );

        $appointment = apply_filters( 'bookster_get_appointment_model', $appointment );
        return $appointment->to_array();
    }

    public function get_appointment_details( \WP_REST_Request $request ) {
        $appointment_id = $request->get_param( 'appointment_id' );
        $appointment    = $this->appointments_service->find_by_id_with_info( $appointment_id );

        $transactions = $this->transactions_service->get_by_appt_id( $appointment_id );

        $appointment = apply_filters( 'bookster_get_appointment_model', $appointment );
        return [
            'appointment'  => $appointment->to_array(),
            'transactions' => array_map(
                function( $transaction ) {
                    return $transaction->to_array();
                },
                $transactions
            ),
        ];
    }

    public function post_appointment( \WP_REST_Request $request ) {
        $payload        = $request->get_json_params();
        $appt_input     = $payload['apptInput'];
        $bookings_input = BookingContact::normalize_bookings_input( $payload['bookingsInput'] ?? [] );
        $appt_input     = $this->with_time_fields( (array) $appt_input, null );
        $bookings_input = $this->bookings_service->staff_contacts( $bookings_input );

        $appointment = $this->appointments_service->create_new( $appt_input, $bookings_input );

        do_action( 'bookster_manager_create_appointment', $appointment );
        $this->booking_event_service->fire_appointment_created( $appointment, [ 'trigger_by' => [ 'bookster', 'manager' ] ] );
        return $appointment->to_array();
    }

    // Update Appt and Bookings in a single transaction
    public function patch_appointment_bookings( \WP_REST_Request $request ) {
        $payload               = $request->get_json_params();
        $appt_input            = $payload['apptInput'];
        $bookings_input        = BookingContact::normalize_bookings_input( $payload['bookingsInput'] ?? [] );
        $booking_ids_to_delete = $payload['bookingIdsToDelete'] ?? [];
        $appointment_id        = $request->get_param( 'appointment_id' );

        $old_appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        $appt_input      = $this->with_time_fields( (array) $appt_input, $old_appointment );
        $bookings_input  = $this->bookings_service->staff_contacts( $bookings_input );

        $this->appointments_service->update( $appointment_id, $appt_input, $bookings_input );
        $this->bookings_service->update_by_bookings_input( $appointment_id, $bookings_input, $booking_ids_to_delete );
        OrderGuardService::get_instance()->require_swaps_saved();

        $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        do_action( 'bookster_manager_update_appointment', $appointment, $old_appointment );
        $this->booking_event_service->fire_appointment_updated_and_booking_events( $appointment, $old_appointment, [ 'trigger_by' => [ 'bookster', 'manager' ] ] );

        return $appointment->to_array();
    }

    // Update each Bookings book_status in a single transaction
    public function patch_appointment_bookings_book_status( \WP_REST_Request $request ) {
        $payload        = $request->get_json_params();
        $book_status    = $payload['book_status'];
        $appointment_id = $request->get_param( 'appointment_id' );

        $old_appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );

        foreach ( $old_appointment->bookings as $booking ) {
            $this->bookings_service->update( $booking->booking_id, [ 'book_status' => $book_status ] );
        }

        $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        do_action( 'bookster_manager_update_appointment', $appointment, $old_appointment );
        $this->booking_event_service->fire_appointment_updated_and_booking_events( $appointment, $old_appointment, [ 'trigger_by' => [ 'bookster', 'manager' ] ] );

        return $appointment->to_array();
    }

    // Only Update Appt Model
    public function patch_appointment( \WP_REST_Request $request ) {
        $appt_input     = $request->get_json_params();
        $appointment_id = $request->get_param( 'appointment_id' );

        $old_appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        $appt_input      = $this->with_time_fields( (array) $appt_input, $old_appointment );

        $this->appointments_service->update(
            $appointment_id,
            $appt_input
        );

        $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        do_action( 'bookster_manager_update_appointment', $appointment, $old_appointment );
        $this->booking_event_service->fire_appointment_updated( $appointment, $old_appointment, [ 'trigger_by' => [ 'bookster', 'manager' ] ] );

        return $appointment->to_array();
    }

    /**
     * Recomputes the time columns from the start, length and buffers, as every other write path does.
     *
     * @param array                 $appt_input
     * @param AppointmentModel|null $old_appointment Null for a new appointment.
     * @return array
     * @throws InvalidArgumentException When the appointment would end past midnight.
     */
    private function with_time_fields( array $appt_input, ?AppointmentModel $old_appointment ): array {
        $service_id = (int) ( $appt_input['service_id'] ?? ( null === $old_appointment ? 0 : $old_appointment->service_id ) );
        $service    = ServicesService::get_instance()->find_by_id_with_info( $service_id );
        $stored     = null === $old_appointment ? null : StaffSlotCheckService::stored_time( $old_appointment );

        return StaffSlotCheckService::get_instance()->with_time_fields( $appt_input, $stored, $service )[0];
    }

    public function delete_appointment( \WP_REST_Request $request ) {
        $appointment_id = $request->get_param( 'appointment_id' );

        $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        do_action( 'bookster_manager_delete_appointment', $appointment );
        $this->booking_event_service->fire_appointment_before_delete( $appointment, [ 'trigger_by' => [ 'bookster', 'manager' ] ] );

        $success = $this->appointments_service->delete( $appointment_id );

        $this->booking_event_service->fire_appointment_deleted( $appointment, [ 'trigger_by' => [ 'bookster', 'manager' ] ] );
        return $success;
    }

    public function exec_query_appointments( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'query_appointments' ], $request );
    }

    public function exec_count_appointments( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'count_appointments' ], $request );
    }

    public function exec_counter_appointments( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'counter_appointments' ], $request );
    }

    public function exec_get_appointment( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'get_appointment' ], $request );
    }

    public function exec_get_appointment_details( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'get_appointment_details' ], $request );
    }

    public function exec_post_appointment( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'post_appointment' ], $request );
    }

    public function exec_patch_appointment( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'patch_appointment' ], $request );
    }

    public function exec_patch_appointment_bookings( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'patch_appointment_bookings' ], $request );
    }

    public function exec_patch_appointment_bookings_book_status( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'patch_appointment_bookings_book_status' ], $request );
    }

    public function exec_delete_appointment( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'delete_appointment' ], $request );
    }

    public function exec_get_ref( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'get_ref' ], $request );
    }

    /**
     * A booking or order by its ref, for staff search.
     *
     * @param \WP_REST_Request $request
     */
    public function get_ref( \WP_REST_Request $request ) {
        return RecordRefsService::get_instance()->search(
            (string) $request->get_param( 'code' ),
            function () {
                return true;
            }
        );
    }
}
