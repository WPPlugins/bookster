<?php

namespace Bookster\Features\Slot;

use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Utils\RandomUtils;

/**
 * A service's `advanced_duration` rows are the truth for its price and duration: every service has at
 * least one row, every row has its own id, and the `price` / `duration` columns copy row 1. Free edits
 * row 1 only and leaves the others stored, so turning Pro on or off converts nothing.
 *
 * A day service holds the whole date, so its row 1 keeps the slot length it returns to.
 *
 * @parity none
 */
class ServiceRows {

    /** Only these fields can change a service's rows. */
    private const ROW_FIELDS = [ 'price', 'duration', 'advanced_duration', 'booking_unit' ];

    /**
     * The save payload with its rows and columns in agreement.
     *
     * With Pro off a payload's rows are ignored: `ProFeatures::require_for_service_save()` has already
     * refused any that differ from the stored ones, so only its price and duration can be news.
     *
     * @param array      $data    Service save payload.
     * @param array|null $current Stored price, duration, booking_unit, advanced_duration; null on create.
     * @param bool       $pro_on
     * @throws InvalidArgumentException On a sent deposit that is not a number from 0 to the row's price.
     */
    public static function for_save( array $data, ?array $current, bool $pro_on ): array {
        if ( null !== $current && empty( array_intersect_key( $data, array_flip( self::ROW_FIELDS ) ) ) ) {
            return $data;
        }

        $price    = $data['price'] ?? $current['price'] ?? 0;
        $duration = $data['duration'] ?? $current['duration'] ?? 60;
        $is_day   = ServiceLength::UNIT_DAY === ( $data['booking_unit'] ?? $current['booking_unit'] ?? ServiceLength::UNIT_SLOT );

        $sent = $pro_on && is_array( $data['advanced_duration'] ?? null ) ? self::repair( $data['advanced_duration'], $price, $duration ) : [];
        if ( ! empty( $sent ) ) {
            self::require_valid_deposits( $sent );
            $rows = $sent;
        } else {
            $stored = is_array( $current['advanced_duration'] ?? null ) ? $current['advanced_duration'] : [];
            $rows   = self::repair( $stored, $price, $duration );
            // Pro sending no rows on purpose, e.g. an import whose file has none: row 1 keeps only its id.
            if ( $pro_on && array_key_exists( 'advanced_duration', $data ) && ! empty( $rows ) ) {
                $rows = self::repair(
                    [
                        [
                            'id'       => $rows[0]['id'],
                            'duration' => $is_day ? $rows[0]['duration'] : $duration,
                        ],
                    ],
                    $price,
                    $duration
                );
            }
            if ( empty( $rows ) ) {
                $rows = self::repair( [ [] ], $price, $duration );
            }
            $rows[0]['price'] = self::price_text( $price );
            if ( ! $is_day ) {
                $rows[0]['duration'] = (int) $duration;
            }
            // This save can't show a deposit field, so a price below the stored deposit must not refuse it.
            if ( isset( $rows[0]['deposit'] ) && (float) $rows[0]['deposit'] > (float) $rows[0]['price'] ) {
                unset( $rows[0]['deposit'] );
            }
        }//end if

        $data['advanced_duration'] = $rows;
        $data['price']             = $rows[0]['price'];
        if ( ! $is_day ) {
            $data['duration'] = $rows[0]['duration'];
        }
        return $data;
    }

    /**
     * A stored service brought to the same shape, for the upgrade. When row 1 and the columns disagree,
     * customers keep the price they pay today: with Pro on the form books row 1, with Pro off the columns.
     *
     * @param array  $rows     Stored rows.
     * @param mixed  $price    Stored price column.
     * @param mixed  $duration Stored duration column.
     * @param string $unit     Stored booking unit.
     * @param bool   $pro_on
     * @return array{rows: array, price: string, duration: int, disagreed: bool}
     */
    public static function for_upgrade( array $rows, $price, $duration, string $unit, bool $pro_on ): array {
        $rows   = self::repair( $rows, $price, $duration );
        $is_day = ServiceLength::UNIT_DAY === $unit;
        if ( empty( $rows ) ) {
            $rows = self::repair( [ [] ], $price, $duration );
        }

        $disagreed = abs( (float) $rows[0]['price'] - (float) $price ) >= 0.005
            || ( ! $is_day && (int) $rows[0]['duration'] !== (int) $duration );
        if ( $pro_on ) {
            $price = $rows[0]['price'];
            if ( ! $is_day ) {
                $duration = $rows[0]['duration'];
            }
        } else {
            $rows[0]['price'] = self::price_text( $price );
            if ( ! $is_day ) {
                $rows[0]['duration'] = (int) $duration;
            }
        }

        return [
            'rows'      => $rows,
            'price'     => self::price_text( $price ),
            'duration'  => (int) $duration,
            'disagreed' => $disagreed,
        ];
    }

    /**
     * Every row with its own id and the fields a row needs. Rows that were not arrays are dropped.
     *
     * @param array $rows
     * @param mixed $price    For a row with no price.
     * @param mixed $duration For a row with no duration.
     */
    private static function repair( array $rows, $price, $duration ): array {
        $seen     = [];
        $repaired = [];
        foreach ( $rows as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }
            $id = $row['id'] ?? '';
            if ( ! is_string( $id ) || '' === $id || isset( $seen[ $id ] ) ) {
                $id = RandomUtils::gen_unique_id();
            }
            $seen[ $id ] = true;

            $row['id']       = $id;
            $row['label']    = $row['label'] ?? '';
            $row['duration'] = (int) ( $row['duration'] ?? $duration );
            $row['price']    = self::price_text( $row['price'] ?? $price );
            if ( ! isset( $row['deposit'] ) || '' === $row['deposit'] ) {
                unset( $row['deposit'] );
            }
            $repaired[] = $row;
        }
        return $repaired;
    }

    /**
     * A string keeps the site's decimals; a number from PHP gets the rows' format.
     *
     * @param mixed $price
     */
    private static function price_text( $price ): string {
        return is_string( $price ) ? $price : number_format( (float) $price, 2, '.', '' );
    }

    private static function require_valid_deposits( array $rows ): void {
        foreach ( $rows as $row ) {
            if ( ! isset( $row['deposit'] ) ) {
                continue;
            }
            if ( ! is_numeric( $row['deposit'] ) || (float) $row['deposit'] < 0 || (float) $row['deposit'] > (float) $row['price'] ) {
                throw new InvalidArgumentException( esc_html__( 'Deposit must be less than or equal to price', 'bookster' ) );
            }
        }
    }
}
