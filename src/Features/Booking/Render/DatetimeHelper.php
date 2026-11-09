<?php
namespace Bookster\Features\Booking\Render;

/**
 * Helper for render Datetime.
 * Same as @bookster/day.
 */
class DatetimeHelper {
    /**
     * @param \DateTimeImmutable|string $date
     * @param string|false              $format
     * @return string
     */
    public static function format_date( $date, $format = false ) {
        if ( ! $date instanceof \DateTimeImmutable ) {
            $date = new \DateTimeImmutable( $date, wp_timezone() );
        }
        if ( $format === false ) {
            $format = get_option( 'date_format', 'F j, Y' );
        }
        return $date->format( $format );
    }
}
