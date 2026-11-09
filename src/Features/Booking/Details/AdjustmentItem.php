<?php
namespace Bookster\Features\Booking\Details;

use Bookster\Features\Utils\Decimal;

/** One Item in Adjustment Section of Details */
class AdjustmentItem {

    /** @var string */
    public $id;
    /** @var string */
    public $title;
    /** @var Formula */
    public $formula;
    /** @var Decimal */
    public $amount;
    /** @var array|null */
    public $meta;

    /**
     * @param string     $id
     * @param string     $title
     * @param Formula    $formula
     * @param Decimal    $amount
     * @param array|null $meta
     */
    public function __construct( $id, $title, $formula, $amount, $meta = null ) {
        $this->id      = $id;
        $this->title   = $title;
        $this->formula = $formula;
        $this->amount  = $amount;
        $this->meta    = $meta;
    }

    public static function from_json( array $item_json ): AdjustmentItem {
        return new AdjustmentItem(
            $item_json['id'],
            $item_json['title'],
            Formula::from_json( $item_json['formula'] ),
            Decimal::from_number( $item_json['amount'] ),
            isset( $item_json['meta'] ) ? $item_json['meta'] : null
        );
    }

    public function to_json(): array {
        return [
            'id'      => $this->id,
            'title'   => $this->title,
            'formula' => $this->formula->to_json(),
            'amount'  => $this->amount->to_number(),
            'meta'    => $this->meta,
        ];
    }

    public function calculate( Decimal $subtotal, Decimal $current_amount ): Decimal {
        $this->amount = $this->formula->run_formula( $subtotal, $current_amount );
        return $this->amount;
    }
}
