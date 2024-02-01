<?php
namespace Bookster\Features\Utils;

/**
 * Make sure Price and Amount are calculated with the same precision as the frontend.
 */
class Decimal {
    const NUMBER_OF_DECIMALS = 2;
    const INTEGER_MULTIPLIER = 100;

    /** @var int save converted int value from decimal */
    private $int_value;

    /**
     * @param int|float $value
     */
    private function __construct( $value ) {
        if ( is_int( $value ) ) {
            $this->int_value = $value;
        } else {
            $this->int_value = (int) round( $value );
        }
    }

    public static function from_string( string $value ) {
        return self::from_number( floatval( $value ) );
    }

    /**
     * @param int|float $value
     */
    public static function from_number( $value ) {
        return new Decimal( $value * self::INTEGER_MULTIPLIER );
    }

    public function to_string() {
        return number_format( $this->to_number(), self::NUMBER_OF_DECIMALS, '.', '' );
    }

    public function to_number() {
        return $this->int_value / self::INTEGER_MULTIPLIER;
    }

    /**
     * @param int|float $operand
     */
    public function add( $operand ) {
        $operation = new DecimalOperation( DecimalOperation::ADD, self::from_number( $operand ) );
        return $operation->apply( $this );
    }

    /**
     * @param int|float $operand
     */
    public function subtract( $operand ) {
        $operation = new DecimalOperation( DecimalOperation::SUBTRACT, self::from_number( $operand ) );
        return $operation->apply( $this );
    }

    /**
     * @param int|float $operand
     */
    public function multiply( $operand ) {
        $operation = new DecimalOperation( DecimalOperation::MULTIPLY, self::from_number( $operand ) );
        return $operation->apply( $this );
    }

    /**
     * @param int|float $operand
     */
    public function divide( $operand ) {
        $operation = new DecimalOperation( DecimalOperation::DIVIDE, self::from_number( $operand ) );
        return $operation->apply( $this );
    }

    public function equals( Decimal $operand ) {
        return $this->int_value === $operand->int_value;
    }
}
