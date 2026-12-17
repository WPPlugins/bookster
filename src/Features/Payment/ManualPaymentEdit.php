<?php
namespace Bookster\Features\Payment;

use Bookster\Features\Enums\PaymentStatusEnum;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Utils\Decimal;

/**
 * The payment fields of a staff, agent or API booking update. The status follows the amounts, so it is
 * never taken as sent: a changed paid amount goes to PaymentApplierService::adjust(), and a status sent
 * alone is refused unless the amounts already give it.
 *
 * @parity none
 */
class ManualPaymentEdit {

    /**
     * @param array    $stored     The booking as stored (to_array shape).
     * @param array    $attributes The update.
     * @param int|null $decimals   The currency's; null reads the setting.
     * @return array{attributes: array, paid_amount: ?string} The update to save, and the paid amount to
     *         adjust to (null: no change, or sent as null). An order's booking keeps `paid_amount` for the
     *         order guard to drop, and its status is dropped: the order sets it.
     * @throws InvalidArgumentException For a status the amounts don't give, or a paid amount that isn't a
     *         number of 0 or more; before anything is saved.
     */
    public static function split( array $stored, array $attributes, ?int $decimals = null ): array {
        $status = array_key_exists( 'payment_status', $attributes ) ? (string) $attributes['payment_status'] : null;
        unset( $attributes['payment_status'] );
        if ( (int) ( $stored['order_id'] ?? 0 ) > 0 ) {
            return [
                'attributes'  => $attributes,
                'paid_amount' => null,
            ];
        }

        $paid = self::minor( $stored['paid_amount'] ?? 0, $decimals );
        $sent = $attributes['paid_amount'] ?? null;
        unset( $attributes['paid_amount'] );
        if ( null !== $sent ) {
            self::require_paid_amount( (string) $sent );
            if ( self::minor( $sent, $decimals ) !== $paid ) {
                return [
                    'attributes'  => $attributes,
                    'paid_amount' => Decimal::from_string( (string) $sent, $decimals )->to_string(),
                ];
            }
        }

        $stored_status = (string) ( $stored['payment_status'] ?? '' );
        $refunded      = self::minor( $stored['refunded_amount'] ?? 0, $decimals );
        $total         = self::minor( $stored['total_amount'] ?? 0, $decimals );
        $new_total     = array_key_exists( 'total_amount', $attributes ) ? self::minor( $attributes['total_amount'], $decimals ) : $total;
        if ( $new_total !== $total ) {
            $repriced = PaymentStatusRule::repriced( $stored_status, $paid + $refunded, $new_total, $refunded );
            if ( null !== $repriced ) {
                $attributes['payment_status'] = $repriced;
            }
            return [
                'attributes'  => $attributes,
                'paid_amount' => null,
            ];
        }

        // A re-sent stored status is no change, so an older row's hand-picked status stays.
        if ( null !== $status && ! PaymentStatusRule::same( $status, $stored_status ) ) {
            $derived = PaymentStatusRule::from_amounts( $paid + $refunded, $total, $refunded );
            if ( ! PaymentStatusRule::same( $status, $derived ) ) {
                throw new InvalidArgumentException(
                    esc_html__( 'The payment status follows the paid amount. Change the paid amount instead.', 'bookster' )
                );
            }
            $attributes['payment_status'] = $derived;
        }
        return [
            'attributes'  => $attributes,
            'paid_amount' => null,
        ];
    }

    /**
     * Decimal reads text as 0, which would wipe what was paid.
     *
     * @param string $paid_amount
     * @throws InvalidArgumentException For text or a negative amount.
     */
    public static function require_paid_amount( string $paid_amount ) {
        if ( ! is_numeric( $paid_amount ) || (float) $paid_amount < 0 ) {
            throw new InvalidArgumentException( esc_html__( 'The paid amount must be a number of 0 or more.', 'bookster' ) );
        }
    }

    /**
     * A new booking's starting status may not claim more than its paid amount.
     *
     * @param string $status
     * @param mixed  $paid
     * @param mixed  $total
     * @throws InvalidArgumentException For `complete` with less than the total paid.
     */
    public static function require_starting_status( string $status, $paid, $total ) {
        if ( PaymentStatusEnum::COMPLETE === $status && self::minor( $paid, null ) < self::minor( $total, null ) ) {
            throw new InvalidArgumentException(
                esc_html__( 'The payment status follows the paid amount. Change the paid amount instead.', 'bookster' )
            );
        }
    }

    /**
     * @param mixed    $amount
     * @param int|null $decimals
     */
    private static function minor( $amount, ?int $decimals ): int {
        return Decimal::from_string( (string) $amount, $decimals )->to_minor_units();
    }
}
