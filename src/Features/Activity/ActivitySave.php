<?php
namespace Bookster\Features\Activity;

use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Enums\PaymentStatusEnum;
use Bookster\Features\Notice\TriggerCatalog;
use Bookster\Features\Utils\Decimal;

/**
 * One save's root triggers as one activity row per appointment — no WP calls, no DB access.
 *
 * A row's `detail`: `events` (its root triggers), `group` (the appointment had more than one booking),
 * `bookings` by booking id (`ref`, `customer_id`, `order_id`, and what changed: `created`, `deleted`,
 * `status`, `payment` + `paid`, `fields`), and for the appointment `move` (`from`, `to` site times;
 * `agents_from`, `agents_to`) and `fields`. Fields are column names; note columns are never listed.
 *
 * A payment or refund is a row of its own per appointment: `money` (paid | refunded), `gateway` (none for
 * a manual one or money given back outside Bookster) and each booking's `amount`. A save in the same
 * request leaves out those bookings' payment change, which the money row already says.
 *
 * @parity none — server-only rule.
 */
class ActivitySave {

    /** Money triggers and the `money` their rows show. */
    public const MONEY = [
        TriggerCatalog::PAYMENT_RECEIVED => 'paid',
        TriggerCatalog::REFUND_ISSUED    => 'refunded',
    ];

    /** Booking columns shown as a field edit; the rest are a status, payment or move, or never shown (notes). */
    public const BOOKING_FIELDS = [ 'seats', 'total_amount', 'customer_id', 'booking_details', 'guest_info' ];

    /** Appointment columns shown as a field edit. */
    public const APPOINTMENT_FIELDS = [ 'service_id', 'location_id' ];

    /** A row's `event`: the first of these among its root triggers' actions. */
    private const ACTION_RANK = [ 'created', 'deleted', 'approved', 'canceled', 'moved', 'updated' ];

    /**
     * @param array[] $roots  Root triggers of one actor's save (TriggerService::emit()): trigger, booking_ids, before, gone.
     * @param array   $state  `bookings` by id: appointment_id, order_id, customer_id, ref, book_status, payment_status,
     *                        paid_amount, as after the save; `appointments` by id: datetime_start, agent_ids, booking_count.
     *                        A deleted booking is read from the root's `gone`, already in `bookings` the same way.
     *                        `money`: ids of the bookings a payment or refund of the request reached, as keys.
     * @return array[] subject_id (appointment), event, detail — saves in first-root order, then money rows.
     */
    public static function rows_of( array $roots, array $state ): array {
        $rows  = [];
        $money = [];
        foreach ( $roots as $root ) {
            if ( isset( self::MONEY[ $root['trigger'] ] ) ) {
                $money = array_merge( $money, self::money_rows( $root, $state ) );
                continue;
            }
            $action = TriggerCatalog::action_of( (string) $root['trigger'] );
            foreach ( (array) ( $root['booking_ids'] ?? [] ) as $booking_id ) {
                $booking_id = (int) $booking_id;
                $booking    = $state['bookings'][ $booking_id ] ?? null;
                if ( null === $booking ) {
                    continue;
                }
                $appt_id = (int) $booking['appointment_id'];
                $appt    = $state['appointments'][ $appt_id ] ?? null;
                if ( null === $appt ) {
                    continue;
                }
                if ( ! isset( $rows[ $appt_id ] ) ) {
                    $rows[ $appt_id ] = [
                        'events'   => [],
                        'group'    => (int) ( $appt['booking_count'] ?? 1 ) > 1,
                        'bookings' => [],
                    ];
                }
                $row = &$rows[ $appt_id ];
                if ( ! in_array( $root['trigger'], $row['events'], true ) ) {
                    $row['events'][] = (string) $root['trigger'];
                }
                if ( ! isset( $row['bookings'][ $booking_id ] ) ) {
                    $row['bookings'][ $booking_id ] = [
                        'ref'         => (string) ( $booking['ref'] ?? '' ),
                        'customer_id' => isset( $booking['customer_id'] ) ? (int) $booking['customer_id'] : null,
                        'order_id'    => isset( $booking['order_id'] ) ? (int) $booking['order_id'] : null,
                    ];
                    if ( ! empty( $booking['order_ref'] ) ) {
                        $row['bookings'][ $booking_id ]['order_ref'] = (string) $booking['order_ref'];
                    }
                }
                $entry = &$row['bookings'][ $booking_id ];
                if ( 'created' === $action || 'deleted' === $action ) {
                    $entry[ $action ] = true;
                } elseif ( 'approved' === $action || 'canceled' === $action ) {
                    $entry['status'] = $action;
                }
                $before = (array) ( $root['before'][ $booking_id ] ?? [] );
                if ( isset( $state['money'][ $booking_id ] ) ) {
                    unset( $before['payment_status'], $before['paid_amount'] );
                }
                self::apply_before( $row, $entry, $before, $booking, $appt );
                if ( 'moved' === $action && ! isset( $row['move'] ) ) {
                    $row['move'] = [ 'to' => (string) $appt['datetime_start'] ];
                }
                unset( $entry, $row );
            }//end foreach
        }//end foreach

        $out = [];
        foreach ( $rows as $appt_id => $detail ) {
            $detail['bookings'] = array_filter( $detail['bookings'], [ self::class, 'has_change' ] );
            foreach ( $detail['bookings'] as &$entry ) {
                if ( isset( $entry['fields'] ) ) {
                    $entry['fields'] = array_values( $entry['fields'] );
                }
            }
            unset( $entry );
            if ( isset( $detail['fields'] ) ) {
                $detail['fields'] = array_values( $detail['fields'] );
            }
            if ( ! $detail['bookings'] && empty( $detail['move'] ) && empty( $detail['fields'] ) ) {
                continue;
            }
            $out[] = [
                'subject_id' => (int) $appt_id,
                'event'      => self::event_of( $detail['events'] ),
                'detail'     => $detail,
            ];
        }
        return array_merge( $out, $money );
    }

    /**
     * @param array $root  A payment.received or refund.issued root: booking_ids, gateway, amounts by booking id.
     * @param array $state As rows_of() takes it.
     * @return array[] One row per appointment the money reached.
     */
    private static function money_rows( array $root, array $state ): array {
        $gateway = (string) ( $root['gateway'] ?? '' );
        $rows    = [];
        foreach ( (array) ( $root['booking_ids'] ?? [] ) as $booking_id ) {
            $booking_id = (int) $booking_id;
            $booking    = $state['bookings'][ $booking_id ] ?? null;
            $appt       = null === $booking ? null : ( $state['appointments'][ (int) $booking['appointment_id'] ] ?? null );
            if ( null === $appt ) {
                continue;
            }
            $appt_id = (int) $booking['appointment_id'];
            if ( ! isset( $rows[ $appt_id ] ) ) {
                $rows[ $appt_id ] = [
                    'events'   => [ (string) $root['trigger'] ],
                    'group'    => (int) ( $appt['booking_count'] ?? 1 ) > 1,
                    'money'    => self::MONEY[ $root['trigger'] ],
                    'bookings' => [],
                ];
                if ( '' !== $gateway && PaymentGatewayEnum::MANUAL !== $gateway ) {
                    $rows[ $appt_id ]['gateway'] = $gateway;
                }
            }
            $entry = [
                'ref'         => (string) ( $booking['ref'] ?? '' ),
                'customer_id' => isset( $booking['customer_id'] ) ? (int) $booking['customer_id'] : null,
                'order_id'    => isset( $booking['order_id'] ) ? (int) $booking['order_id'] : null,
                'amount'      => (string) ( $root['amounts'][ $booking_id ] ?? '0' ),
            ];
            if ( ! empty( $booking['order_ref'] ) ) {
                $entry['order_ref'] = (string) $booking['order_ref'];
            }
            $rows[ $appt_id ]['bookings'][ $booking_id ] = $entry;
        }//end foreach
        $out = [];
        foreach ( $rows as $appt_id => $detail ) {
            $out[] = [
                'subject_id' => (int) $appt_id,
                'event'      => (string) $root['trigger'],
                'detail'     => $detail,
            ];
        }
        return $out;
    }

    /**
     * @param array $row     The appointment's row, by reference.
     * @param array $entry   The booking's entry, by reference.
     * @param array $before  Old values of the columns that changed.
     * @param array $booking The booking after the save.
     * @param array $appt    The appointment after the save.
     */
    private static function apply_before( array &$row, array &$entry, array $before, array $booking, array $appt ): void {
        foreach ( $before as $column => $old ) {
            if ( 'book_status' === $column && ! isset( $entry['status'] ) ) {
                $entry['status'] = (string) $booking['book_status'];
            } elseif ( 'payment_status' === $column || 'paid_amount' === $column ) {
                $entry['payment'] = self::payment_of( (string) $booking['payment_status'], (string) $booking['paid_amount'], (string) ( $booking['refunded_amount'] ?? '0' ) );
                $entry['paid']    = (string) $booking['paid_amount'];
            } elseif ( in_array( $column, self::BOOKING_FIELDS, true ) ) {
                $entry['fields'][ $column ] = $column;
            } elseif ( 'datetime_start' === $column ) {
                if ( ! isset( $row['move']['from'] ) ) {
                    $row['move']['from'] = (string) $old;
                }
                $row['move']['to'] = (string) $appt['datetime_start'];
            } elseif ( 'datetime_end' === $column && ! array_key_exists( 'datetime_start', $before ) ) {
                $row['fields']['datetime_end'] = 'datetime_end';
            } elseif ( 'agent_ids' === $column ) {
                $row['move']['agents_from'] = array_map( 'intval', (array) $old );
                $row['move']['agents_to']   = array_map( 'intval', (array) ( $appt['agent_ids'] ?? [] ) );
            } elseif ( in_array( $column, self::APPOINTMENT_FIELDS, true ) ) {
                $row['fields'][ $column ] = $column;
            }
        }//end foreach
    }

    /**
     * The payment state the tab names, as `paymentLabel` (packages/booking/src/details/paymentLabel.ts) reads
     * it: paid, partly_paid, unpaid, partly_refunded or refunded.
     *
     * @param string $status   PaymentStatusEnum.
     * @param string $paid     Decimal string.
     * @param string $refunded Decimal string.
     */
    public static function payment_of( string $status, string $paid = '0', string $refunded = '0' ): string {
        if ( PaymentStatusEnum::REFUNDED === $status ) {
            return 'refunded';
        }
        if ( Decimal::from_string( $refunded )->greater_than( Decimal::zero() ) ) {
            return 'partly_refunded';
        }
        if ( PaymentStatusEnum::COMPLETE === $status ) {
            return 'paid';
        }
        return Decimal::from_string( $paid )->is_zero() ? 'unpaid' : 'partly_paid';
    }

    /**
     * @param array $entry A booking's entry.
     */
    private static function has_change( array $entry ): bool {
        return ! empty( $entry['created'] ) || ! empty( $entry['deleted'] ) || isset( $entry['status'] ) || isset( $entry['payment'] ) || ! empty( $entry['fields'] );
    }

    /** @param string[] $events */
    private static function event_of( array $events ): string {
        foreach ( self::ACTION_RANK as $action ) {
            foreach ( $events as $event ) {
                if ( TriggerCatalog::action_of( $event ) === $action ) {
                    return $event;
                }
            }
        }
        return $events[0];
    }
}
