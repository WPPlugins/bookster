<?php
namespace Bookster\Features\Notice\Data\Items;

use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Notice\Data\DataItem;
use Bookster\Features\Notice\Data\Field;
use Bookster\Features\Utils\Decimal;
use Bookster\Models\TransactionModel;
use Bookster\Services\PaymentService;

/**
 * Money a refund row sent back: how much, why and where it goes.
 *
 * @parity none
 */
class RefundItem extends DataItem {

    public function id(): string {
        return 'refund';
    }

    public function label(): string {
        return __( 'Refund', 'bookster' );
    }

    public function fields(): array {
        return [
            new Field( 'amount', Field::MONEY, __( 'Refund amount', 'bookster' ) ),
            // Staff type it in the refund dialog.
            new Field( 'reason', Field::USER_TEXT, __( 'Refund reason', 'bookster' ) ),
            new Field( 'method', Field::TEXT, __( 'Where the refund goes, e.g. "Stripe"', 'bookster' ) ),
            new Field( 'how', Field::TEXT, __( 'How the money comes back, as a sentence', 'bookster' ) ),
        ];
    }

    public function sample(): array {
        return [
            'amount' => PaymentService::get_instance()->format_price( '40' ),
            'reason' => __( 'Appointment canceled.', 'bookster' ),
            'method' => 'Stripe',
            'how'    => self::how_of( 'Stripe', false ),
        ];
    }

    /**
     * @param TransactionModel $refund A refund row.
     * @return array Item values.
     */
    public static function values_of( TransactionModel $refund ): array {
        $minor  = Decimal::from_string( (string) $refund->amount )->to_minor_units();
        $direct = self::is_direct( $refund );
        // Money given back outside Bookster: the dialog's reason is staff's own note of it, not for the customer.
        $outside = $direct && PaymentGatewayEnum::MANUAL !== (string) $refund->payment_gateway;
        $reason  = $outside ? '' : trim( (string) $refund->transaction_message );
        // The default message puts the reason between two sentences.
        if ( '' !== $reason && ! preg_match( '/[.!?]$/u', $reason ) ) {
            $reason .= '.';
        }
        $method = self::method_of( $refund );
        return [
            'amount' => PaymentService::get_instance()->format_price( Decimal::from_minor_units( abs( $minor ) )->to_string() ),
            'reason' => $reason,
            'method' => $method,
            'how'    => self::how_of( $method, $direct ),
        ];
    }

    /**
     * @param string $method method_of().
     * @param bool   $direct The money went back another way than a gateway: nothing for a bank to show later.
     */
    private static function how_of( string $method, bool $direct ): string {
        if ( $direct ) {
            return __( 'We gave the money back to you directly.', 'bookster' );
        }
        /* translators: %s: the payment gateway, e.g. Stripe */
        return sprintf( __( 'The money goes back to %s; your bank may take a few days to show it.', 'bookster' ), $method );
    }

    /**
     * A refund recorded only: a manual payment's, or money given back outside Bookster.
     *
     * @param TransactionModel $refund
     */
    private static function is_direct( TransactionModel $refund ): bool {
        $meta = json_decode( (string) wp_json_encode( $refund->transaction_meta ), true );
        return PaymentGatewayEnum::MANUAL === (string) $refund->payment_gateway || ! empty( $meta['outside'] );
    }

    /**
     * The gateway's name, as the admin labels it. A refund recorded only (a manual payment, or money given
     * back outside Bookster) went another way that Bookster doesn't know.
     *
     * @param TransactionModel $refund
     */
    private static function method_of( TransactionModel $refund ): string {
        $id = (string) $refund->payment_gateway;
        if ( self::is_direct( $refund ) ) {
            return __( 'you directly', 'bookster' );
        }
        $labels = [
            PaymentGatewayEnum::STRIPE => 'Stripe',
            PaymentGatewayEnum::PAYPAL => 'PayPal',
        ];
        if ( isset( $labels[ $id ] ) ) {
            return $labels[ $id ];
        }
        $gateway = PaymentService::get_instance()->get_gateway( $id );
        return null === $gateway ? $id : $gateway->label();
    }
}
