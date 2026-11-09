<?php

namespace Bookster\Features\Slot;

use Bookster\Models\ServiceModel;

/**
 * How long a booking of this service holds its agent — no WP calls, no DB access.
 * PHP mirror of packages/booking/src/slot/serviceLength.ts; the TS semantics are the reference.
 *
 * Parity fixture: packages/booking/src/slot/__fixtures__/serviceLength.cases.json.
 */
class ServiceLength {

    const UNIT_SLOT = 'slot';
    const UNIT_DAY  = 'day';

    /**
     * Day services hold the whole date, without buffers. A slot service takes the selected
     * advanced row when Pro is on and the row exists; otherwise its default duration.
     *
     * @param array       $service              booking_unit, duration, buffer_before, buffer_after, advanced_duration.
     * @param string|null $advanced_duration_id
     * @param bool        $pro_on
     * @return array{unit: string, duration: int, buffer_before: int, buffer_after: int, advanced_duration_id: ?string}
     */
    public static function service_length( array $service, ?string $advanced_duration_id, bool $pro_on ): array {
        if ( self::UNIT_DAY === ( $service['booking_unit'] ?? null ) ) {
            return [
                'unit'                 => self::UNIT_DAY,
                'duration'             => PlacementCore::DAY_MINUTES,
                'buffer_before'        => 0,
                'buffer_after'         => 0,
                'advanced_duration_id' => null,
            ];
        }

        $row = self::selected_row( $service, $advanced_duration_id, $pro_on );

        return [
            'unit'                 => self::UNIT_SLOT,
            'duration'             => (int) ( null === $row ? $service['duration'] : $row['duration'] ),
            'buffer_before'        => (int) $service['buffer_before'],
            'buffer_after'         => (int) $service['buffer_after'],
            'advanced_duration_id' => null === $row ? null : (string) $row['id'],
        ];
    }

    /**
     * What a booking of this row pays now, by the same row rule as its length; null means the full amount.
     * A deposit of 0 is a deposit.
     *
     * @param array       $service              booking_unit, advanced_duration.
     * @param string|null $advanced_duration_id
     * @param bool        $pro_on
     */
    public static function service_deposit( array $service, ?string $advanced_duration_id, bool $pro_on ): ?string {
        $deposit = self::selected_row( $service, $advanced_duration_id, $pro_on )['deposit'] ?? null;
        return null === $deposit || '' === $deposit ? null : (string) $deposit;
    }

    private static function selected_row( array $service, ?string $advanced_duration_id, bool $pro_on ): ?array {
        if ( self::UNIT_DAY === ( $service['booking_unit'] ?? null ) || ! $pro_on || null === $advanced_duration_id || '' === $advanced_duration_id ) {
            return null;
        }
        foreach ( $service['advanced_duration'] ?? [] as $candidate ) {
            if ( ( $candidate['id'] ?? null ) === $advanced_duration_id ) {
                return $candidate;
            }
        }
        return null;
    }

    /**
     * The length for a stored service, plus the advanced row it used (its price and deposit apply).
     *
     * @param ServiceModel $service
     * @param mixed        $advanced_duration_id Selected advanced row, if any.
     * @param bool         $pro_on
     * @return array{length: array, row: ?array, deposit: ?string}
     */
    public static function for_service( ServiceModel $service, $advanced_duration_id, bool $pro_on ): array {
        $rows   = is_array( $service->advanced_duration ) ? $service->advanced_duration : [];
        $input  = [
            'booking_unit'      => $service->booking_unit ?? self::UNIT_SLOT,
            'duration'          => (int) $service->duration,
            'buffer_before'     => (int) $service->buffer_before,
            'buffer_after'      => (int) $service->buffer_after,
            'advanced_duration' => $rows,
        ];
        $id     = is_string( $advanced_duration_id ) && '' !== $advanced_duration_id ? $advanced_duration_id : null;
        $length = self::service_length( $input, $id, $pro_on );

        $row = null;
        foreach ( $rows as $candidate ) {
            if ( null !== $length['advanced_duration_id'] && ( $candidate['id'] ?? null ) === $length['advanced_duration_id'] ) {
                $row = $candidate;
                break;
            }
        }
        return [
            'length'  => $length,
            'row'     => $row,
            'deposit' => self::service_deposit( $input, $id, $pro_on ),
        ];
    }
}
