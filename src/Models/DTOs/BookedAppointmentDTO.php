<?php
namespace Bookster\Models\DTOs;

use Bookster\Models\AppointmentModel;

/**
 * Booked Appointment DTO.
 * Hide several columns.
 */
class BookedAppointmentDTO extends AppointmentModel {

    const TABLE = 'bookster_appointments';

    protected $properties = [
        'appointment_id',
        'service_id',
        'location_id',
        'capacity',

        'datetime_start',
        'datetime_end',

        'utc_datetime_start',
        'abs_min_start',
        'abs_min_end',
        'buffer_before',
        'buffer_after',
        'busy_abs_min_start',
        'busy_abs_min_end',
        'busy_datetime_start',
        'busy_datetime_end',

        'agent_ids',
        'bookings',
    ];

    protected function getBookingsAlias() {
        if ( isset( $this->attributes['bookings'] ) ) {
            return $this->attributes['bookings'];
        }
        if ( ! $this->_bookings ) {
            return [];
        }

        $booking_infos = $this->_bookings;

        $this->attributes['bookings'] = $booking_infos;
        return $this->attributes['bookings'];
    }

    /**
     * Booking IDs extracted from the _bookings JSON.
     * Not in $properties — for internal slot-check use only, not serialized to REST.
     *
     * @return int[]
     */
    protected function getBooking_idsAlias(): array {
        if ( ! $this->_bookings ) {
            return [];
        }
        return array_map(
            static fn( $b ) => (int) ( is_array( $b ) ? ( $b['booking_id'] ?? 0 ) : ( $b->booking_id ?? 0 ) ),
            $this->_bookings
        );
    }
}
