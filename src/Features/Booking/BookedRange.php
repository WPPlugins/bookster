<?php
namespace Bookster\Features\Booking;

use Bookster\Features\Errors\InvalidArgumentException;

/**
 * The time range of a booked-appointments read: both ends `Y-m-d H:i:s`, forward, at most
 * 400 days, so one request can't page through a customer's or agent's whole history.
 *
 * @parity none — request validation and query args, no TS counterpart.
 */
class BookedRange {

    private const MAX_DAYS = 400;

    /**
     * @param mixed $payload Holds `datetime_min` and `datetime_max`.
     * @return array{0: string, 1: string}
     * @throws InvalidArgumentException On a missing or malformed end, a backward range or one over 400 days.
     */
    public static function require( $payload ): array {
        $min = is_array( $payload ) ? ( $payload['datetime_min'] ?? null ) : null;
        $max = is_array( $payload ) ? ( $payload['datetime_max'] ?? null ) : null;
        foreach ( [ $min, $max ] as $value ) {
            if ( ! is_string( $value ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value ) ) {
                throw new InvalidArgumentException( 'datetime_min and datetime_max must be Y-m-d H:i:s.' );
            }
        }
        $start = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $min );
        $end   = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $max );
        if ( ! $start || ! $end || $start->format( 'Y-m-d H:i:s' ) !== $min || $end->format( 'Y-m-d H:i:s' ) !== $max ) {
            throw new InvalidArgumentException( 'datetime_min and datetime_max must be Y-m-d H:i:s.' );
        }
        $span = $end->getTimestamp() - $start->getTimestamp();
        if ( $span < 0 || $span > self::MAX_DAYS * 86400 ) {
            throw new InvalidArgumentException( 'The range must run forward and span at most 400 days.' );
        }
        return [ $min, $max ];
    }

    /**
     * @param string $min 'Y-m-d H:i:s'.
     * @param string $max 'Y-m-d H:i:s'.
     * @return array Args for AppointmentsService::query_booked_appts_with_info().
     */
    public static function where( string $min, string $max ): array {
        return [
            'datetime_start' => [
                'operator' => 'BETWEEN',
                'min'      => $min,
                'max'      => $max,
            ],
        ];
    }
}
