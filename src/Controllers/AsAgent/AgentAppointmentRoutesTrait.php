<?php
namespace Bookster\Controllers\AsAgent;

use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Record\RecordTypes;
use Bookster\Services\RecordRefsService;
use Bookster\Features\Auth\AgentPermissions;
use Bookster\Features\Auth\Caps;
use Bookster\Features\Booking\BookedRange;
use Bookster\Features\Booking\BookingsInputMatch;
use Bookster\Features\Booking\Details;
use Bookster\Features\Booking\BookingContact;
use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Enums\PaymentStatusEnum;
use Bookster\Features\Errors\ForbiddenException;
use Bookster\Features\Slot\StaffWriteCheck;
use Bookster\Features\Utils\AgentLock;
use Bookster\Models\Database\WhereArgs;
use Bookster\Services\OrdersService;
use Bookster\Services\ServicesService;
use Bookster\Services\SettingsService;
use Bookster\Services\StaffSlotCheckService;

/**
 * The agent lists, creates and edits the appointments assigned to them.
 */
trait AgentAppointmentRoutesTrait {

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
            AgentPermissions::walk_in_contact_only( BookingContact::normalize_bookings_input( $payload['bookingsInput'] ?? [] ), [] )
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
        $bookings_input = BookingContact::normalize_bookings_input( $bookings_input );
        $existing       = array_combine(
            array_map( static fn( $b ) => (int) $b->booking_id, $old_appointment->bookings ),
            array_map( static fn( $b ) => $b->customer_id, $old_appointment->bookings )
        );
        $this->deny_if(
            AgentPermissions::booking_edit_denial(
                $bookings_input,
                $existing,
                $booking_ids_to_delete,
                SettingsService::get_instance()->get_agent_booking_editable_fields()
            )
        );
        $bookings_input = AgentPermissions::walk_in_contact_only( $bookings_input, $existing );

        if ( ! empty( $appt_input ) ) {
            $this->appointments_service->update( $appointment_id, $appt_input );
        }
        $this->bookings_service->update_by_bookings_input( $appointment_id, $bookings_input );

        $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        do_action( 'bookster_agent_update_appointment', $appointment, $old_appointment );
        $this->booking_event_service->fire_appointment_updated_and_booking_events( $appointment, $old_appointment, [ 'trigger_by' => [ 'bookster', 'agent' ] ] );

        return $appointment->to_array();
    }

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
            BookedRange::where( $datetime_min, $datetime_max ) + [
                'in_args' => [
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

    public function exec_counter_appointments( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'counter_appointments' ], $request );
    }

    public function exec_query_appointments( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'query_appointments' ], $request );
    }

    public function exec_get_ref( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'get_ref' ], $request );
    }

    /**
     * A booking by its ref, when its appointment is the agent's. Orders aren't an agent's to open.
     *
     * @param \WP_REST_Request $request
     */
    public function get_ref( \WP_REST_Request $request ) {
        $agent_id = (int) $request->get_param( 'agent_id' );
        $this->require_agent_is_current_user( $agent_id );

        return RecordRefsService::get_instance()->search(
            (string) $request->get_param( 'code' ),
            function ( string $type, int $id, ?int $appointment_id ) use ( $agent_id ) {
                if ( RecordTypes::BOOKING !== $type || ! $appointment_id ) {
                    return false;
                }
                try {
                    $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
                } catch ( NotFoundException $ex ) {
                    return false;
                }
                return null === AgentPermissions::access_denial( $agent_id, (array) $appointment->agent_ids );
            }
        );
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

    public function exec_get_customer_busy( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'get_customer_busy' ], $request );
    }
}
