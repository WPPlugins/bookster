<?php
namespace Bookster\Models\Database;

use Bookster\Features\Errors\InvalidArgumentException;

/**
 * The QueryBuilder where-argument shape a REST client may send — no WP calls, no DB access.
 *
 * QueryBuilder also reads `sanitize_callback`, `key`, `key_b`, `joint` and `raw`, which put
 * callables and SQL fragments into the query. Those are for server code only.
 */
class WhereArgs {

    const OPERATORS = [ '=', '<>', '!=', '>', '>=', '<', '<=', 'LIKE', 'NOT LIKE', 'BETWEEN', 'NOT BETWEEN', 'IN', 'NOT IN', 'IS', 'IS NOT' ];

    const PLACEHOLDERS = [ '%s', '%d', '%f' ];

    /** Keys of an array where value a client may set. */
    const VALUE_KEYS = [ 'value', 'operator', 'min', 'max', 'force_string' ];

    /**
     * @param array $args Request where args.
     * @return array The same args, with paging and order normalized.
     * @throws InvalidArgumentException On any key, option or value outside the client shape.
     */
    public static function from_request( array $args ): array {
        $clean = [];
        foreach ( $args as $key => $value ) {
            switch ( $key ) {
                case 'limit':
                case 'offset':
                    if ( null !== $value ) {
                        $clean[ $key ] = self::non_negative_int( $key, $value );
                    }
                    break;
                case 'keywords':
                    $clean[ $key ] = self::scalar( $key, $value );
                    break;
                case 'keywords_separator':
                    if ( ! is_string( $value ) || '' === $value || strlen( $value ) > 3 ) {
                        throw new InvalidArgumentException( 'Invalid keywords_separator.' );
                    }
                    $clean[ $key ] = $value;
                    break;
                case 'order_by':
                    $clean[ $key ] = self::identifier( 'order_by', $value, true );
                    break;
                case 'order':
                    $order = is_string( $value ) ? strtoupper( trim( $value ) ) : '';
                    if ( 'ASC' !== $order && 'DESC' !== $order ) {
                        throw new InvalidArgumentException( 'Invalid order.' );
                    }
                    $clean[ $key ] = $order;
                    break;
                case 'in_args':
                    $clean[ $key ] = self::in_args( $value );
                    break;
                default:
                    $clean[ self::identifier( 'where key', $key, true ) ] = self::where_value( (string) $key, $value );
            }//end switch
        }//end foreach
        return $clean;
    }

    /**
     * @param mixed $name
     * @param bool  $allow_alias Accept `alias.column`.
     * @return bool
     */
    public static function is_identifier( $name, bool $allow_alias ): bool {
        $part = '[A-Za-z_][A-Za-z0-9_]*';
        return is_string( $name ) && 'raw' !== $name
            && 1 === preg_match( $allow_alias ? "/^$part(\\.$part)?$/" : "/^$part$/", $name );
    }

    /**
     * @param mixed $value
     * @return array
     */
    private static function in_args( $value ): array {
        if ( ! is_array( $value ) ) {
            throw new InvalidArgumentException( 'Invalid in_args.' );
        }
        $clean = [];
        foreach ( $value as $column => $in_arg ) {
            self::identifier( 'in_args column', $column, false );
            if ( ! is_array( $in_arg ) || empty( $in_arg['values'] ) || ! is_array( $in_arg['values'] )
                || ! in_array( $in_arg['placeholder'] ?? null, self::PLACEHOLDERS, true ) ) {
                throw new InvalidArgumentException( 'Invalid in_args.' . $column . '.' );
            }
            $entry = [
                'values'      => array_map(
                    function ( $item ) use ( $column ) {
                        return self::scalar( 'in_args.' . $column, $item );
                    },
                    array_values( $in_arg['values'] )
                ),
                'placeholder' => $in_arg['placeholder'],
            ];
            if ( isset( $in_arg['alias'] ) ) {
                $entry['alias'] = self::identifier( 'in_args alias', $in_arg['alias'], false );
            }
            $clean[ $column ] = $entry;
        }
        return $clean;
    }

    /**
     * @param string $key
     * @param mixed  $value
     * @return mixed
     */
    private static function where_value( string $key, $value ) {
        if ( ! is_array( $value ) ) {
            return self::scalar( $key, $value );
        }
        $unknown = array_diff( array_keys( $value ), self::VALUE_KEYS );
        if ( $unknown ) {
            throw new InvalidArgumentException( 'Unsupported option "' . implode( '", "', $unknown ) . '" for ' . $key . '.' );
        }
        if ( isset( $value['operator'] ) ) {
            $operator = is_string( $value['operator'] ) ? strtoupper( trim( $value['operator'] ) ) : '';
            if ( ! in_array( $operator, self::OPERATORS, true ) ) {
                throw new InvalidArgumentException( 'Invalid operator for ' . $key . '.' );
            }
            $value['operator'] = $operator;
        }
        foreach ( [ 'value', 'min', 'max' ] as $part ) {
            if ( ! array_key_exists( $part, $value ) ) {
                continue;
            }
            $value[ $part ] = is_array( $value[ $part ] )
                ? array_map(
                    function ( $item ) use ( $key ) {
                        return self::scalar( $key, $item );
                    },
                    array_values( $value[ $part ] )
                )
                : self::scalar( $key, $value[ $part ] );
        }
        if ( array_key_exists( 'force_string', $value ) ) {
            $value['force_string'] = (bool) $value['force_string'];
        }
        return $value;
    }

    /**
     * @param string $what
     * @param mixed  $name
     * @param bool   $allow_alias
     * @return string
     */
    private static function identifier( string $what, $name, bool $allow_alias ): string {
        if ( ! self::is_identifier( $name, $allow_alias ) ) {
            throw new InvalidArgumentException( 'Invalid ' . $what . '.' );
        }
        return $name;
    }

    /**
     * @param string $key
     * @param mixed  $value
     * @return string|int|float|bool|null
     */
    private static function scalar( string $key, $value ) {
        if ( null !== $value && ! is_scalar( $value ) ) {
            throw new InvalidArgumentException( 'Invalid value for ' . $key . '.' );
        }
        return $value;
    }

    /**
     * @param string $key
     * @param mixed  $value
     * @return int
     */
    private static function non_negative_int( string $key, $value ): int {
        if ( ! is_numeric( $value ) || (int) $value < 0 ) {
            throw new InvalidArgumentException( 'Invalid ' . $key . '.' );
        }
        return (int) $value;
    }
}
