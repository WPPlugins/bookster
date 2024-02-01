<?php
namespace Bookster\Features\Utils;

/**
 * Operation on decimal values
 */
class DecimalOperation {
    const ADD        = 'add';
    const SUBTRACT   = 'subtract';
    const MULTIPLY   = 'multiply';
    const DIVIDE     = 'divide';
    const NONE       = 'none';
    const PERCENTAGE = 'percentage';

    /** @var string */
    private $operator;
    /** @var Decimal|null */
    private $operand;

    /**
     * @param string       $operator
     * @param Decimal|null $operand
     */
    public function __construct( $operator, $operand = null ) {
        if ( ! in_array( $operator, [ self::ADD, self::SUBTRACT, self::MULTIPLY, self::DIVIDE, self::NONE, self::PERCENTAGE ], true ) ) {
            throw new \InvalidArgumentException( 'Invalid operator' );
        }
        if ( self::NONE !== $operator && is_null( $operand ) ) {
            throw new \InvalidArgumentException( 'Invalid operand' );
        }
        $this->operator = $operator;
        $this->operand  = $operand;
    }

    /**
     * @param Decimal            $input
     * @param DecimalOperation[] $operations
     *
     * @return Decimal
     */
    public static function pipe( $input, $operations ) {
        $result = $input->to_number();
        foreach ( $operations as $operation ) {
            $result = $operation->apply_for_numeric( $result );
        }
        return Decimal::from_number( $result );
    }

    /**
     * @param Decimal $input
     *
     * @return Decimal
     */
    public function apply( $input ) {
        return Decimal::from_number( $this->apply_for_numeric( $input->to_number() ) );
    }

    /**
     * @param int|float $input
     *
     * @return int|float
     */
    private function apply_for_numeric( $input ) {
        switch ( $this->operator ) {
            case self::ADD:
                return $input + $this->operand->to_number();
            case self::SUBTRACT:
                return $input - $this->operand->to_number();
            case self::MULTIPLY:
                return $input * $this->operand->to_number();
            case self::DIVIDE:
                return $input / $this->operand->to_number();
            case self::PERCENTAGE:
                return $input * $this->operand->to_number() / 100;
            case self::NONE:
                return $input;
            default:
                throw new \InvalidArgumentException( 'Invalid operator' );
        }
    }
}
