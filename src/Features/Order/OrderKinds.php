<?php
namespace Bookster\Features\Order;

/**
 * What an order is (`stay`, `series`, `bundle`, …), named by the add-on that creates it. The kind
 * is stored on the order. Its `visits` says what the customer attends as one: `one` for the whole
 * order (lists show it as one row), `each_booking` for every booking on its own.
 *
 * @parity none — WP filters only.
 */
class OrderKinds {

    public const VISITS_ONE          = 'one';
    public const VISITS_EACH_BOOKING = 'each_booking';

    /**
     * The kind of a new order, from its appointments. Empty when no add-on names it.
     *
     * @param array[] $appt_inputs Each booking's apptInput.
     * @param array[] $inputs      Each booking's whole request, when there is one (customer checkout).
     */
    public static function kind_of( array $appt_inputs, array $inputs = [] ): string {
        $kind = apply_filters( 'bookster_order_kind', '', $appt_inputs, $inputs );
        return is_string( $kind ) ? substr( $kind, 0, 20 ) : '';
    }

    /**
     * Every kind add-ons register, each with its visits and the label staff read on the Orders page.
     * A missing or unknown visits reads `each_booking`; a missing label reads empty.
     *
     * @return array<string, array{visits: string, label: string}>
     */
    public static function registered(): array {
        $kinds = [];
        foreach ( (array) apply_filters( 'bookster_order_kinds', [] ) as $kind => $definition ) {
            if ( ! is_string( $kind ) || '' === $kind ) {
                continue;
            }
            $visits         = is_array( $definition ) ? ( $definition['visits'] ?? null ) : null;
            $label          = is_array( $definition ) ? ( $definition['label'] ?? '' ) : '';
            $kinds[ $kind ] = [
                'visits' => self::VISITS_ONE === $visits ? self::VISITS_ONE : self::VISITS_EACH_BOOKING,
                'label'  => is_string( $label ) ? $label : '',
            ];
        }
        return $kinds;
    }

    /**
     * Turns a list query's `kind` (one kind or several) into an IN clause. An empty list filters nothing.
     *
     * @param array $args Query args.
     * @return array
     */
    public static function where_args( array $args ): array {
        if ( ! array_key_exists( 'kind', $args ) ) {
            return $args;
        }
        $kinds = array_values( array_unique( array_filter( (array) $args['kind'], static fn( $kind ) => is_string( $kind ) && '' !== $kind ) ) );
        unset( $args['kind'] );
        if ( [] !== $kinds ) {
            $args['in_args']         = $args['in_args'] ?? [];
            $args['in_args']['kind'] = [
                'values'      => $kinds,
                'placeholder' => '%s',
            ];
        }
        return $args;
    }

    /**
     * Kinds whose whole order is one visit; lists show their bookings as one row.
     *
     * @return string[]
     */
    public static function grouped(): array {
        return array_keys( array_filter( self::registered(), fn( $definition ) => self::VISITS_ONE === $definition['visits'] ) );
    }
}
