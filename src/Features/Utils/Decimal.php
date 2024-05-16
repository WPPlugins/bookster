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
     * @param Decimal|int|float|string $operand
     */
    public function add( $operand ) {
        $operation = new DecimalOperation( DecimalOperation::ADD, self::parse_operand( $operand ) );
        $result    = self::do_operation_to_number( $this->to_number(), $operation );
        return self::from_number( $result );
    }

    /**
     * @param Decimal|int|float|string $operand
     */
    public function subtract( $operand ) {
        $operation = new DecimalOperation( DecimalOperation::SUBTRACT, self::parse_operand( $operand ) );
        $result    = self::do_operation_to_number( $this->to_number(), $operation );
        return self::from_number( $result );
    }

    /**
     * @param Decimal|int|float|string $operand
     */
    public function multiply( $operand ) {
        $operation = new DecimalOperation( DecimalOperation::MULTIPLY, self::parse_operand( $operand ) );
        $result    = self::do_operation_to_number( $this->to_number(), $operation );
        return self::from_number( $result );
    }

    /**
     * @param Decimal|int|float|string $operand
     */
    public function divide( $operand ) {
        $operation = new DecimalOperation( DecimalOperation::DIVIDE, self::parse_operand( $operand ) );
        $result    = self::do_operation_to_number( $this->to_number(), $operation );
        return self::from_number( $result );
    }

    public function equals( Decimal $operand ) {
        return $this->int_value === $operand->int_value;
    }

    public function greater_than( Decimal $operand ) {
        return $this->int_value > $operand->int_value;
    }

    public function greater_than_or_equals( Decimal $operand ) {
        return $this->int_value >= $operand->int_value;
    }

    public function less_than( Decimal $operand ) {
        return $this->int_value < $operand->int_value;
    }

    public function less_than_or_equals( Decimal $operand ) {
        return $this->int_value <= $operand->int_value;
    }

    public function is_positive() {
        return $this->int_value > 0;
    }

    public function is_negative() {
        return $this->int_value < 0;
    }

    public function is_zero() {
        return 0 === $this->int_value;
    }

    public function clone() {
        return new Decimal( $this->int_value );
    }

    /**
     * Do multiple operations then round to decimal places once.
     *
     * @param DecimalOperation[] $operations
     *
     * @return Decimal
     */
    public function pipe( $operations ) {
        $result = $this->to_number();
        foreach ( $operations as $operation ) {
            $result = self::do_operation_to_number( $result, $operation );
        }
        return self::from_number( $result );
    }

    /**
     * @param int|float        $input
     * @param DecimalOperation $operation
     *
     * @return int|float
     */
    private static function do_operation_to_number( $input, $operation ) {
        switch ( $operation->operator ) {
            case DecimalOperation::ADD:
                return $input + $operation->operand->to_number();
            case DecimalOperation::SUBTRACT:
                return $input - $operation->operand->to_number();
            case DecimalOperation::MULTIPLY:
                return $input * $operation->operand->to_number();
            case DecimalOperation::DIVIDE:
                return $input / $operation->operand->to_number();
            default:
                throw new \InvalidArgumentException( 'Invalid operator' );
        }
    }

    /**
     * @param Decimal|int|float|string $operand
     *
     * @return Decimal
     */
    private static function parse_operand( $operand ) {
        if ( $operand instanceof Decimal ) {
            return $operand;
        } elseif ( is_int( $operand ) || is_float( $operand ) ) {
            return self::from_number( $operand );
        } elseif ( is_string( $operand ) ) {
            return self::from_string( $operand );
        } else {
            throw new \InvalidArgumentException( 'Invalid operand' );
        }
    }

    private static $zero;
    public static function zero() {
        if ( ! self::$zero ) {
            self::$zero = new Decimal( 0 );
        }
        return self::$zero;
    }
}
