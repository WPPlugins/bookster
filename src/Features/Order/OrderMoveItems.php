<?php
namespace Bookster\Features\Order;

use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Errors\InvalidArgumentException;

/**
 * Items of a whole-order move: which appointments move, to which start and agent — no WP calls,
 * no DB access.
 *
 * @parity none — server-only write rule.
 */
class OrderMoveItems {

    /** Keys an item may send. */
    public const ITEM_KEYS = [ 'appointment_id', 'datetime_start', 'agent_id', 'replaces_agent_id' ];

    /**
     * @param mixed $items
     * @return array<int, array{appointment_id: int, datetime_start: string, agent_id: int|null, replaces_agent_id: int|null}>
     * @throws InvalidArgumentException On an empty, oversized or malformed list, or a repeated appointment.
     */
    public static function parse( $items ): array {
        if ( ! is_array( $items ) || empty( $items ) || array_values( $items ) !== $items ) {
            throw new InvalidArgumentException( 'items must be a non-empty list.' );
        }
        if ( count( $items ) > SeriesItems::MAX_ITEMS ) {
            throw new InvalidArgumentException( 'A move holds at most ' . SeriesItems::MAX_ITEMS . ' appointments.' );
        }

        $parsed = [];
        foreach ( $items as $index => $item ) {
            if ( ! is_array( $item ) ) {
                throw new InvalidArgumentException( "items.$index must be an object." );
            }
            $unknown = array_diff( array_keys( $item ), self::ITEM_KEYS );
            if ( ! empty( $unknown ) ) {
                throw new InvalidArgumentException( "Invalid move item field: items.$index." . reset( $unknown ) );
            }
            if ( ! is_numeric( $item['appointment_id'] ?? null ) || (int) $item['appointment_id'] <= 0 ) {
                throw new InvalidArgumentException( "items.$index.appointment_id is required." );
            }
            if ( ! is_string( $item['datetime_start'] ?? null ) || '' === $item['datetime_start'] ) {
                throw new InvalidArgumentException( "items.$index.datetime_start is required." );
            }
            foreach ( [ 'agent_id', 'replaces_agent_id' ] as $key ) {
                if ( isset( $item[ $key ] ) && ( ! is_numeric( $item[ $key ] ) || (int) $item[ $key ] <= 0 ) ) {
                    throw new InvalidArgumentException( "items.$index.$key must be a positive id." );
                }
            }
            if ( isset( $item['replaces_agent_id'] ) && ! isset( $item['agent_id'] ) ) {
                throw new InvalidArgumentException( "items.$index.replaces_agent_id needs agent_id." );
            }

            $appointment_id = (int) $item['appointment_id'];
            if ( isset( $parsed[ $appointment_id ] ) ) {
                throw new InvalidArgumentException( "items.$index repeats appointment #$appointment_id." );
            }
            $parsed[ $appointment_id ] = [
                'appointment_id'    => $appointment_id,
                'datetime_start'    => $item['datetime_start'],
                'agent_id'          => isset( $item['agent_id'] ) ? (int) $item['agent_id'] : null,
                'replaces_agent_id' => isset( $item['replaces_agent_id'] ) ? (int) $item['replaces_agent_id'] : null,
            ];
        }//end foreach

        return array_values( $parsed );
    }

    /**
     * Only appointments the order still holds may move, since a canceled booking no longer holds its
     * slot, and only upcoming ones unless the caller may correct history.
     *
     * @param array  $appointment appointment_id, utc_datetime_start, bookings (order_id, book_status).
     * @param int    $order_id
     * @param string $now_utc     'Y-m-d H:i:s' UTC.
     * @param bool   $started_ok  A manager may correct a past one.
     * @return string|null Why it may not move, or null.
     */
    public static function ineligible_reason( array $appointment, int $order_id, string $now_utc, bool $started_ok = false ): ?string {
        $id     = (int) $appointment['appointment_id'];
        $active = array_filter(
            $appointment['bookings'],
            static fn( $booking ) => (int) ( $booking['order_id'] ?? 0 ) === $order_id
                && in_array( $booking['book_status'], [ BookStatusEnum::PENDING, BookStatusEnum::APPROVED ], true )
        );
        if ( empty( $active ) ) {
            return "Appointment #$id is not an active appointment of order #$order_id.";
        }
        // Same-format datetimes compare as strings.
        if ( ! $started_ok && $appointment['utc_datetime_start'] <= $now_utc ) {
            return "Appointment #$id has already started.";
        }
        return null;
    }

    /**
     * @param array[] $appointments ineligible_reason() input, in item order.
     * @param int     $order_id
     * @param string  $now_utc      'Y-m-d H:i:s' UTC.
     * @param bool    $started_ok   A manager may correct a past one.
     * @throws InvalidArgumentException Naming the first appointment that may not move.
     */
    public static function reject_ineligible( array $appointments, int $order_id, string $now_utc, bool $started_ok = false ): void {
        foreach ( $appointments as $appointment ) {
            $reason = self::ineligible_reason( $appointment, $order_id, $now_utc, $started_ok );
            if ( null !== $reason ) {
                throw new InvalidArgumentException( $reason );
            }
        }
    }

    /**
     * Every agent the move touches — where the appointments are and where they go — for AgentLock.
     *
     * @param array   $items         parse() result.
     * @param int[][] $old_agent_ids appointment_id => current agent_ids.
     * @return int[]
     */
    public static function agent_ids( array $items, array $old_agent_ids ): array {
        $inputs = [];
        foreach ( $items as $item ) {
            $inputs[] = [ 'agent_ids' => $old_agent_ids[ $item['appointment_id'] ] ?? [] ];
            if ( null !== $item['agent_id'] ) {
                $inputs[] = [ 'agent_ids' => [ $item['agent_id'] ] ];
            }
        }
        return SeriesItems::agent_ids( $inputs );
    }
}
