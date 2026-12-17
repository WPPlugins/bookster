<?php
namespace Bookster\Features\Payment;

/**
 * What a provider's webhook says about refunds of one payment: refunds made in Bookster or in the provider's
 * dashboard, and lost disputes. Core finds the payment by its secret id and records each result once.
 */
class RefundEvent {

    /** @var string The payment's transaction secret id, as `parse_event()` returns it. */
    public $payment_secret_id;
    /**
     * @var PaymentResult[] One per refund or dispute: `reference` is the provider's id, `amount` positive,
     *                      `secret_id` the refund key the provider kept, for a refund Bookster started.
     */
    public $results;
    /** @var string Recorded as the reason of a refund Bookster didn't start, e.g. "Refunded in Stripe", "Chargeback". */
    public $reason;

    /**
     * @param string          $payment_secret_id
     * @param PaymentResult[] $results
     * @param string          $reason
     */
    public function __construct( string $payment_secret_id, array $results, string $reason ) {
        $this->payment_secret_id = $payment_secret_id;
        $this->results           = $results;
        $this->reason            = $reason;
    }
}
