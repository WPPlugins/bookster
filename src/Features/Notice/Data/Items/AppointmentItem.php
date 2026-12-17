<?php
namespace Bookster\Features\Notice\Data\Items;

use Bookster\Features\Notice\Data\DataItem;
use Bookster\Features\Notice\Data\Field;

/**
 * An agent's view of one time slot and the bookings in it. No trigger fires on it: staff notices read it.
 *
 * @parity none
 */
class AppointmentItem extends DataItem {

    public function id(): string {
        return 'appointment';
    }

    public function label(): string {
        return __( 'Appointment', 'bookster' );
    }

    public function fields(): array {
        return [
            new Field( 'datetime', Field::DATETIME, __( 'Appointment Date & Time', 'bookster' ) ),
            new Field( 'count', Field::NUMBER, __( 'Number of bookings', 'bookster' ) ),
        ];
    }

    public function relations(): array {
        return [
            'bookings' => [
                'item' => 'booking',
                'many' => true,
            ],
            'agent'    => [
                'item' => 'agent',
                'many' => false,
            ],
            'service'  => [
                'item' => 'service',
                'many' => false,
            ],
        ];
    }

    public function sample(): array {
        $booking = ( new BookingItem() )->sample();
        return [
            'datetime' => $booking['datetime'],
            'count'    => 1,
            'bookings' => [ $booking ],
            'agent'    => $booking['agent'],
            'service'  => $booking['service'],
        ];
    }
}
