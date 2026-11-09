<?php
namespace Bookster\Controllers;

use Bookster\Features\Booking\BookedRange;
use Bookster\Models\Database\WhereArgs;
use Bookster\Services\AgentsService;
use Bookster\Services\AppointmentsService;
use Bookster\Services\OrdersService;
use Bookster\Services\BookingsService;
use Bookster\Services\BookingEventService;
use Bookster\Services\AssignmentsService;
use Bookster\Services\AppointmentMetasService;
use Bookster\Services\TransactionsService;
use Bookster\Features\Auth\AgentPermissions;
use Bookster\Features\Auth\Caps;
use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Utils\AgentLock;
use Bookster\Models\AppointmentModel;
use Bookster\Features\Errors\ForbiddenException;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Errors\SlotUnavailableException;
use Bookster\Features\Slot\PlacementCore;
use Bookster\Services\AppointmentMoveService;
use Bookster\Services\BookingPlacementService;
use Bookster\Services\OrderMoveService;
use Bookster\Features\Order\OrderMoveItems;
use Bookster\Services\SettingsService;
use Bookster\Services\SlotEnforcementService;
use Bookster\Models\AgentModel;
use Bookster\Features\Booking\GuestInfo;
use Bookster\Features\Booking\BookingsInputMatch;
use Bookster\Features\Booking\Details;
use Bookster\Features\Slot\StaffWriteCheck;
use Bookster\Services\ServicesService;
use Bookster\Services\StaffSlotCheckService;
use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Enums\PaymentStatusEnum;

/**
 * Agent Role Controller
 * Provide APIs for agents Role
 *
 * @method static AsAgentController get_instance()
 */
class AsAgentController extends BaseRestController {
    use SingletonTrait;

    /** @var AgentsService */
    private $agents_service;
    /** @var AppointmentsService */
    private $appointments_service;
    /** @var BookingsService */
    private $bookings_service;
    /** @var AssignmentsService */
    private $assignments_service;
    /** @var AppointmentMetasService */
    private $appointment_metas_service;
    /** @var TransactionsService */
    private $transactions_service;
    /** @var BookingEventService */
    private $booking_event_service;
    /** @var AppointmentMoveService */
    private $appointment_move_service;
    /** @var BookingPlacementService */
    private $booking_placement_service;
    /** @var OrderMoveService */
    private $order_move_service;

    protected function __construct() {
        $this->agents_service            = AgentsService::get_instance();
        $this->appointments_service      = AppointmentsService::get_instance();
        $this->bookings_service          = BookingsService::get_instance();
        $this->booking_event_service     = BookingEventService::get_instance();
        $this->assignments_service       = AssignmentsService::get_instance();
        $this->appointment_metas_service = AppointmentMetasService::get_instance();
        $this->transactions_service      = TransactionsService::get_instance();
        $this->appointment_move_service  = AppointmentMoveService::get_instance();
        $this->booking_placement_service = BookingPlacementService::get_instance();
        $this->order_move_service        = OrderMoveService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        $agent_id_args = [
            'agent_id' => [
                'type'              => 'number',
                'required'          => true,
                'sanitize_callback' => 'absint',
            ],
        ];
        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/agent',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_agent' ],
                    'permission_callback' => '__return_true',
                    'args'                => $agent_id_args,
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
            '/as-agent/(?P<agent_id>\d+)/profile',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_profile' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_profile_cap' ],
                    'args'                => $agent_id_args,
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/schedule',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_schedule' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_settings_cap' ],
                    'args'                => $agent_id_args,
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/available',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_available' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_settings_cap' ],
                    'args'                => $agent_id_args,
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/counter',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_counter_appointments' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => $agent_id_args,
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/query',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_query_appointments' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_post_appointment' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/bulk-action',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_bulk_update_appointments' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/(?P<appointment_id>\d+)',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_appointment' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge( $agent_id_args, $appointment_id_args ),
                ],
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_appointment' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge( $agent_id_args, $appointment_id_args ),
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/(?P<appointment_id>\d+)/details',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_appointment_details' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge( $agent_id_args, $appointment_id_args ),
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/(?P<appointment_id>\d+)/bookings',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_appointment_bookings' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge( $agent_id_args, $appointment_id_args ),
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/(?P<appointment_id>\d+)/bookings/book-status',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_appointment_bookings_book_status' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge( $agent_id_args, $appointment_id_args ),
                ],
            ]
        );

        $move_args = [
            'datetime_start' => [
                'type'     => 'string',
                'required' => true,
            ],
        ];
        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/(?P<appointment_id>\d+)/move',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_move_appointment' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge( $agent_id_args, $appointment_id_args, $move_args ),
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/bookings/(?P<booking_id>\d+)/move',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_move_booking' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge(
                        $agent_id_args,
                        [
                            'booking_id' => [
                                'type'              => 'number',
                                'required'          => true,
                                'sanitize_callback' => 'absint',
                            ],
                        ],
                        $move_args
                    ),
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/orders/(?P<order_id>\d+)/movable',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_movable' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge(
                        $agent_id_args,
                        [
                            'order_id' => [
                                'type'              => 'number',
                                'required'          => true,
                                'sanitize_callback' => 'absint',
                            ],
                        ]
                    ),
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/orders/(?P<order_id>\d+)/move',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_move_order' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge(
                        $agent_id_args,
                        [
                            'order_id' => [
                                'type'              => 'number',
                                'required'          => true,
                                'sanitize_callback' => 'absint',
                            ],
                        ]
                    ),
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/(?P<appointment_id>\d+)/customer-busy',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_customer_busy' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge(
                        $agent_id_args,
                        $appointment_id_args,
                        [
                            'datetime_min' => [
                                'type'     => 'string',
                                'required' => true,
                            ],
                            'datetime_max' => [
                                'type'     => 'string',
                                'required' => true,
                            ],
                        ]
                    ),
                ],
            ]
        );
    }

    public function get_agent( \WP_REST_Request $request ) {
        $agent_id = $request->get_param( 'agent_id' );
        $agent    = $this->require_agent_is_current_user( $agent_id );

        return $agent->to_array();
    }

    public function patch_profile( \WP_REST_Request $request ) {
        $agent_id = $request->get_param( 'agent_id' );
        $this->require_agent_is_current_user( $agent_id );

        $args = $request->get_json_params();
        $this->validate_arguments(
            array_keys( $args ),
            [ 'first_name', 'last_name', 'avatar_id', 'phone', 'bio' ]
        );

        $agent = $this->agents_service->update( $request->get_param( 'agent_id' ), $args );
        return $agent->to_array();
    }

    public function patch_schedule( \WP_REST_Request $request ) {
        $agent_id = $request->get_param( 'agent_id' );
        $this->require_agent_is_current_user( $agent_id );

        $args = $request->get_json_params();
        $this->validate_arguments(
            array_keys( $args ),
            [ 'weekly_schedule_enabled', 'weekly_schedule', 'dayoff_schedule_enabled', 'dayoff_schedule' ]
        );

        $agent = $this->agents_service->update( $request->get_param( 'agent_id' ), $args );
        return $agent->to_array();
    }

    public function patch_available( \WP_REST_Request $request ) {
        $agent_id = $request->get_param( 'agent_id' );
        $this->require_agent_is_current_user( $agent_id );

        $args = $request->get_json_params();
        $this->validate_arguments(
            array_keys( $args ),
            [ 'available_agent_services' ]
        );

        $agent = $this->agents_service->update( $request->get_param( 'agent_id' ), $args );
        return $agent->to_array();
    }

    public function counter_appointments( \WP_REST_Request $request ) {
        $agent_id = $request->get_param( 'agent_id' );
        $this->require_agent_is_current_user( $agent_id );

        $pending_args = [
            'in_args'             => [
                'book_status' => [
                    'values'      => [
                        BookStatusEnum::PENDING,
                    ],
                    'placeholder' => '%s',
                    'alias'       => 'booking',
                ],
            ],
            'assignment.agent_id' => $agent_id,
        ];

        $incomplete_args  = [
            'in_args'             => [
                'payment_status' => [
                    'values'      => [
                        PaymentStatusEnum::INCOMPLETE,
                    ],
                    'placeholder' => '%s',
                    'alias'       => 'booking',
                ],
            ],
            'assignment.agent_id' => $agent_id,
        ];
        $pending_count    = $this->appointments_service->count_where_with_info( $pending_args );
        $incomplete_count = $this->appointments_service->count_where_with_info( $incomplete_args );

        return [
            'book_status_pending'       => $pending_count,
            'payment_status_incomplete' => $incomplete_count,
        ];
    }

    public function query_appointments( \WP_REST_Request $request ) {
        $agent_id = $request->get_param( 'agent_id' );
        $this->require_agent_is_current_user( $agent_id );

        $params       = (array) $request->get_json_params();
        $group_orders = ! empty( $params['group_orders'] );
        $args         = WhereArgs::from_request( array_diff_key( $params, [ 'group_orders' => 1 ] ) );
        $args         = array_merge( $args, [ 'assignment.agent_id' => $agent_id ] );

        [ $appointments, $total ] = $this->appointments_service->query_list_page( $args, $group_orders );

        $data = array_map(
            function( $appointment ) {
                return $appointment->to_array();
            },
            $appointments
        );
        if ( $group_orders ) {
            $data = OrdersService::get_instance()->with_groups( $data, [ 'agent_id' => (int) $agent_id ] );
        }

        return [
            'data'  => $data,
            'total' => $total,
        ];
    }

    public function get_appointment( \WP_REST_Request $request ) {
        $agent_id = $request->get_param( 'agent_id' );
        $this->require_agent_is_current_user( $agent_id );

        $appointment_id = $request->get_param( 'appointment_id' );
        $appointment    = $this->appointments_service->find_by_id_with_info( $appointment_id );
        $this->require_appointment_assign_to_agent( $appointment, $agent_id );

        return $appointment->to_array();
    }

    public function get_appointment_details( \WP_REST_Request $request ) {
        $agent_id = $request->get_param( 'agent_id' );
        $this->require_agent_is_current_user( $agent_id );

        $appointment_id = $request->get_param( 'appointment_id' );
        $appointment    = $this->appointments_service->find_by_id_with_info( $appointment_id );
        $this->require_appointment_assign_to_agent( $appointment, $agent_id );

        $transactions = $this->transactions_service->get_by_appt_id( $appointment_id );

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
        $agent_id = $request->get_param( 'agent_id' );
        $this->require_agent_is_current_user( $agent_id );
        $this->require_agent_cap( Caps::AGENT_EDIT_APPOINTMENT_CAP );

        $payload                 = $request->get_json_params();
        $appt_input              = (array) $payload['apptInput'];
        $appt_input['agent_ids'] = [ (int) $agent_id ];
        $default_status          = SettingsService::get_instance()->get_default_book_status();
        $bookings_input          = array_map(
            function ( $input ) use ( $default_status ) {
                $input['book_status'] = $input['book_status'] ?? $default_status;
                $this->require_book_status( $input['book_status'] );
                if ( isset( $input['booking_details'] ) && is_array( $input['booking_details'] ) ) {
                    $input['total_amount'] = Details::from_booking_details( $input['booking_details'] )->tax->total->to_string();
                }
                // Payment is recorded by the checkout or a manager, never by the agent who books it.
                $input['paid_amount']    = '0';
                $input['payment_status'] = (float) ( $input['total_amount'] ?? 0 ) > 0 ? PaymentStatusEnum::INCOMPLETE : PaymentStatusEnum::COMPLETE;
                return $input;
            },
            GuestInfo::normalize_bookings_input( $payload['bookingsInput'] ?? [] )
        );

        $service                = ServicesService::get_instance()->find_by_id_with_info( (int) ( $appt_input['service_id'] ?? 0 ) );
        list( $appt_input )     = StaffSlotCheckService::get_instance()->with_time_fields( $appt_input, null, $service );
        $appt_input['capacity'] = StaffSlotCheckService::service_capacity( $service );
        $result                 = StaffWriteCheck::resulting_bookings( [], BookingsInputMatch::plan( [], $bookings_input ), $default_status );
        StaffSlotCheckService::get_instance()->reject_unavailable( $appt_input, $service, $result['bookings'], [], (int) $appt_input['capacity'], false, true, 'agent' );

        $appointment = $this->appointments_service->create_new( $appt_input, $bookings_input );

        do_action( 'bookster_agent_create_appointment', $appointment );
        $this->booking_event_service->fire_appointment_created( $appointment, [ 'trigger_by' => [ 'bookster', 'agent' ] ] );
        return $appointment->to_array();
    }

    // Update Appt and Bookings in a single transaction
    public function patch_appointment_bookings( \WP_REST_Request $request ) {
        $payload               = $request->get_json_params();
        $appt_input            = $payload['apptInput'];
        $bookings_input        = $payload['bookingsInput'];
        $booking_ids_to_delete = $payload['bookingIdsToDelete'] ?? [];
        $agent_id              = $request->get_param( 'agent_id' );
        $appointment_id        = $request->get_param( 'appointment_id' );

        $this->require_agent_is_current_user( $agent_id );
        $this->require_agent_cap( Caps::AGENT_EDIT_APPOINTMENT_CAP );
        $old_appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        $this->require_appointment_assign_to_agent( $old_appointment, $agent_id );

        $appt_input = (array) $appt_input;
        $this->validate_arguments( array_keys( $appt_input ), [ 'staff_note' ] );
        $bookings_input = GuestInfo::normalize_bookings_input( $bookings_input );
        $this->deny_if(
            AgentPermissions::booking_edit_denial(
                $bookings_input,
                array_combine(
                    array_map( static fn( $b ) => (int) $b->booking_id, $old_appointment->bookings ),
                    array_map( static fn( $b ) => $b->customer_id, $old_appointment->bookings )
                ),
                $booking_ids_to_delete,
                SettingsService::get_instance()->get_agent_booking_editable_fields()
            )
        );

        if ( ! empty( $appt_input ) ) {
            $this->appointments_service->update( $appointment_id, $appt_input );
        }
        $this->bookings_service->update_by_bookings_input( $appointment_id, $bookings_input );

        $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        do_action( 'bookster_agent_update_appointment', $appointment, $old_appointment );
        $this->booking_event_service->fire_appointment_updated_and_booking_events( $appointment, $old_appointment, [ 'trigger_by' => [ 'bookster', 'agent' ] ] );

        return $appointment->to_array();
    }

    // Update each Bookings book_status in a single transaction
    public function patch_appointment_bookings_book_status( \WP_REST_Request $request ) {
        $payload        = $request->get_json_params();
        $agent_id       = $request->get_param( 'agent_id' );
        $appointment_id = $request->get_param( 'appointment_id' );
        $book_status    = $payload['book_status'] ?? null;

        $this->require_agent_is_current_user( $agent_id );
        $this->require_agent_cap( Caps::AGENT_EDIT_APPOINTMENT_CAP );
        $this->require_book_status( $book_status );
        $old_appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        $this->require_appointment_assign_to_agent( $old_appointment, $agent_id );

        foreach ( $old_appointment->bookings as $booking ) {
            $this->bookings_service->update( $booking->booking_id, [ 'book_status' => $book_status ] );
        }

        $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        do_action( 'bookster_agent_update_appointment', $appointment, $old_appointment );
        $this->booking_event_service->fire_appointment_updated_and_booking_events( $appointment, $old_appointment, [ 'trigger_by' => [ 'bookster', 'agent' ] ] );

        return $appointment->to_array();
    }

    // Only Update Appt Model
    public function patch_appointment( \WP_REST_Request $request ) {
        $agent_id = $request->get_param( 'agent_id' );
        $this->require_agent_is_current_user( $agent_id );

        $this->require_agent_cap( Caps::AGENT_EDIT_APPOINTMENT_CAP );

        $appointment_id = $request->get_param( 'appointment_id' );
        $appt_input     = $request->get_json_params();

        $old_appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        $this->require_appointment_assign_to_agent( $old_appointment, $agent_id );

        // Times change only through the move route, which checks the slot.
        $this->validate_arguments( array_keys( $appt_input ), [ 'staff_note' ] );

        $this->appointments_service->update(
            $appointment_id,
            $appt_input
        );

        $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        do_action( 'bookster_agent_update_appointment', $appointment, $old_appointment );
        $this->booking_event_service->fire_appointment_updated( $appointment, $old_appointment, [ 'trigger_by' => [ 'bookster', 'agent' ] ] );

        return $appointment->to_array();
    }

    public function bulk_update_appointments( \WP_REST_Request $request ) {
        $agent_id = $request->get_param( 'agent_id' );
        $this->require_agent_is_current_user( $agent_id );

        $payload         = $request->get_json_params();
        $appointment_ids = $payload['ids'];
        $booking_input   = $payload['values']['bookingInput'];

        $this->require_agent_cap( Caps::AGENT_EDIT_APPOINTMENT_CAP );
        $booking_input = (array) $booking_input;
        $this->validate_arguments( array_keys( $booking_input ), [ 'book_status' ] );
        $this->require_book_status( $booking_input['book_status'] ?? null );

        $appointment_ids  = array_values( array_unique( array_map( 'intval', (array) $appointment_ids ) ) );
        $old_appointments = $this->appointments_service->find_by_ids_with_info( $appointment_ids );
        if ( count( $old_appointments ) !== count( $appointment_ids ) ) {
            throw new ForbiddenException( esc_html( AgentPermissions::message( AgentPermissions::NOT_ASSIGNED ) ) );
        }
        foreach ( $old_appointments as $old_appointment ) {
            $this->require_appointment_assign_to_agent( $old_appointment, $agent_id );
        }

        foreach ( $old_appointments as $old_appointment ) {
            foreach ( $old_appointment->bookings as $booking ) {
                $this->bookings_service->update( $booking->booking_id, $booking_input );
            }

            $new_appointment = $this->appointments_service->find_by_id_with_info( $old_appointment->appointment_id );
            do_action( 'bookster_agent_update_appointment', $new_appointment, $old_appointment );
            $this->booking_event_service->fire_appointment_updated_and_booking_events( $new_appointment, $old_appointment, [ 'trigger_by' => [ 'bookster', 'agent' ] ] );
        }

        return count( $old_appointments );
    }

    /**
     * Without `acknowledged`: check only. With it: write the move. Agents never override.
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function move_appointment( \WP_REST_Request $request ) {
        $agent_id       = (int) $request->get_url_params()['agent_id'];
        $appointment_id = (int) $request->get_url_params()['appointment_id'];
        [ $datetime_start, $target_agent_id, $acknowledged ] = $this->move_payload( $request );

        $this->require_agent_is_current_user( $agent_id );
        $old_appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        $this->require_appointment_assign_to_agent( $old_appointment, $agent_id );
        $this->deny_if( AgentPermissions::move_denial( Caps::current_agent_appointment_caps(), $agent_id, $target_agent_id, $acknowledged ) );

        $check = $this->appointment_move_service->check( $appointment_id, $datetime_start, $target_agent_id );
        if ( null === $acknowledged ) {
            return $check;
        }
        $this->reject_enforced( $check, $old_appointment, $agent_id, $datetime_start, $acknowledged );

        $appointment = $this->appointment_move_service->apply_move( $appointment_id, $datetime_start, $target_agent_id, AgentPermissions::move_replaces( $agent_id, $target_agent_id, null ) );
        do_action( 'bookster_agent_update_appointment', $appointment, $old_appointment );
        $this->booking_event_service->fire_appointment_updated( $appointment, $old_appointment, [ 'trigger_by' => [ 'bookster', 'agent' ] ] );
        return $appointment->to_array();
    }

    /**
     * Move one booking: split into a new appointment or join a group. Same check / commit
     * contract as the manager route.
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function move_booking( \WP_REST_Request $request ) {
        $agent_id   = (int) $request->get_url_params()['agent_id'];
        $booking_id = (int) $request->get_url_params()['booking_id'];
        [ $datetime_start, $target_agent_id, $acknowledged ] = $this->move_payload( $request );

        $this->require_agent_is_current_user( $agent_id );
        $booking     = $this->bookings_service->get_booking( $booking_id );
        $appointment = $this->appointments_service->find_by_id_with_info( (int) $booking->appointment_id );
        $this->require_appointment_assign_to_agent( $appointment, $agent_id );
        $this->deny_if( AgentPermissions::move_denial( Caps::current_agent_appointment_caps(), $agent_id, $target_agent_id, $acknowledged ) );

        $check = $this->booking_placement_service->check( $booking_id, $datetime_start, $target_agent_id );
        if ( null === $acknowledged ) {
            unset( $check['new_capacity'] );
            return $check;
        }
        $this->reject_enforced( $check, $appointment, $agent_id, $datetime_start, $acknowledged );

        return $this->booking_placement_service
            ->apply( $booking_id, $datetime_start, $target_agent_id, $check, [ 'bookster', 'agent' ] )
            ->to_array();
    }

    /**
     * Move several appointments of one order, all or none. Every appointment must be the agent's;
     * enforced conflicts reject the whole move, and agents never override.
     *
     * @param \WP_REST_Request $request
     * @param int[]|null       $locked  Agents the write holds; null for a check.
     * @return array
     */
    public function move_order( \WP_REST_Request $request, ?array $locked = null ) {
        $order_id = (int) $request->get_url_params()['order_id'];
        $payload  = (array) $request->get_json_params();
        $items    = $this->authorize_order_move( $request );

        $loaded  = $this->order_move_service->load( $order_id, $items, $locked );
        $checked = $this->order_move_service->check( $loaded );
        if ( null === $locked ) {
            return [ 'items' => $checked ];
        }
        $this->order_move_service->reject_unacknowledged(
            $checked,
            OrderMoveService::acknowledged( $payload['acknowledged'] ),
            false,
            [
                'order_id'   => $order_id,
                'agent_id'   => (int) $request->get_url_params()['agent_id'],
                'trigger_by' => 'agent',
            ]
        );
        return $this->order_move_service->apply( $loaded );
    }

    /**
     * The agent may move every appointment the items name, to the agents they name. Runs before
     * anything else is read about the order, and before any lock is taken.
     *
     * @param \WP_REST_Request $request
     * @return array[] The items, each taking over the agent's own place unless it names another.
     */
    private function authorize_order_move( \WP_REST_Request $request ): array {
        $agent_id = (int) $request->get_url_params()['agent_id'];
        $payload  = (array) $request->get_json_params();
        $ack      = isset( $payload['acknowledged'] ) ? OrderMoveService::acknowledged( $payload['acknowledged'] ) : null;

        $this->require_agent_is_current_user( $agent_id );
        $items = OrderMoveItems::parse( $payload['items'] ?? null );
        foreach ( $items as &$item ) {
            $item['replaces_agent_id'] = AgentPermissions::move_replaces( $agent_id, $item['agent_id'], $item['replaces_agent_id'] );
            $this->require_appointment_assign_to_agent( $this->appointments_service->find_by_id_with_info( $item['appointment_id'] ), $agent_id );
            $this->deny_if( AgentPermissions::move_denial( Caps::current_agent_appointment_caps(), $agent_id, $item['agent_id'], $ack, $item['replaces_agent_id'] ) );
        }
        unset( $item );
        return $items;
    }

    /**
     * Other active appointments of this appointment's customers, for the picker's
     * customer_busy warning. Bookings of other customers carry no customer_id.
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function get_customer_busy( \WP_REST_Request $request ) {
        $agent_id       = (int) $request->get_param( 'agent_id' );
        $appointment_id = (int) $request->get_param( 'appointment_id' );

        $this->require_agent_is_current_user( $agent_id );
        $this->require_agent_cap( Caps::AGENT_MOVE_APPOINTMENT_CAP );
        $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        $this->require_appointment_assign_to_agent( $appointment, $agent_id );

        $customer_ids = array_values(
            array_unique(
                array_filter(
                    array_map( static fn( $b ) => null === $b->customer_id ? null : (int) $b->customer_id, $appointment->bookings )
                )
            )
        );
        if ( empty( $customer_ids ) ) {
            return [];
        }

        [ $datetime_min, $datetime_max ] = BookedRange::require( $request->get_query_params() );
        $appointments                    = $this->appointments_service->query_booked_appts_with_info(
            [
                'datetime_start' => [
                    'operator' => 'BETWEEN',
                    'min'      => $datetime_min,
                    'max'      => $datetime_max,
                ],
                'in_args'        => [
                    'customer_id' => [
                        'values'      => $customer_ids,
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

        return array_map(
            static function ( $appointment ) use ( $customer_ids ) {
                $data             = $appointment->to_array();
                $data['bookings'] = array_map(
                    static function ( $booking ) use ( $customer_ids ) {
                        $booking = (array) $booking;
                        if ( ! in_array( (int) ( $booking['customer_id'] ?? 0 ), $customer_ids, true ) ) {
                            $booking['customer_id'] = null;
                        }
                        return $booking;
                    },
                    $data['bookings'] ?? []
                );
                return $data;
            },
            $appointments
        );
    }

    public function exec_get_agent( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'get_agent' ], $request );
    }

    public function exec_patch_profile( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'patch_profile' ], $request );
    }

    public function exec_patch_schedule( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'patch_schedule' ], $request );
    }

    public function exec_patch_available( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'patch_available' ], $request );
    }

    public function exec_counter_appointments( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'counter_appointments' ], $request );
    }

    public function exec_query_appointments( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'query_appointments' ], $request );
    }

    public function exec_get_appointment( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'get_appointment' ], $request );
    }

    public function exec_get_appointment_details( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'get_appointment_details' ], $request );
    }

    public function exec_post_appointment( \WP_REST_Request $request ) {
        return rest_ensure_response(
            AgentLock::run( [ (int) $request->get_param( 'agent_id' ) ], fn() => $this->exec_write( [ $this, 'post_appointment' ], $request ) )
        );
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

    public function exec_bulk_update_appointments( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'bulk_update_appointments' ], $request );
    }

    public function exec_move_appointment( \WP_REST_Request $request ) {
        $payload = $request->get_json_params();
        return isset( $payload['acknowledged'] )
            ? $this->exec_write( [ $this, 'move_appointment' ], $request )
            : $this->exec_read( [ $this, 'move_appointment' ], $request );
    }

    public function exec_move_booking( \WP_REST_Request $request ) {
        $payload = $request->get_json_params();
        return isset( $payload['acknowledged'] )
            ? $this->exec_write( [ $this, 'move_booking' ], $request )
            : $this->exec_read( [ $this, 'move_booking' ], $request );
    }

    /**
     * The agent's own appointments of the order that may still move.
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function get_movable( \WP_REST_Request $request ) {
        $agent_id = (int) $request->get_url_params()['agent_id'];
        $this->require_agent_is_current_user( $agent_id );
        $this->require_agent_cap( Caps::AGENT_MOVE_APPOINTMENT_CAP );
        $movable = $this->order_move_service->movable( (int) $request->get_url_params()['order_id'], $agent_id );
        return [ 'appointments' => array_map( static fn( $appointment ) => $appointment->to_array(), $movable ) ];
    }

    public function exec_get_movable( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'get_movable' ], $request );
    }

    public function exec_move_order( \WP_REST_Request $request ) {
        $payload = (array) $request->get_json_params();
        if ( ! isset( $payload['acknowledged'] ) ) {
            return $this->exec_read( [ $this, 'move_order' ], $request );
        }

        // Authorize before locking: an agent must not hold other agents' locks.
        $denied = $this->exec_read(
            function ( $request ) {
                $this->authorize_order_move( $request );
                return [];
            },
            $request
        );
        if ( is_wp_error( $denied ) ) {
            return $denied;
        }

        $response = $this->exec_locked_write(
            $this->order_move_service->agents_to_lock( $payload['items'] ?? null ),
            [ $this, 'move_order' ],
            [ OrderMoveService::class, 'to_response' ],
            $request,
            $moved
        );
        // After COMMIT, so a listener never sees rows a rollback removes.
        foreach ( $moved ?? [] as $pair ) {
            do_action( 'bookster_agent_update_appointment', $pair['new'], $pair['old'] );
            $this->booking_event_service->fire_appointment_updated( $pair['new'], $pair['old'], [ 'trigger_by' => [ 'bookster', 'agent' ] ] );
        }
        return rest_ensure_response( $response );
    }

    public function exec_get_customer_busy( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'get_customer_busy' ], $request );
    }

    private function require_agent_is_current_user( $agent_id ): AgentModel {
        $agent = $this->agents_service->find_by_id_with_info( $agent_id );
        if ( ! $this->agents_service->user_may_act_as( $agent, wp_get_current_user() ) ) {
            throw new ForbiddenException( "You don't have Permisson to do this !!" );
        }
        return $agent;
    }

    private function require_appointment_assign_to_agent( AppointmentModel $appointment, int $agent_id ) {
        $this->deny_if( AgentPermissions::access_denial( $agent_id, (array) $appointment->agent_ids ) );
        return true;
    }

    private function require_agent_cap( string $cap ): void {
        if ( ! in_array( $cap, Caps::current_agent_appointment_caps(), true ) ) {
            $this->deny_if( AgentPermissions::MISSING_CAP );
        }
    }

    /**
     * Staff may acknowledge enforced conflicts; agents may not. Every other conflict must be acknowledged.
     *
     * @param array            $check          check() result with conflicts and policy.
     * @param AppointmentModel $appointment    Source appointment.
     * @param int              $agent_id       Requesting agent.
     * @param string           $datetime_start Requested start.
     * @param string[]         $acknowledged   Acknowledged conflict codes.
     * @throws SlotUnavailableException When the policy enforces a conflict.
     * @throws InvalidArgumentException When a conflict is not acknowledged.
     */
    private function reject_enforced( array $check, AppointmentModel $appointment, int $agent_id, string $datetime_start, array $acknowledged ): void {
        $placement = [
            'result' => [ 'conflicts' => $check['conflicts'] ],
            'policy' => $check['policy'],
        ];
        if ( ! SlotEnforcementService::must_reject( $placement ) ) {
            $missing = PlacementCore::acknowledgement_missing( $check['conflicts'], $acknowledged, false );
            if ( ! empty( $missing ) ) {
                throw new InvalidArgumentException( 'Conflicts must be acknowledged before moving: ' . implode( ', ', $missing ) );
            }
            return;
        }
        throw new SlotUnavailableException(
            __( 'This time is not available. Please pick another slot.', 'bookster' ),
            $check['conflicts'][0]['code'] ?? 'busy',
            [
                'service_id'     => $appointment->service_id,
                'agent_id'       => $agent_id,
                'appointment_id' => $appointment->appointment_id,
                'datetime_start' => $datetime_start,
                'conflicts'      => array_column( $check['conflicts'], 'code' ),
            ]
        );
    }

    /**
     * @param string|null $denial Code from AgentPermissions.
     * @throws ForbiddenException When there is a denial.
     */
    private function deny_if( ?string $denial ): void {
        if ( null !== $denial ) {
            throw new ForbiddenException( esc_html( AgentPermissions::message( $denial ) ) );
        }
    }

    /**
     * @param mixed $book_status
     * @throws InvalidArgumentException On an unknown status.
     */
    private function require_book_status( $book_status ): void {
        if ( ! in_array( $book_status, [ BookStatusEnum::PENDING, BookStatusEnum::APPROVED, BookStatusEnum::CANCELED ], true ) ) {
            throw new InvalidArgumentException( 'Invalid book status' );
        }
    }

    /**
     * @param \WP_REST_Request $request
     * @return array{0: string, 1: int|null, 2: string[]|null} Start, target agent, acknowledged codes (null = check only).
     */
    private function move_payload( \WP_REST_Request $request ): array {
        $payload = (array) $request->get_json_params();
        return [
            sanitize_text_field( (string) ( $payload['datetime_start'] ?? '' ) ),
            isset( $payload['agent_id'] ) ? (int) $payload['agent_id'] : null,
            isset( $payload['acknowledged'] )
                ? ( is_array( $payload['acknowledged'] ) ? array_map( 'sanitize_text_field', $payload['acknowledged'] ) : [] )
                : null,
        ];
    }
}
