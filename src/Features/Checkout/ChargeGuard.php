<?php
namespace Bookster\Features\Checkout;

use Bookster\Features\Payment\PaymentGateway;
use Bookster\Features\Payment\PaymentResult;

/**
 * Runs the write that follows a charge; if it throws, the money goes back before the error
 * leaves — no WP calls, no DB access.
 *
 * @parity none — server-only checkout rule.
 */
class ChargeGuard {

    /**
     * @param PaymentGateway     $gateway
     * @param PaymentResult|null $result What `charge()` returned.
     * @param callable           $write  Everything after the charge, up to COMMIT.
     * @return mixed What $write returns.
     * @throws PaymentReversedException When $write threw after money moved.
     * @throws \Throwable               What $write threw, when no money moved.
     */
    public static function run( PaymentGateway $gateway, ?PaymentResult $result, callable $write ) {
        try {
            return $write();
        } catch ( \Throwable $ex ) {
            if ( null === $result || ! $result->holds_money() ) {
                throw $ex;
            }

            $refund_error = null;
            try {
                $gateway->void_or_refund( $result );
            } catch ( \Throwable $refund_ex ) {
                $refund_error = $refund_ex;
            }
            throw new PaymentReversedException( $ex, $gateway->id(), $result, $refund_error );
        }
    }
}
