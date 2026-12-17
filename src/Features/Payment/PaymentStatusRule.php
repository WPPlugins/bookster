<?php
namespace Bookster\Features\Payment;

use Bookster\Features\Enums\PaymentStatusEnum;

/**
 * A booking's payment status follows its amounts. A refund never makes money owed: the status reads what
 * was received (`paid_amount + refunded_amount`), as Stripe, Square and Shopify keep received beside refunded.
 * Twin: `paymentStatusFromAmounts` in packages/booking/src/details/paymentLabel.ts, both run
 * packages/booking/src/details/__fixtures__/paymentStatus.cases.json.
 *
 * @parity none
 */
class PaymentStatusRule {

    /**
     * @param int $received Minor units: the paid amount plus what was refunded.
     * @param int $total    Minor units.
     * @param int $refunded Minor units.
     */
    public static function from_amounts( int $received, int $total, int $refunded = 0 ): string {
        if ( $refunded > 0 && $refunded >= $received ) {
            return PaymentStatusEnum::REFUNDED;
        }
        if ( $received >= $total ) {
            return PaymentStatusEnum::COMPLETE;
        }
        return PaymentStatusEnum::INCOMPLETE;
    }

    /**
     * The status after a price change: from what was received, except a refunded booking stays refunded.
     *
     * @param string $stored   The stored status.
     * @param int    $received Minor units.
     * @param int    $total    The new total, minor units.
     * @param int    $refunded Minor units.
     * @return string|null Null when the stored status stands.
     */
    public static function repriced( string $stored, int $received, int $total, int $refunded = 0 ): ?string {
        if ( PaymentStatusEnum::REFUNDED === $stored ) {
            return null;
        }
        $next = self::from_amounts( $received, $total, $refunded );
        return self::same( $next, $stored ) ? null : $next;
    }

    /**
     * `unpaid` is the old name for an incomplete payment with nothing paid.
     *
     * @param string $a
     * @param string $b
     */
    public static function same( string $a, string $b ): bool {
        return self::normalize( $a ) === self::normalize( $b );
    }

    private static function normalize( string $status ): string {
        return PaymentStatusEnum::UNPAID === $status ? PaymentStatusEnum::INCOMPLETE : $status;
    }
}
