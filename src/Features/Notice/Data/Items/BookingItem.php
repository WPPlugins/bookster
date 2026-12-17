<?php
namespace Bookster\Features\Notice\Data\Items;

use Bookster\Features\Notice\Data\DataItem;
use Bookster\Features\Notice\Data\Field;

/** @parity none */
class BookingItem extends DataItem {

    public function id(): string {
        return 'booking';
    }

    public function label(): string {
        return __( 'Booking', 'bookster' );
    }

    public function fields(): array {
        return [
            new Field( 'ref', Field::REF, __( 'Booking reference', 'bookster' ) ),
            new Field( 'datetime', Field::DATETIME, __( 'Booking Date & Time', 'bookster' ) ),
            new Field( 'status', Field::STATUS, __( 'Appointment Book Status', 'bookster' ) ),
            new Field( 'payment_status', Field::STATUS, __( 'Appointment Payment Status', 'bookster' ) ),
            new Field( 'note', Field::USER_TEXT, __( 'Customer Note', 'bookster' ) ),
            new Field( 'url', Field::URL, __( 'Appointment URL', 'bookster' ) ),
            new Field( 'seats', Field::NUMBER, __( 'Seats', 'bookster' ) ),
        ];
    }

    public function relations(): array {
        return [
            'customer' => [
                'item' => 'customer',
                'many' => false,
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
        return [
            'ref'            => 'BK-7F3K9Q',
            'datetime'       => 'November 20, 2026 10:00 am - 11:00 am',
            'status'         => 'approved',
            'payment_status' => 'complete',
            'note'           => 'Please use the side entrance.',
            'url'            => home_url( '/' ),
            'seats'          => 1,
            'customer'       => ( new CustomerItem() )->sample(),
            'agent'          => ( new AgentItem() )->sample(),
            'service'        => ( new ServiceItem() )->sample(),
        ];
    }
}
