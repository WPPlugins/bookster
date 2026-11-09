<?php
namespace Bookster\Features\Booking;

use Bookster\Features\Utils\Decimal;
use Bookster\Features\Booking\Details\Booking;
use Bookster\Features\Booking\Details\Adjustment;
use Bookster\Features\Booking\Details\Tax;

/** Booking Details */
class Details {

    /** @var Booking */
    public $booking;
    /** @var Adjustment */
    public $adjustment;
    /** @var Tax */
    public $tax;

    public function __construct( Booking $booking, Adjustment $adjustment, Tax $tax ) {
        $this->booking    = $booking;
        $this->adjustment = $adjustment;
        $this->tax        = $tax;
    }

    public static function from_json( array $details_json ): Details {
        $booking    = Booking::from_json( $details_json['booking'] );
        $adjustment = Adjustment::from_json( $details_json['adjustment'] );
        $tax        = Tax::from_json( $details_json['tax'] );
        return new Details( $booking, $adjustment, $tax );
    }

    /**
     * Details as stored on a booking row. Imports, the API and older versions may store partial
     * details: missing parts read as empty, a missing amount as the booking total.
     *
     * @param mixed            $details_json
     * @param int|float|string $total_amount Booking `total_amount`.
     */
    public static function from_booking_details( $details_json, $total_amount = 0 ): Details {
        return self::from_json( self::normalize_json( $details_json, $total_amount ) );
    }

    /**
     * @param mixed            $details_json
     * @param int|float|string $total_amount
     */
    public static function normalize_json( $details_json, $total_amount = 0 ): array {
        $details_json = is_array( $details_json ) ? $details_json : [];
        $total        = is_numeric( $total_amount ) ? (float) $total_amount : 0;
        $amount_keys  = [
            'booking'    => 'subtotal',
            'adjustment' => 'subtotal',
            'tax'        => 'total',
        ];

        foreach ( $amount_keys as $key => $amount_key ) {
            $section = isset( $details_json[ $key ] ) && is_array( $details_json[ $key ] ) ? $details_json[ $key ] : [];
            $items   = isset( $section['items'] ) && is_array( $section['items'] ) ? $section['items'] : [];

            $section['items']       = array_values( array_filter( $items, 'is_array' ) );
            $section[ $amount_key ] = isset( $section[ $amount_key ] ) && is_numeric( $section[ $amount_key ] )
                ? $section[ $amount_key ]
                : $total;
            $details_json[ $key ]   = $section;
        }
        return $details_json;
    }

    public function to_json(): array {
        return [
            'booking'    => $this->booking->to_json(),
            'adjustment' => $this->adjustment->to_json(),
            'tax'        => $this->tax->to_json(),
        ];
    }

    public function calculate(): Decimal {
        $booking_subtotal    = $this->booking->calculate();
        $adjustment_subtotal = $this->adjustment->calculate( $booking_subtotal );
        return $this->tax->calculate( $adjustment_subtotal );
    }

    public function clean() {
        $adjustment_items = [];
        foreach ( $this->adjustment->items as $item ) {
            if ( ! $item->amount->is_zero() ) {
                $adjustment_items[] = $item;
            }
        }
        $this->adjustment->items = $adjustment_items;

        $tax_items = [];
        foreach ( $this->tax->items as $item ) {
            if ( ! $item->amount->is_zero() ) {
                $tax_items[] = $item;
            }
        }
        $this->tax->items = $tax_items;
    }
}
