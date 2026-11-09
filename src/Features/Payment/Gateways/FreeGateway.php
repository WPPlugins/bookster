<?php
namespace Bookster\Features\Payment\Gateways;

use Bookster\Features\Checkout\CheckoutAmount;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Checkout\PriceChangedException;
use Bookster\Features\Payment\PaymentGateway;
use Bookster\Features\Payment\PaymentResult;
use Bookster\Models\TransactionModel;

/**
 * Nothing to pay now. Core marks a booking paid only when its total is 0; a booking whose
 * deposit is 0 still owes its total.
 */
class FreeGateway implements PaymentGateway {

    public function id(): string {
        return PaymentGatewayEnum::FREE;
    }

    public function label(): string {
        return __( 'Free', 'bookster' );
    }

    public function is_enabled(): bool {
        return true;
    }

    public function supports( string $feature ): bool {
        return self::FEATURE_SERIES === $feature;
    }

    public function create_session( CheckoutAmount $amount, string $secret_id, ?TransactionModel $previous ): PaymentResult {
        throw new \LogicException( 'Free checkout has no session.' );
    }

    public function charge( CheckoutAmount $amount, ?TransactionModel $session, array $transaction_input ): ?PaymentResult {
        if ( 0 !== $amount->due_minor() ) {
            throw new PriceChangedException( '0.00', $amount->due() );
        }
        return null;
    }

    public function void_or_refund( PaymentResult $result ): void {
    }

    public function parse_event( \WP_REST_Request $request ): ?PaymentResult {
        return null;
    }
}
