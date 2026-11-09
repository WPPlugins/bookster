<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AppointmentModel;

/**
 * Format Service
 *
 * @method static FormatService get_instance()
 */
class FormatService extends BaseService {
    use SingletonTrait;

    protected function __construct() {
    }

    public function get_date_format() {
        return get_option( 'date_format', 'F j, Y' );
    }

    public function get_time_format() {
        return get_option( 'time_format', 'g:i a' );
    }

    /**
     * Site-time label for {appt_datetime}: "date time - time", or "date - Full day" for an all-day appointment.
     *
     * @param AppointmentModel $appointment
     */
    public function format_appt_datetime( $appointment ): string {
        $date_format = $this->get_date_format();
        $time_format = $this->get_time_format();
        $start       = strtotime( $appointment->datetime_start );
        if ( $appointment->is_all_day() ) {
            return gmdate( $date_format, $start ) . ' - ' . __( 'Full day', 'bookster' );
        }

        return gmdate( $date_format . ' ' . $time_format, $start ) . ' - ' . gmdate( $time_format, strtotime( $appointment->datetime_end ) );
    }
}
