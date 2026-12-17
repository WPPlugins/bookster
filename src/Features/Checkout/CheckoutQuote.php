<?php
namespace Bookster\Features\Checkout;

/**
 * The `checkout/quote` response: what the server charges for a booking request before a gateway is picked.
 *
 * @parity none — the server's answer; the form shows it as given.
 */
class CheckoutQuote {

    /**
     * @param CheckoutAmount $amount  Priced by `CheckoutService::price()`.
     * @param array[]        $choices `PaymentService::choice_data()` of each choice this request can pay with.
     * @param array[]        $sources `SourceCover::$client` of each payment source that pays part of it.
     * @return array{dueNow: string, total: string, dueLater: string, covered: string, choices: array[], sources: array[]} Decimal strings, as the transaction table stores them.
     */
    public static function of( CheckoutAmount $amount, array $choices, array $sources = [] ): array {
        return [
            'dueNow'   => $amount->due(),
            'total'    => $amount->total(),
            'dueLater' => $amount->due_later(),
            'covered'  => $amount->covered(),
            'choices'  => array_values( $choices ),
            'sources'  => array_values( $sources ),
        ];
    }
}
