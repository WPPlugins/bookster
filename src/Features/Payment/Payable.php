<?php
namespace Bookster\Features\Payment;

use Bookster\Models\BookingModel;

/**
 * What a gateway charges: one booking, or an order whose payment is allocated across its bookings.
 * Amounts stay on each booking, so reports read true per-booking values either way.
 */
interface Payable {

    const BOOKING = 'booking';
    const ORDER   = 'order';

    /** @return string self::BOOKING or self::ORDER */
    public function get_payable_type(): string;

    public function get_payable_id(): int;

    public function get_customer_id(): ?int;

    /**
     * Bookings a payment is allocated to, in booking order. A booking payable returns itself.
     *
     * @return BookingModel[]
     */
    public function get_bookings(): array;

    /** @return string Decimal string: sum of the bookings' total amounts. */
    public function get_total_amount(): string;

    /** @return string Decimal string: sum of the bookings' paid amounts. */
    public function get_paid_amount(): string;
}
