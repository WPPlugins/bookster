<?php
namespace Bookster\Features\Activity;

use Bookster\Features\Notice\NoticeRuns;
use Bookster\Features\Notice\NoticeSent;
use Bookster\Features\Notice\SystemNotices;
use Bookster\Features\Record\RecordSubjects;
use Bookster\Features\Record\RecordTypes;
use Bookster\Features\Runs\ActorType;
use Bookster\Models\AgentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\CustomerModel;

/**
 * A record's History: its activity rows and the notices sent about it, merged newest first, as items
 * (ActivityItems). An appointment reads its own rows; an order reads its own and its appointments'.
 *
 * @parity none — the admin reads the REST shape.
 */
class ActivityHistory {

    public const LIMIT     = 50;
    public const MAX_LIMIT = 100;

    /**
     * @param string $type        appointment | order.
     * @param int    $id
     * @param int    $limit
     * @param int    $offset
     * @param bool   $with_resend The viewer may resend a failed notice.
     * @return array{items: array[], hasMore: bool}
     */
    public static function page( string $type, int $id, int $limit, int $offset, bool $with_resend ): array {
        $want     = $offset + $limit;
        $activity = ActivityStore::newest( self::activity_subjects( $type, $id ), $want );
        $notices  = NoticeSent::of_subjects( RecordSubjects::of( $type, $id ), $want );

        // Sorted by UTC: site time repeats an hour when clocks go back.
        $merged = [];
        foreach ( $activity['rows'] as $row ) {
            $merged[] = [
                'utc' => (string) $row['created_at'],
                'row' => $row,
            ];
        }
        foreach ( $notices['data'] as $notice ) {
            $merged[] = [
                'utc'    => str_replace( [ 'T', 'Z' ], [ ' ', '' ], (string) $notice['created_at'] ),
                'notice' => $notice,
            ];
        }
        foreach ( $merged as $index => &$entry ) {
            $entry['index'] = $index;
        }
        unset( $entry );
        // Within a source rows are already newest first; the index keeps that on a tie, as usort() isn't stable before PHP 8.
        usort( $merged, fn( $a, $b ) => [ $b['utc'], $a['index'] ] <=> [ $a['utc'], $b['index'] ] );
        $slice = array_slice( $merged, $offset, $limit );

        $names = self::names_of( $slice );
        $items = [];
        foreach ( $slice as $entry ) {
            $at = get_date_from_gmt( $entry['utc'] );
            if ( isset( $entry['row'] ) ) {
                $row       = $entry['row'];
                $row['at'] = $at;
                if ( RecordTypes::ORDER === $type ) {
                    $row = self::for_order( $row, $id );
                }
                $items = array_merge( $items, ActivityItems::of( $row, $names ) );
            } else {
                $items[] = self::notice_item( $entry['notice'], $at, $names, $with_resend );
            }
        }
        return [
            'items'   => $items,
            'hasMore' => $activity['total'] + $notices['total'] > $want,
        ];
    }

    /**
     * @param string $type
     * @param int    $id
     * @return array<array{0: string, 1: int}>
     */
    public static function activity_subjects( string $type, int $id ): array {
        if ( RecordTypes::ORDER !== $type ) {
            return [ [ $type, $id ] ];
        }
        return array_values(
            array_filter(
                RecordSubjects::of( $type, $id ),
                fn( $subject ) => RecordTypes::BOOKING !== $subject[0]
            )
        );
    }

    /**
     * An appointment's row as an order shows it: a group appointment may hold other orders' bookings.
     *
     * @param array $row
     * @param int   $order_id
     */
    public static function for_order( array $row, int $order_id ): array {
        if ( RecordTypes::APPOINTMENT !== $row['subject_type'] || empty( $row['detail']['bookings'] ) ) {
            return $row;
        }
        $row['detail']['bookings'] = array_filter(
            (array) $row['detail']['bookings'],
            fn( $entry ) => (int) ( $entry['order_id'] ?? 0 ) === $order_id
        );
        return $row;
    }

    /**
     * @param array  $notice NoticeSent::row_of().
     * @param string $at     Site time.
     * @param array  $names
     * @param bool   $with_resend
     */
    private static function notice_item( array $notice, string $at, array $names, bool $with_resend ): array {
        $ref        = (array) ( $notice['ref'] ?? [] );
        $booking_id = RecordTypes::BOOKING === ( $ref['type'] ?? null ) ? (int) $ref['id'] : null;
        $person     = null === $booking_id ? null : [
            'name' => (string) ( $names['bookings'][ $booking_id ] ?? '' ),
            'ref'  => (string) ( $ref['label'] ?? '' ),
        ];
        switch ( $notice['recipient'] ) {
            case SystemNotices::RECIPIENT_CUSTOMER:
                $to = null !== $person && '' !== $person['name'] ? $person['name'] : __( 'the customer', 'bookster' );
                break;
            case SystemNotices::RECIPIENT_AGENT:
                $to = __( 'the agent', 'bookster' );
                break;
            case SystemNotices::RECIPIENT_MANAGER:
                $to = __( 'managers', 'bookster' );
                break;
            default:
                $to = (string) ( $notice['to'] ?? '' );
        }
        $item = [
            'id'        => 'n' . (int) $notice['run_id'],
            'runId'     => (int) $notice['run_id'],
            'at'        => $at,
            'kind'      => 'notice',
            'medium'    => (string) $notice['medium'],
            'to'        => $to,
            'title'     => (string) $notice['label'],
            'status'    => in_array( $notice['status'], [ NoticeRuns::SENT, NoticeRuns::UNKNOWN ], true ) ? $notice['status'] : NoticeRuns::FAILED,
            'canResend' => $with_resend && ! empty( $notice['can_resend'] ),
        ];
        if ( null !== $person ) {
            $item['person'] = $person;
        }
        return $item;
    }

    /**
     * The names a page shows, read once.
     *
     * @param array[] $slice
     * @return array{users: array<int, string>, bookings: array<int, string>, customers: array<int, string>, agents: array<int, string>}
     */
    private static function names_of( array $slice ): array {
        $users     = [];
        $bookings  = [];
        $customers = [];
        $agents    = [];
        foreach ( $slice as $entry ) {
            if ( isset( $entry['notice'] ) ) {
                $ref = (array) ( $entry['notice']['ref'] ?? [] );
                if ( RecordTypes::BOOKING === ( $ref['type'] ?? null ) ) {
                    $bookings[ (int) $ref['id'] ] = true;
                }
                continue;
            }
            $row    = $entry['row'];
            $detail = $row['detail'];
            if ( null !== $row['actor_id'] ) {
                if ( ActorType::STAFF === $row['actor_type'] ) {
                    $users[ $row['actor_id'] ] = true;
                } elseif ( ActorType::CUSTOMER === $row['actor_type'] ) {
                    $customers[ $row['actor_id'] ] = true;
                }
            }
            if ( ! empty( $detail['author']['id'] ) && ActorType::STAFF === ( $detail['author']['type'] ?? null ) ) {
                $users[ (int) $detail['author']['id'] ] = true;
            }
            foreach ( (array) ( $detail['bookings'] ?? [] ) as $booking_id => $booking ) {
                $bookings[ (int) $booking_id ] = true;
                if ( ! empty( $booking['customer_id'] ) ) {
                    $customers[ (int) $booking['customer_id'] ] = true;
                }
            }
            foreach ( (array) ( $detail['move']['agents_to'] ?? [] ) as $agent_id ) {
                $agents[ (int) $agent_id ] = true;
            }
        }//end foreach

        $out = [
            'users'     => [],
            'bookings'  => [],
            'customers' => [],
            'agents'    => [],
        ];
        foreach ( array_keys( $users ) as $user_id ) {
            $user = get_userdata( $user_id );
            if ( $user ) {
                $out['users'][ $user_id ] = self::short_name( (string) $user->first_name, (string) $user->last_name, (string) $user->display_name );
            }
        }
        foreach ( array_keys( $bookings ) as $booking_id ) {
            $booking  = BookingModel::find( $booking_id );
            $customer = $booking ? $booking->customer : null;
            if ( $customer ) {
                $out['bookings'][ $booking_id ] = self::short_name( (string) $customer->first_name, (string) $customer->last_name, '' );
            }
        }
        foreach ( array_keys( $customers ) as $customer_id ) {
            $customer = CustomerModel::find( $customer_id );
            if ( $customer ) {
                $out['customers'][ $customer_id ] = self::short_name( (string) $customer->first_name, (string) $customer->last_name, '' );
            }
        }
        foreach ( array_keys( $agents ) as $agent_id ) {
            $agent = AgentModel::find( $agent_id );
            if ( $agent ) {
                $out['agents'][ $agent_id ] = self::short_name( (string) $agent->first_name, (string) $agent->last_name, '' );
            }
        }
        return $out;
    }

    /**
     * Hoang T.
     *
     * @param string $first
     * @param string $last
     * @param string $fallback For no first name.
     */
    public static function short_name( string $first, string $last, string $fallback ): string {
        $first = trim( $first );
        $last  = trim( $last );
        if ( '' === $first ) {
            return '' !== $fallback ? $fallback : $last;
        }
        return '' === $last ? $first : $first . ' ' . mb_substr( $last, 0, 1 ) . '.';
    }
}
