<?php
namespace Bookster\Features\Payment;

use Bookster\Models\TransactionModel;

/**
 * A gateway that refunds from the admin. Optional, checked with `instanceof`: `PaymentGateway` doesn't
 * grow, so a gateway add-on built for 3.4 still loads, and its payments are refunded in its own dashboard.
 *
 * Like `charge()`, these run outside any DB lock and never write rows; core records the result.
 */
interface RefundableGateway {

    /**
     * Gives back part or all of a payment.
     *
     * @param TransactionModel $payment The succeeded payment row; its meta holds what `charge()` returned.
     * @param string           $amount  Decimal string, more than 0, at most what is left on the payment.
     * @param string           $key     Idempotency key, sent as the provider's own and kept on the provider's refund
     *                                  (metadata) for `find_refund()`: providers forget idempotency keys (Stripe after 24 hours).
     * @return PaymentResult `succeeded`, `pending` (the provider confirms later) or `failed`; `reference` is the provider's refund id.
     */
    public function refund( TransactionModel $payment, string $amount, string $key ): PaymentResult;

    /**
     * The refund made with this key, if the provider has one. Retry asks first, so a refund whose answer
     * was lost is never sent twice.
     *
     * @param TransactionModel $payment
     * @param string           $key
     */
    public function find_refund( TransactionModel $payment, string $key ): ?PaymentResult;

    /**
     * The provider's current status of a refund, for a pending one whose event never came.
     *
     * @param string $reference The refund id `refund()` returned.
     */
    public function refund_status( string $reference ): PaymentResult;

    /**
     * A webhook event about refunds or a lost dispute, verified as `parse_event()` verifies. Core asks this
     * first, outside any DB transaction, and passes any other event to `parse_event()`.
     *
     * @param \WP_REST_Request $request
     * @return RefundEvent|null Null for an event about anything else, or about another site's payment.
     */
    public function parse_refund_event( \WP_REST_Request $request ): ?RefundEvent;
}
