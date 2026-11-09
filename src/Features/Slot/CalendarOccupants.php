<?php

namespace Bookster\Features\Slot;

use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Models\DTOs\BookedAppointmentDTO;
use Bookster\Services\AppointmentsService;
use Bookster\Services\CustomersService;

/**
 * Engine occupants for the Pro booking calendar block over a date range: the agent's
 * appointments (none for the site schedule) and the logged-in visitor's own.
 * TS counterpart: apps/blocks-pro/src/booking-calendar/fetchOccupants.ts.
 *
 * @parity none — WP-dependent glue (DB, current user).
 */
class CalendarOccupants {

    /**
     * @param int|null $agent_id   Null for the site schedule.
     * @param string   $start_iso  First date, 'Y-m-d'.
     * @param string   $end_iso    Last date, 'Y-m-d'.
     * @return array{byDate: array<string, array{agent_occupants: array, customer_occupants: array}>, customerIds: int[]}
     */
    public static function for_range( ?int $agent_id, string $start_iso, string $end_iso ): array {
        $customer_id = self::current_customer_id();

        $agent_rows    = $agent_id ? self::booked_rows( $start_iso, $end_iso, 'agent_id', 'assignment', $agent_id ) : [];
        $customer_rows = $customer_id ? self::booked_rows( $start_iso, $end_iso, 'customer_id', 'booking', $customer_id ) : [];

        $agent_by_date    = self::group_by_date( $agent_rows );
        $customer_by_date = self::group_by_date( $customer_rows );

        $by_date = [];
        foreach ( array_unique( array_merge( array_keys( $agent_by_date ), array_keys( $customer_by_date ) ) ) as $date ) {
            $by_date[ $date ] = PlacementRequestBuilder::occupants( $agent_by_date[ $date ] ?? [], $customer_by_date[ $date ] ?? [] );
        }

        return [
            'byDate'      => $by_date,
            'customerIds' => $customer_id ? [ $customer_id ] : [],
        ];
    }

    /**
     * @param array  $occupants for_range() result.
     * @param string $date      'Y-m-d'.
     * @return array{agent_occupants: array, customer_occupants: array}
     */
    public static function on( array $occupants, string $date ): array {
        return $occupants['byDate'][ $date ] ?? [
            'agent_occupants'    => [],
            'customer_occupants' => [],
        ];
    }

    /** @var array<int, int|null> Customer id per WP user, so a page with several ranges looks it up once. */
    private static $customer_ids = [];

    private static function current_customer_id(): ?int {
        $user_id = get_current_user_id();
        if ( 0 === $user_id ) {
            return null;
        }
        if ( ! array_key_exists( $user_id, self::$customer_ids ) ) {
            $customer                       = CustomersService::get_instance()->find_one_with_info( [ 'wp_user_id' => $user_id ] );
            self::$customer_ids[ $user_id ] = null === $customer ? null : (int) $customer->customer_id;
        }
        return self::$customer_ids[ $user_id ];
    }

    private static function booked_rows( string $start_iso, string $end_iso, string $column, string $alias, int $id ): array {
        $appointments = AppointmentsService::get_instance()->query_booked_appts_with_info(
            [
                'datetime_start' => [
                    'operator' => 'BETWEEN',
                    'min'      => "{$start_iso} 00:00:00",
                    'max'      => "{$end_iso} 23:59:59",
                ],
                'in_args'        => [
                    $column       => [
                        'values'      => [ $id ],
                        'placeholder' => '%d',
                        'alias'       => $alias,
                    ],
                    'book_status' => [
                        'values'      => [ BookStatusEnum::PENDING, BookStatusEnum::APPROVED ],
                        'placeholder' => '%s',
                        'alias'       => 'booking',
                    ],
                ],
            ],
            true
        );

        return array_map( static fn( BookedAppointmentDTO $appointment ) => $appointment->to_array(), $appointments );
    }

    private static function group_by_date( array $rows ): array {
        $by_date = [];
        foreach ( $rows as $row ) {
            $by_date[ substr( $row['datetime_start'], 0, 10 ) ][] = $row;
        }
        return $by_date;
    }
}
