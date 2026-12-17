<?php
namespace Bookster\Features\Checkout;

use Bookster\Models\BookingModel;
use Bookster\Models\TransactionModel;

/**
 * Something the customer already holds that pays for bookings before the gateway charges the rest, e.g. a
 * package of appointments. Registered on `bookster_payment_sources`. Its use is a payment row under its own gateway
 * id, not a discount, so refunds, the Payments block and cancel treat it like money.
 */
interface PaymentSource {

    /** What the client opts into, e.g. `package`. */
    public function id(): string;

    /** The gateway id of its payment and refund rows, e.g. `payment-package`. Never a checkout choice. */
    public function gateway_id(): string;

    /**
     * What it would pay for these dates, read-only.
     *
     * @param array[] $inputs      Prepared booking requests, one per date. Reads `apptInput.service_id`,
     *                             `bookingInput.booking_details` and `total_amount`, `orderItem.count` and `visits`.
     * @param int     $customer_id
     * @return SourceCover|null Null when nothing fits.
     */
    public function quote( array $inputs, int $customer_id ): ?SourceCover;

    /**
     * Spends what the cover promised, in the caller's DB transaction: locks it, checks it again, writes its
     * own records. Throws a refusal when it no longer fits; the caller rolls back.
     *
     * @param SourceCover $cover
     * @param int[]       $booking_ids By date index.
     * @param array       $actor       trigger_by.
     */
    public function redeem( SourceCover $cover, array $booking_ids, array $actor ): void;

    /**
     * The booking is being canceled or removed, in the caller's DB transaction.
     *
     * @param BookingModel          $booking
     * @param TransactionModel|null $payment This source's payment on the booking; null when it paid nothing
     *                                       on it (e.g. a free package's appointment), and the source may still have used something.
     * @param array                 $actor
     * @return bool True when the source takes the use back (its own records written); the caller then
     *              refunds the payment's line.
     */
    public function give_back( BookingModel $booking, ?TransactionModel $payment, array $actor ): bool;
}
