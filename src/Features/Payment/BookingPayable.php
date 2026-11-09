<?php
namespace Bookster\Features\Payment;

use Bookster\Models\BookingModel;

/**
 * One booking as the thing being paid.
 */
class BookingPayable implements Payable {

    /** @var BookingModel */
    private $booking;

    public function __construct( BookingModel $booking ) {
        $this->booking = $booking;
    }

    public function get_payable_type(): string {
        return self::BOOKING;
    }

    public function get_payable_id(): int {
        return (int) $this->booking->booking_id;
    }

    public function get_customer_id(): ?int {
        return null === $this->booking->customer_id ? null : (int) $this->booking->customer_id;
    }

    public function get_bookings(): array {
        return [ $this->booking ];
    }

    public function get_total_amount(): string {
        return (string) $this->booking->total_amount;
    }

    public function get_paid_amount(): string {
        return (string) $this->booking->paid_amount;
    }
}
