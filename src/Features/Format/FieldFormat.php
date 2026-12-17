<?php
namespace Bookster\Features\Format;

/**
 * Price and duration text for record fields. Mirrors `packages/utils/src/helpers/fieldFormat.helper.ts`;
 * both run `packages/utils/test/fixtures/field-format.json`.
 *
 * `$settings` is the `paymentSettings` shape: currency, currency_symbol, currency_position,
 * thousand_separator, decimal_separator, number_of_decimals.
 */
class FieldFormat {

    /**
     * Rounds once, half away from zero, on the decimal digits of the input: `1.15` with one decimal is `1.2`,
     * `1.149` is `1.1`, here and in JS. Text after the number is ignored, as `parseFloat` does.
     *
     * @param string|int|float $amount
     * @param array            $settings
     */
    public static function amount( $amount, array $settings ): string {
        $decimals = (int) ( $settings['number_of_decimals'] ?? 2 );
        // json_encode gives a float its shortest round-trip digits, the same digits JS String() gives.
        $text = is_float( $amount ) ? (string) json_encode( $amount ) : trim( (string) $amount ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- runs without WordPress in unit tests.
        preg_match( '/^(-)?(\d*)(?:\.(\d*))?/', $text, $match );
        $negative = ! empty( $match[1] );
        $integer  = ltrim( $match[2] ?? '', '0' );
        $fraction = $match[3] ?? '';

        $digits = $integer . str_pad( substr( $fraction, 0, $decimals ), $decimals, '0' );
        if ( strlen( $fraction ) > $decimals && $fraction[ $decimals ] >= '5' ) {
            $digits = self::increment( $digits );
        }
        $digits = str_pad( ltrim( $digits, '0' ), $decimals + 1, '0', STR_PAD_LEFT );

        $integer  = substr( $digits, 0, strlen( $digits ) - $decimals );
        $fraction = $decimals > 0 ? substr( $digits, -$decimals ) : '';
        $sign     = $negative && '' !== trim( $digits, '0' ) ? '-' : '';

        $thousand = ( $settings['thousand_separator'] ?? ',' ) === 'none' ? '' : ( $settings['thousand_separator'] ?? ',' );
        $integer  = preg_replace( '/\B(?=(\d{3})+(?!\d))/', $thousand, $integer );

        return $sign . $integer . ( '' === $fraction ? '' : ( $settings['decimal_separator'] ?? '.' ) . $fraction );
    }

    /**
     * @param string $digits A run of digits, possibly empty.
     */
    private static function increment( string $digits ): string {
        $position = strlen( $digits ) - 1;
        while ( $position >= 0 && '9' === $digits[ $position ] ) {
            $digits[ $position ] = '0';
            --$position;
        }
        return $position < 0 ? '1' . $digits : substr_replace( $digits, (string) ( (int) $digits[ $position ] + 1 ), $position, 1 );
    }

    /**
     * @param string|int|float $amount
     * @param array            $settings
     */
    public static function price( $amount, array $settings ): string {
        $value  = self::amount( $amount, $settings );
        $sign   = '-' === substr( $value, 0, 1 ) ? '-' : '';
        $value  = ltrim( $value, '-' );
        $symbol = $settings['currency_symbol'] ?? $settings['currency'] ?? '';

        switch ( $settings['currency_position'] ?? 'before' ) {
            case 'before_with_space':
                return "$sign$symbol $value";
            case 'after':
                return "$sign$value$symbol";
            case 'after_with_space':
                return "$sign$value $symbol";
            default:
                return "$sign$symbol$value";
        }
    }

    /**
     * Whole percent off, or null when the compare-at price is not higher.
     *
     * @param string|int|float      $price
     * @param string|int|float|null $compare_at
     */
    public static function discount_percent( $price, $compare_at ): ?int {
        if ( null === $compare_at || '' === $compare_at ) {
            return null;
        }
        $price_cents   = (int) round( (float) $price * 100 );
        $compare_cents = (int) round( (float) $compare_at * 100 );
        if ( $compare_cents <= $price_cents || $compare_cents <= 0 ) {
            return null;
        }
        return (int) round( ( $compare_cents - $price_cents ) * 100 / $compare_cents );
    }

    /**
     * HTML: the struck compare-at price, the price, then the discount. Only the price when there is no discount.
     *
     * @param string|int|float      $price
     * @param string|int|float|null $compare_at
     * @param array                 $settings
     */
    public static function compare_price( $price, $compare_at, array $settings ): string {
        $current = self::escape( self::price( $price, $settings ) );
        $percent = self::discount_percent( $price, $compare_at );
        if ( null === $percent ) {
            return $current;
        }

        return sprintf(
            '<s class="bookster-price-compare">%1$s</s> %2$s <span class="bookster-price-discount">−%3$d%%</span>',
            self::escape( self::price( $compare_at, $settings ) ),
            $current,
            $percent
        );
    }

    /**
     * @param int    $minutes
     * @param string $format `auto` (whole hours and minutes from 60 up) or `minutes`. `hours` is the old name of `auto`.
     */
    public static function duration( int $minutes, string $format = 'auto' ): string {
        if ( 'minutes' === $format || $minutes < 60 ) {
            /* translators: %d: number of minutes */
            return sprintf( _n( '%d min', '%d mins', $minutes, 'bookster' ), $minutes );
        }

        $hours = intdiv( $minutes, 60 );
        $rest  = $minutes % 60;
        /* translators: %d: number of hours */
        $text = sprintf( _n( '%d hour', '%d hours', $hours, 'bookster' ), $hours );
        if ( $rest > 0 ) {
            /* translators: %d: number of minutes */
            $text .= ' ' . sprintf( _n( '%d min', '%d mins', $rest, 'bookster' ), $rest );
        }
        return $text;
    }

    private static function escape( string $text ): string {
        return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
    }
}
