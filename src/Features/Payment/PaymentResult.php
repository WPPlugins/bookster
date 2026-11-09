<?php
namespace Bookster\Features\Payment;

/**
 * What a gateway reports back: a session it opened, a charge, or a webhook event. Core turns it
 * into the transaction row; the gateway never writes rows itself.
 */
class PaymentResult {

    /** A session is open; nothing is charged yet. */
    const CREATED = 'created';
    /** The money moved. */
    const SUCCEEDED = 'succeeded';
    /** The gateway accepted the charge and confirms it later (3DS, bank debit, webhook). */
    const PENDING = 'pending';
    const FAILED  = 'failed';

    /** @var string */
    public $status;
    /** @var string Decimal string. */
    public $amount;
    /** @var string|null The gateway's id for the payment, e.g. a PaymentIntent or a PayPal capture. */
    public $reference;
    /** @var string|null Link to the payment in the gateway's dashboard. */
    public $link;
    /** @var array Saved on the transaction (`transaction_meta`). */
    public $meta;
    /** @var array Returned to the booking form, e.g. a client secret. Never saved. */
    public $client_data;
    /** @var string|null The transaction's secret id, set by `parse_event()` so core can find the row. */
    public $secret_id;

    public function __construct( string $status, string $amount, ?string $reference = null, array $meta = [], array $client_data = [], ?string $link = null, ?string $secret_id = null ) {
        $this->status      = $status;
        $this->amount      = $amount;
        $this->reference   = $reference;
        $this->meta        = $meta;
        $this->client_data = $client_data;
        $this->link        = $link;
        $this->secret_id   = $secret_id;
    }

    /** Money moved, or may still move: a failed booking must void or refund it. */
    public function holds_money(): bool {
        return in_array( $this->status, [ self::SUCCEEDED, self::PENDING ], true );
    }
}
