<?php
namespace Bookster\Features\Transfer;

/**
 * Small row helpers shared by transfer sections.
 */
class Rows {

    /**
     * Read only the given properties of a model, skipping nulls.
     * Avoids `to_array()`, which also resolves every alias (gallery URLs, thumbnails).
     *
     * @param  object   $model
     * @param  string[] $keys
     * @return array
     */
    public static function read( $model, array $keys ): array {
        $result = [];
        foreach ( $keys as $key ) {
            $value = $model->$key;
            if ( null !== $value ) {
                $result[ $key ] = $value;
            }
        }
        return $result;
    }

    /**
     * @param  mixed $ids
     * @return int[]
     */
    public static function int_list( $ids ): array {
        return is_array( $ids ) ? array_values( array_map( 'intval', $ids ) ) : [];
    }

    /**
     * Full-size URL of an attachment, for re-upload on the target site.
     *
     * @param  int|null $attachment_id
     * @return string Empty when there is no attachment.
     */
    public static function attachment_url( $attachment_id ): string {
        if ( empty( $attachment_id ) ) {
            return '';
        }
        return (string) wp_get_attachment_url( (int) $attachment_id );
    }

    /**
     * Full-size URLs of a gallery, skipping deleted attachments.
     *
     * @param  mixed $attachment_ids
     * @return string[]
     */
    public static function attachment_urls( $attachment_ids ): array {
        return array_values( array_filter( array_map( [ self::class, 'attachment_url' ], self::int_list( $attachment_ids ) ) ) );
    }

    /**
     * Uploads for ImageUploadTask: target column => the row's URL, or URL list for a gallery.
     *
     * @param  array                $row
     * @param  array<string,string> $url_columns Row key => column, e.g. `transient_cover_url` => `cover_id`.
     * @return array<string, string|string[]>
     */
    public static function image_uploads( array $row, array $url_columns ): array {
        $uploads = [];
        foreach ( $url_columns as $key => $column ) {
            if ( ! empty( $row[ $key ] ) ) {
                $uploads[ $column ] = $row[ $key ];
            }
        }
        return $uploads;
    }

    /**
     * @param  mixed $url
     * @return bool True for an absolute http(s) link.
     */
    public static function is_http_url( $url ): bool {
        return is_string( $url ) && false !== filter_var( $url, FILTER_VALIDATE_URL ) && 1 === preg_match( '#^https?://#i', $url );
    }

    /**
     * Error message when an optional `transient_*_url` field is set but not a link.
     *
     * @param  array  $row
     * @param  string $key
     * @return string[]
     */
    public static function validate_url_field( array $row, string $key ): array {
        if ( empty( $row[ $key ] ) || self::is_http_url( $row[ $key ] ) ) {
            return [];
        }
        return [ "$key must be an http or https link." ];
    }

    /**
     * Error message when an optional `transient_gallery_urls` field is set but is not a list of links.
     *
     * @param  array  $row
     * @param  string $key
     * @return string[]
     */
    public static function validate_url_list_field( array $row, string $key ): array {
        if ( empty( $row[ $key ] ) ) {
            return [];
        }
        if ( ! is_array( $row[ $key ] ) || count( array_filter( $row[ $key ], [ self::class, 'is_http_url' ] ) ) !== count( $row[ $key ] ) ) {
            return [ "$key must be a list of http or https links." ];
        }
        return [];
    }

    /**
     * Errors in a schedule field, checked against what the slot engine reads (ScheduleResolver, DaySchedule).
     * An empty value is fine: the engine skips it.
     *
     * @param  mixed  $value
     * @param  string $key   Field name, for the message.
     * @param  string $kind  `weekly`: seven weekdays (a service). `schedule`: { weekly, weeklyPatternEnabled,
     *                       weeklyPattern } (an agent, a location). `dayoff`: year => day => day off.
     * @return string[]
     */
    public static function schedule_errors( $value, string $key, string $kind ): array {
        if ( empty( $value ) ) {
            return [];
        }
        if ( 'weekly' === $kind ) {
            return self::weekly_valid( $value ) ? [] : [ "$key must hold seven weekdays, each with working and periods." ];
        }
        if ( 'dayoff' === $kind ) {
            return self::dayoff_valid( $value ) ? [] : [ "$key must map years to days, each a day off or its periods." ];
        }

        if ( ! is_array( $value ) || ! self::weekly_valid( $value['weekly'] ?? null ) ) {
            return [ "$key.weekly must hold seven weekdays, each with working and periods." ];
        }
        if ( empty( $value['weeklyPatternEnabled'] ) ) {
            return [];
        }
        $pattern  = $value['weeklyPattern'] ?? null;
        $start_on = is_array( $pattern ) ? ( $pattern['startOn'] ?? null ) : null;
        $weeks    = is_array( $pattern ) ? ( $pattern['patternSchedule'] ?? null ) : null;
        $valid    = is_string( $start_on ) && 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $start_on, $date )
            && checkdate( (int) $date[2], (int) $date[3], (int) $date[1] )
            && is_array( $weeks ) && ! empty( $weeks ) && array_values( $weeks ) === $weeks;
        foreach ( $valid ? $weeks : [] as $week ) {
            $valid = $valid && self::weekly_valid( $week );
        }
        return $valid ? [] : [ "$key.weeklyPattern needs a startOn date (YYYY-MM-DD) and a list of weeks." ];
    }

    /**
     * @param mixed $weekly Index 0 (Sunday) to 6.
     */
    private static function weekly_valid( $weekly ): bool {
        if ( ! is_array( $weekly ) || array_keys( $weekly ) !== range( 0, 6 ) ) {
            return false;
        }
        foreach ( $weekly as $day ) {
            if ( ! is_array( $day ) || ! is_bool( $day['working'] ?? null ) ) {
                return false;
            }
            if ( ( $day['working'] || isset( $day['periods'] ) ) && ! self::periods_valid( $day['periods'] ?? null ) ) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param mixed $dayoff
     */
    private static function dayoff_valid( $dayoff ): bool {
        if ( ! is_array( $dayoff ) ) {
            return false;
        }
        foreach ( $dayoff as $days ) {
            if ( ! is_array( $days ) ) {
                return false;
            }
            foreach ( $days as $day ) {
                if ( null === $day || is_bool( $day ) ) {
                    continue;
                }
                if ( ! is_array( $day ) || ! is_bool( $day['isDayOff'] ?? null ) || ! is_string( $day['name'] ?? null ) ) {
                    return false;
                }
                if ( isset( $day['periods'] ) && ! self::periods_valid( $day['periods'] ) ) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * @param mixed $periods
     */
    private static function periods_valid( $periods ): bool {
        if ( ! is_array( $periods ) ) {
            return false;
        }
        foreach ( $periods as $period ) {
            foreach ( [ 'start', 'end' ] as $edge ) {
                $minute = is_array( $period ) && is_array( $period[ $edge ] ?? null ) ? ( $period[ $edge ]['absMinute'] ?? null ) : null;
                if ( ! is_int( $minute ) || $minute < 0 || $minute > 1440 ) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * Label of a row in result messages: its name, or its position.
     *
     * @param  mixed  $row
     * @param  string $kind     e.g. "Service".
     * @param  int    $index    Zero-based position.
     * @param  string $name_key
     * @return string
     */
    public static function label( $row, string $kind, int $index, string $name_key = 'name' ): string {
        if ( is_array( $row ) && ! empty( $row[ $name_key ] ) && is_string( $row[ $name_key ] ) ) {
            return sprintf( '%s "%s"', $kind, $row[ $name_key ] );
        }
        return sprintf( '%s #%d', $kind, $index + 1 );
    }
}
