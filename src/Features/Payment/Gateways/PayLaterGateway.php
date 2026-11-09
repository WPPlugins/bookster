<?php
namespace Bookster\Features\Payment\Gateways;

use Bookster\Features\Checkout\CheckoutAmount;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Payment\PaymentGateway;
use Bookster\Features\Payment\PaymentResult;
use Bookster\Models\TransactionModel;
use Bookster\Services\SettingsService;

/**
 * Pay at the appointment: nothing is charged and no transaction is written.
 */
class PayLaterGateway implements PaymentGateway {

    public function id(): string {
        return PaymentGatewayEnum::LATER;
    }

    public function label(): string {
        return __( 'Pay Later', 'bookster' );
    }

    public function is_enabled(): bool {
        return null !== SettingsService::get_instance()->get_public_data()['paymentGateway']['later'];
    }

    public function supports( string $feature ): bool {
        return self::FEATURE_SERIES === $feature;
    }

    public function create_session( CheckoutAmount $amount, string $secret_id, ?TransactionModel $previous ): PaymentResult {
        throw new \LogicException( 'Pay later has no checkout session.' );
    }

    public function charge( CheckoutAmount $amount, ?TransactionModel $session, array $transaction_input ): ?PaymentResult {
        return null;
    }

    public function void_or_refund( PaymentResult $result ): void {
    }

    public function parse_event( \WP_REST_Request $request ): ?PaymentResult {
        return null;
    }
}
