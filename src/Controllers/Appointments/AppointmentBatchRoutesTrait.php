<?php
namespace Bookster\Controllers\Appointments;

use Bookster\Features\Notice\NoticeRuns;
use Bookster\Features\Notice\SystemNotices;
use Bookster\Services\NoticeService;

/**
 * Bulk edits and sending appointment details by email.
 */
trait AppointmentBatchRoutesTrait {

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

        $appt    = $this->appointments_service->find_by_id_with_info( $appointment_id );
        $sent    = 0;
        $results = [];
        foreach ( $appt->bookings as $booking ) {
            $email = $booking->contact_or_customer()['email'] ?? null;
            if ( empty( $email ) ) {
                continue;
            }
            if ( null !== $customer_emails && ! in_array( $email, $customer_emails, true ) ) {
                continue;
            }
            $results[] = NoticeService::get_instance()->resend(
                'email',
                [
                    'notice'         => 'manual_resend_appt_customer',
                    'recipient'      => SystemNotices::RECIPIENT_CUSTOMER,
                    'recipient_ids'  => null === $booking->customer_id ? [] : [ (int) $booking->customer_id ],
                    'booking_ids'    => [ (int) $booking->booking_id ],
                    'appointment_id' => (int) $appt->appointment_id,
                    'order_id'       => null,
                    'customer_id'    => null === $booking->customer_id ? null : (int) $booking->customer_id,
                ]
            );
            ++$sent;
        }//end foreach

        if ( 0 === $sent ) {
            return new \WP_Error( 'bookster_no_customer_email', __( 'This appointment has no customer email.', 'bookster' ), [ 'status' => 400 ] );
        }
        if ( ! array_diff( $results, [ NoticeRuns::SKIPPED ] ) ) {
            return new \WP_Error( 'bookster_resend_skipped', __( 'There is no email address to send it to.', 'bookster' ), [ 'status' => 400 ] );
        }
        if ( in_array( NoticeRuns::PENDING, $results, true ) ) {
            return new \WP_Error( 'bookster_resend_retrying', __( 'It was refused for now and will be tried again automatically.', 'bookster' ), [ 'status' => 502 ] );
        }
        if ( in_array( NoticeRuns::FAILED, $results, true ) ) {
            return new \WP_Error( 'bookster_resend_failed', __( 'The email could not be sent.', 'bookster' ), [ 'status' => 500 ] );
        }
        return true;
    }

    public function send_appointment_details_to_agent( \WP_REST_Request $request ) {
        $appointment_id = $request->get_param( 'appointment_id' );
        $appt           = $this->appointments_service->find_by_id_with_info( $appointment_id );
        $result         = NoticeService::get_instance()->resend(
            'email',
            [
                'notice'         => 'manual_resend_appt_agent',
                'recipient'      => SystemNotices::RECIPIENT_AGENT,
                'recipient_ids'  => array_map( fn( $agent ) => (int) $agent->agent_id, $appt->agents ),
                'booking_ids'    => [ (int) $appt->bookings[0]->booking_id ],
                'appointment_id' => (int) $appt->appointment_id,
                'order_id'       => null,
            ]
        );
        return in_array( $result, [ NoticeRuns::SENT, NoticeRuns::QUEUED ], true );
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
