<?php
namespace Bookster\Features\Notice;

use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;

/**
 * The bookings one notice is about, earliest first. A single-booking notice has no scope.
 *
 * @parity none — WP-dependent glue.
 */
class NoticeScope {

    /** @var BookingModel[] */
    public $bookings;

    /** @var AppointmentModel[] Keyed by appointment_id. */
    public $appointments;

    /** @var array BookingDates::dates_of(). */
    public $dates;

    /** @var array|null OrdersService::get_details(), or null when the order total is not shown. */
    public $order;

    /** @var int|null */
    public $order_id;

    /** @var string What the customer bought, e.g. "Your stay". */
    public $label;

    /** @var AppointmentModel|null A timed order the customer attends as one visit (e.g. a bundle): its first appointment, ending when the last ends. */
    public $visit;

    /**
     * @param BookingModel[]        $bookings
     * @param AppointmentModel[]    $appointments
     * @param array                 $dates
     * @param array|null            $order
     * @param int|null              $order_id
     * @param string                $label
     * @param AppointmentModel|null $visit
     */
    public function __construct( array $bookings, array $appointments, array $dates, ?array $order, ?int $order_id, string $label, $visit = null ) {
        $this->bookings     = $bookings;
        $this->appointments = $appointments;
        $this->dates        = $dates;
        $this->order        = $order;
        $this->order_id     = $order_id;
        $this->label        = $label;
        $this->visit        = $visit;
    }

    public function count(): int {
        return count( $this->bookings );
    }

    public function appointment_of( BookingModel $booking ): AppointmentModel {
        return $this->appointments[ (int) $booking->appointment_id ];
    }
}
