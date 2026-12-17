<?php
namespace Bookster\Features\Payment;

use Bookster\Features\Checkout\CheckoutAmount;
use Bookster\Models\TransactionModel;

/**
 * A way to pay at checkout. Register one through the `bookster_payment_gateways` filter.
 *
 * Core prices the checkout, writes every transaction row and applies payments; a gateway only talks
 * to its payment provider. Money moves only in `charge()`, which runs after the slots are reserved
 * and before anything is written; if the booking then fails, core calls `void_or_refund()`.
 */
interface PaymentGateway {

    /** Feature for `supports()`: pays for several dates (an order) in one charge. */
    const FEATURE_SERIES = 'series';
    /** Feature for `supports()`: the customer approves a session (`create_session()`) before the charge. */
    const FEATURE_SESSION = 'session';
    /** Feature for `supports()`: a saved booking's failed or pending payment can be charged again with new details (`charge()` on its transaction). */
    const FEATURE_RETRY = 'retry';

    /** @return string The `payment_gateway` value, e.g. `payment-stripe`. */
    public function id(): string;

    public function label(): string;

    /** Turned on in the settings and ready to take payments. */
    public function is_enabled(): bool;

    /**
     * @param string $feature self::FEATURE_*.
     */
    public function supports( string $feature ): bool;

    /**
     * Opens, or updates, the payment the customer approves in the booking form. No money moves.
     *
     * @param CheckoutAmount        $amount    Priced by core.
     * @param string                $secret_id The transaction's secret id; keep it with the payment so `parse_event()` can return it.
     * @param TransactionModel|null $previous  This form's earlier session for this gateway, to update instead of opening another.
     * @return PaymentResult Status `created`; `client_data` goes to the form.
     */
    public function create_session( CheckoutAmount $amount, string $secret_id, ?TransactionModel $previous ): PaymentResult;

    /**
     * Takes the money. The only place money moves.
     *
     * @param CheckoutAmount        $amount            Priced by core; equals the session's amount.
     * @param TransactionModel|null $session           The session the form opened; null for gateways without one.
     * @param array                 $transaction_input The request's `transactionInput`, e.g. a confirmation token.
     * @return PaymentResult|null Null when nothing is charged and nothing is recorded (pay later, free).
     */
    public function charge( CheckoutAmount $amount, ?TransactionModel $session, array $transaction_input ): ?PaymentResult;

    /**
     * Gives the money back after the booking failed: cancels what is not captured yet, refunds the rest.
     *
     * @param PaymentResult $result What `charge()` returned.
     * @throws \Throwable When the provider refuses; core logs it and tells the admin.
     */
    public function void_or_refund( PaymentResult $result ): void;

    /**
     * Reads a webhook or redirect from the provider.
     *
     * @param \WP_REST_Request $request
     * @return PaymentResult|null With `secret_id` set; null for an event core does not act on.
     */
    public function parse_event( \WP_REST_Request $request ): ?PaymentResult;
}
