<?php
namespace Bookster\Features\Notice\Data\Items;

use Bookster\Features\Notice\Data\DataItem;
use Bookster\Features\Notice\Data\Field;

/**
 * The bookings one notice is about. A booking without an order row reads as a virtual order of one.
 *
 * @parity none
 */
class OrderItem extends DataItem {

    public function id(): string {
        return 'order';
    }

    public function label(): string {
        return __( 'Order', 'bookster' );
    }

    public function fields(): array {
        return [
            new Field( 'ref', Field::REF, __( 'Order reference', 'bookster' ) ),
            new Field( 'virtual', Field::BOOL, __( 'A booking without an order', 'bookster' ) ),
            new Field( 'label', Field::TEXT, __( 'What was booked, e.g. "Your stay"', 'bookster' ) ),
            new Field( 'url', Field::URL, __( 'Order URL', 'bookster' ) ),
            new Field( 'when', Field::DATETIME, __( 'Appointment Date & Time', 'bookster' ) ),
            new Field( 'count', Field::NUMBER, __( 'Number of bookings', 'bookster' ) ),
            new Field( 'booking_list', Field::HTML, __( 'Booking list', 'bookster' ) ),
            new Field( 'total', Field::MONEY, __( 'Order total', 'bookster' ) ),
            new Field( 'agent_names', Field::USER_TEXT, __( '%(agent)s Names', 'bookster' ) ),
        ];
    }

    public function relations(): array {
        return [
            'bookings' => [
                'item' => 'booking',
                'many' => true,
            ],
            'customer' => [
                'item' => 'customer',
                'many' => false,
            ],
        ];
    }

    public function sample(): array {
        $first       = ( new BookingItem() )->sample();
        $second      = array_merge(
            $first,
            [
                'ref'      => 'BK-M4XR2T',
                'datetime' => 'November 27, 2026 10:00 am - 11:00 am',
            ]
        );
        $first_line  = $first['datetime'] . ' · ' . $first['service']['name'] . ' · ' . $first['agent']['name'];
        $second_line = $second['datetime'] . ' · ' . $second['service']['name'] . ' · ' . $second['agent']['name'];
        return [
            'ref'          => 'OR-HJK2MN',
            'virtual'      => false,
            'label'        => __( 'Your bookings', 'bookster' ),
            'url'          => $first['url'],
            /* translators: 1: first appointment date and time, 2: number of other appointments */
            'when'         => sprintf( __( '%1$s (+%2$d more)', 'bookster' ), $first['datetime'], 1 ),
            'count'        => 2,
            'booking_list' => [
                /* translators: 1: number of bookings, 2: first booking date and time */
                'text' => sprintf( _n( '%1$d booking, first %2$s', '%1$d bookings, first %2$s', 2, 'bookster' ), 2, $first['datetime'] ),
                'html' => '<ul><li>' . esc_html( $first_line ) . '</li><li>' . esc_html( $second_line ) . '</li></ul>',
            ],
            'total'        => '$160.00',
            'agent_names'  => $first['agent']['name'],
            'bookings'     => [ $first, $second ],
            'customer'     => $first['customer'],
        ];
    }
}
