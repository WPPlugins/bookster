<?php
namespace Bookster\Features\Payment;

use Bookster\Features\Utils\Decimal;
use Bookster\Models\BookingModel;
use Bookster\Models\OrderModel;

/**
 * An order as the thing being paid; a payment is allocated across its bookings.
 */
class OrderPayable implements Payable {

    /** @var OrderModel */
    private $order;
    /** @var BookingModel[] */
    private $bookings;

    /**
     * @param OrderModel     $order
     * @param BookingModel[] $bookings The order's bookings, in booking order.
     */
    public function __construct( OrderModel $order, array $bookings ) {
        $this->order    = $order;
        $this->bookings = array_values( $bookings );
    }

    public function get_payable_type(): string {
        return self::ORDER;
    }

    public function get_payable_id(): int {
        return (int) $this->order->order_id;
    }

    public function get_customer_id(): ?int {
        return null === $this->order->customer_id ? null : (int) $this->order->customer_id;
    }

    public function get_bookings(): array {
        return $this->bookings;
    }

    public function get_total_amount(): string {
        return $this->sum( 'total_amount' );
    }

    public function get_paid_amount(): string {
        return $this->sum( 'paid_amount' );
    }

    private function sum( string $field ): string {
        $minor = 0;
        foreach ( $this->bookings as $booking ) {
            $minor += Decimal::from_string( (string) $booking->$field )->to_minor_units();
        }
        return Decimal::from_minor_units( $minor )->to_string();
    }
}
