<?php
namespace Bookster\Controllers\Appointments;

use Bookster\Features\Booking\BookedRange;
use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Errors\InvalidArgumentException;

/**
 * Busy times of an agent or a customer, for the booking form and the calendar.
 */
trait BookedAppointmentRoutesTrait {

    public function query_booked_appointments_by_agent( \WP_REST_Request $request ) {
        $payload                         = $request->get_json_params();
        [ $datetime_min, $datetime_max ] = BookedRange::require( $payload );
        $agent_ids                       = array_values( array_filter( array_map( 'absint', (array) ( $payload['agent_ids'] ?? [] ) ) ) );
        if ( ! $agent_ids || count( $agent_ids ) > 100 ) {
            throw new InvalidArgumentException( 'agent_ids must list 1 to 100 agents.' );
        }

        $appts_by_agent = $this->appointments_service->query_booked_appts_with_info(
            BookedRange::where( $datetime_min, $datetime_max ) + [
                'in_args' => [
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
            BookedRange::where( $datetime_min, $datetime_max ) + [
                'in_args' => [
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

    public function exec_query_booked_appointments_by_agent( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'query_booked_appointments_by_agent' ], $request );
    }

    public function exec_query_booked_appointments_by_user( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'query_booked_appointments_by_user' ], $request );
    }
}
