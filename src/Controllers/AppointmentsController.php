<?php
namespace Bookster\Controllers;

use Bookster\Features\Booking\BookedRange;
use Bookster\Models\Database\WhereArgs;
use Bookster\Services\AppointmentsService;
use Bookster\Services\OrdersService;
use Bookster\Services\BookingsService;
use Bookster\Services\BookingEventService;
use Bookster\Services\AppointmentMetasService;
use Bookster\Services\TransactionsService;
use Bookster\Services\CustomersService;
use Bookster\Services\ServicesService;
use Bookster\Services\StaffSlotCheckService;
use Bookster\Services\EmailService;
use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Booking\GuestInfo;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Enums\PaymentStatusEnum;
use Bookster\Models\AppointmentModel;

/**
 * API Controller for Appointment Models
 *
 * @method static AppointmentsController get_instance()
 */
class AppointmentsController extends BaseRestController {
    use SingletonTrait;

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

    public function query_booked_appointments_by_agent( \WP_REST_Request $request ) {
        $payload                         = $request->get_json_params();
        [ $datetime_min, $datetime_max ] = BookedRange::require( $payload );
        $agent_ids                       = array_values( array_filter( array_map( 'absint', (array) ( $payload['agent_ids'] ?? [] ) ) ) );
        if ( ! $agent_ids || count( $agent_ids ) > 100 ) {
            throw new InvalidArgumentException( 'agent_ids must list 1 to 100 agents.' );
        }

        $appts_by_agent = $this->appointments_service->query_booked_appts_with_info(
            [
                'datetime_start' => [
                    'operator' => 'BETWEEN',
                    'min'      => $datetime_min,
                    'max'      => $datetime_max,
                ],

                'in_args'        => [
                    'agent_id'    => [
                        'values'      => $agent_ids,
                        'placeholder' => '%d',
                        'alias'       => 'assignment',
                    ],

                    'book_status' => [
                        'values'      => [ BookStatusEnum::PENDING, BookStatusEnum::APPROVED ],
                        'placeholder' => '%s',
                        'alias'       => 'booking',
                    ],
                ],
            ]
        );

        $appts_by_agent = array_map(
            function( $appointment ) {
                return $appointment->to_array();
            },
            $appts_by_agent
        );
        return $appts_by_agent;
    }

    public function query_booked_appointments_by_user( \WP_REST_Request $request ) {
        [ $datetime_min, $datetime_max ] = BookedRange::require( $request->get_json_params() );

        $user_id = get_current_user_id();
        if ( 0 === $user_id ) {
            return [];
        }
        $customer_record = $this->customers_service->find_one_with_info( [ 'wp_user_id' => $user_id ] );
        if ( null === $customer_record ) {
            return [];
        }

        $appts_by_customer = $this->appointments_service->query_booked_appts_with_info(
            [
                'datetime_start' => [
                    'operator' => 'BETWEEN',
                    'min'      => $datetime_min,
                    'max'      => $datetime_max,
                ],

                'in_args'        => [
                    'customer_id' => [
                        'values'      => [ $customer_record->customer_id ],
                        'placeholder' => '%d',
                        'alias'       => 'booking',
                    ],

                    'book_status' => [
                        'values'      => [ BookStatusEnum::PENDING, BookStatusEnum::APPROVED ],
                        'placeholder' => '%s',
                        'alias'       => 'booking',
                    ],
                ],
            ],
            true
        );

        // Only the requester's own bookings keep their customer_id; co-attendees stay anonymous.
        $own_customer_id   = (int) $customer_record->customer_id;
        $appts_by_customer = array_map(
            function( $appointment ) use ( $own_customer_id ) {
                $data             = $appointment->to_array();
                $data['bookings'] = array_map(
                    static function ( $booking ) use ( $own_customer_id ) {
                        $booking                = (array) $booking;
                        $booking['customer_id'] = (int) ( $booking['customer_id'] ?? 0 ) === $own_customer_id ? $own_customer_id : null;
                        return $booking;
                    },
                    $data['bookings'] ?? []
                );
                return $data;
            },
            $appts_by_customer
        );
        return $appts_by_customer;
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
        $bookings_input = GuestInfo::normalize_bookings_input( $payload['bookingsInput'] ?? [] );
        $appt_input     = $this->with_time_fields( (array) $appt_input, null );

        $appointment = $this->appointments_service->create_new( $appt_input, $bookings_input );

        do_action( 'bookster_manager_create_appointment', $appointment );
        $this->booking_event_service->fire_appointment_created( $appointment, [ 'trigger_by' => [ 'bookster', 'manager' ] ] );
        return $appointment->to_array();
    }

    // Update Appt and Bookings in a single transaction
    public function patch_appointment_bookings( \WP_REST_Request $request ) {
        $payload               = $request->get_json_params();
        $appt_input            = $payload['apptInput'];
        $bookings_input        = GuestInfo::normalize_bookings_input( $payload['bookingsInput'] ?? [] );
        $booking_ids_to_delete = $payload['bookingIdsToDelete'] ?? [];
        $appointment_id        = $request->get_param( 'appointment_id' );

        $old_appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        $appt_input      = $this->with_time_fields( (array) $appt_input, $old_appointment );

        $this->appointments_service->update( $appointment_id, $appt_input );
        $this->bookings_service->update_by_bookings_input( $appointment_id, $bookings_input, $booking_ids_to_delete );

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

    public function patch_appointments_bulk( \WP_REST_Request $request ) {
        $payload         = $request->get_json_params();
        $appointment_ids = $payload['ids'];
        $booking_input   = $payload['values']['bookingInput'];

        $this->validate_arguments( array_keys( $booking_input ), [ 'book_status' ] );

        $old_appointments = $this->appointments_service->find_by_ids_with_info( $appointment_ids );

        foreach ( $old_appointments as $old_appointment ) {
            foreach ( $old_appointment->bookings as $booking ) {
                $this->bookings_service->update( $booking->booking_id, $booking_input );
            }

            $new_appointment = $this->appointments_service->find_by_id_with_info( $old_appointment->appointment_id );
            do_action( 'bookster_manager_update_appointment', $new_appointment, $old_appointment );
            $this->booking_event_service->fire_appointment_updated_and_booking_events( $new_appointment, $old_appointment, [ 'trigger_by' => [ 'bookster', 'manager' ] ] );
        }

        return count( $old_appointments );
    }

    public function delete_appointments_bulk( \WP_REST_Request $request ) {
        $payload         = $request->get_json_params();
        $appointment_ids = $payload['ids'];

        $old_appointments = $this->appointments_service->find_by_ids_with_info( $appointment_ids );

        foreach ( $old_appointments as $appointment ) {
            do_action( 'bookster_manager_delete_appointment', $appointment );
            $this->booking_event_service->fire_appointment_before_delete( $appointment, [ 'trigger_by' => [ 'bookster', 'manager' ] ] );

            $this->appointments_service->delete( $appointment->appointment_id );

            $this->booking_event_service->fire_appointment_deleted( $appointment, [ 'trigger_by' => [ 'bookster', 'manager' ] ] );
        }
        return count( $old_appointments );
    }

    public function send_appointment_details_to_customer( \WP_REST_Request $request ) {
        $appointment_id  = $request->get_param( 'appointment_id' );
        $payload         = $request->get_json_params();
        $customer_emails = $payload['customer_emails'] ?? null;

        $appt = $this->appointments_service->find_by_id_with_info( $appointment_id );
        $sent = 0;
        foreach ( $appt->bookings as $booking ) {
            $email = $booking->customer->email ?? $booking->guest_info['email'] ?? null;
            if ( empty( $email ) ) {
                continue;
            }
            if ( null !== $customer_emails && ! in_array( $email, $customer_emails, true ) ) {
                continue;
            }
            $this->email_service->send_appt_notice_customer( $appt, $booking, 'manual_resend_appt_customer' );
            ++$sent;
        }

        if ( 0 === $sent ) {
            return new \WP_Error( 'bookster_no_customer_email', __( 'This appointment has no customer email.', 'bookster' ), [ 'status' => 400 ] );
        }
        return true;
    }

    public function send_appointment_details_to_agent( \WP_REST_Request $request ) {
        $appointment_id = $request->get_param( 'appointment_id' );
        $appt           = $this->appointments_service->find_by_id_with_info( $appointment_id );
        return $this->email_service->send_appt_notice_agent( $appt, $appt->bookings[0], 'manual_resend_appt_agent' );
    }

    public function exec_query_booked_appointments_by_agent( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'query_booked_appointments_by_agent' ], $request );
    }

    public function exec_query_booked_appointments_by_user( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'query_booked_appointments_by_user' ], $request );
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

    public function exec_patch_appointments_bulk( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'patch_appointments_bulk' ], $request );
    }

    public function exec_delete_appointments_bulk( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'delete_appointments_bulk' ], $request );
    }

    public function exec_send_appointment_details_to_customer( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'send_appointment_details_to_customer' ], $request );
    }

    public function exec_send_appointment_details_to_agent( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'send_appointment_details_to_agent' ], $request );
    }
}
