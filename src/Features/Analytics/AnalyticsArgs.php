<?php
namespace Bookster\Features\Analytics;

use Bookster\Features\Errors\InvalidArgumentException;

/**
 * Checks the JSON bodies of the analytics routes before they reach SQL or a transient key.
 */
final class AnalyticsArgs {

    public const INTERVAL_STEPS = [ 'day', 'hour' ];

    /** The dashboard's range picker; each has its own cached report. */
    public const INTERVAL_RANGES = [ 'day', 'week', 'month' ];

    /**
     * @param mixed $args `filter`, `intervalStep`, `intervalRange`, `saveTransient`.
     * @return array{filter: array, intervalStep: string, intervalRange: string|null, saveTransient: bool}
     *               `intervalRange` is null when it is not one of INTERVAL_RANGES: the report is then not cached.
     * @throws InvalidArgumentException On a malformed filter or step.
     */
    public static function performance( $args ): array {
        $args = self::object( $args, 'Request body' );
        if ( ! in_array( $args['intervalStep'] ?? null, self::INTERVAL_STEPS, true ) ) {
            throw new InvalidArgumentException( 'intervalStep must be day or hour.' );
        }
        $range = $args['intervalRange'] ?? null;
        return [
            'filter'        => self::filter( $args['filter'] ?? null ),
            'intervalStep'  => $args['intervalStep'],
            'intervalRange' => in_array( $range, self::INTERVAL_RANGES, true ) ? $range : null,
            'saveTransient' => true === ( $args['saveTransient'] ?? false ),
        ];
    }

    /**
     * @param mixed $args `filter`, `saveTransient`.
     * @return array{filter: array, saveTransient: bool}
     * @throws InvalidArgumentException On a malformed filter.
     */
    public static function leaderboard( $args ): array {
        $args = self::object( $args, 'Request body' );
        return [
            'filter'        => self::filter( $args['filter'] ?? null ),
            'saveTransient' => true === ( $args['saveTransient'] ?? false ),
        ];
    }

    /**
     * @param mixed $args `performance`, and `serviceLeaderboard` and `agentLeaderboard` unless $with_leaderboards is false.
     * @param bool  $with_leaderboards
     * @return array
     * @throws InvalidArgumentException On a malformed part.
     */
    public static function overview( $args, bool $with_leaderboards = true ): array {
        $args   = self::object( $args, 'Request body' );
        $result = [ 'performance' => self::performance( $args['performance'] ?? null ) ];
        if ( $with_leaderboards ) {
            $result['serviceLeaderboard'] = self::leaderboard( $args['serviceLeaderboard'] ?? null );
            $result['agentLeaderboard']   = self::leaderboard( $args['agentLeaderboard'] ?? null );
        }
        return $result;
    }

    /**
     * @param mixed $filter
     * @return array{currentRange: string[], previousRange: string[]}
     * @throws InvalidArgumentException When a range is not two `Y-m-d H:i:s` values.
     */
    private static function filter( $filter ): array {
        $filter = self::object( $filter, 'filter' );
        return [
            'currentRange'  => self::range( $filter['currentRange'] ?? null, 'currentRange' ),
            'previousRange' => self::range( $filter['previousRange'] ?? null, 'previousRange' ),
        ];
    }

    /**
     * @param mixed  $range
     * @param string $name
     * @return string[]
     * @throws InvalidArgumentException When the range is not two `Y-m-d H:i:s` values.
     */
    private static function range( $range, string $name ): array {
        if ( ! is_array( $range ) || array_keys( $range ) !== [ 0, 1 ] || ! self::is_datetime( $range[0] ) || ! self::is_datetime( $range[1] ) ) {
            throw new InvalidArgumentException( esc_html( "$name must be two YYYY-MM-DD HH:MM:SS values." ) );
        }
        if ( $range[0] > $range[1] ) {
            throw new InvalidArgumentException( esc_html( "$name must start before it ends." ) );
        }
        return $range;
    }

    /**
     * @param mixed $value
     * @return bool
     */
    private static function is_datetime( $value ): bool {
        if ( ! is_string( $value ) ) {
            return false;
        }
        $parsed = \DateTime::createFromFormat( '!Y-m-d H:i:s', $value );
        return $parsed && $parsed->format( 'Y-m-d H:i:s' ) === $value;
    }

    /**
     * @param mixed  $value
     * @param string $name
     * @return array
     * @throws InvalidArgumentException When the value is not a JSON object.
     */
    private static function object( $value, string $name ): array {
        if ( ! is_array( $value ) ) {
            throw new InvalidArgumentException( esc_html( "$name must be a JSON object." ) );
        }
        return $value;
    }
}
