<?php
namespace Bookster\Features\Activity;

use Bookster\Features\Runs\ActorType;

/**
 * Stored activity rows as the History tab's items — no WP calls but translation, no DB access. A save row
 * becomes one item, or in a group appointment one item per person plus one for the appointment's own
 * changes; each booking made or deleted is its own item. Text is the admin's to build.
 *
 * @parity none — the admin reads the REST shape.
 */
class ActivityItems {

    /**
     * @param array $row   activity_id, actor_type, actor_id, event, detail (decoded), at (site time `Y-m-d H:i:s`).
     * @param array $names `users` by id: name (a missing user is deleted); `bookings` by id: the person's name, else
     *                     `customers` by id: name; `agents` by id: name.
     * @return array[] Items, newest part first: the order the admin shows them in.
     */
    public static function of( array $row, array $names ): array {
        $detail = is_array( $row['detail'] ?? null ) ? $row['detail'] : [];
        $id     = (int) $row['activity_id'];
        $base   = [
            'id' => 'a' . $id,
            'at' => (string) $row['at'],
        ];
        $actor  = self::actor_of( (string) $row['actor_type'], isset( $row['actor_id'] ) ? (int) $row['actor_id'] : null, $detail, $names );

        if ( ActivityEvents::COMMENT_ADDED === $row['event'] ) {
            return [
                $base + [
                    'kind'      => 'comment',
                    'commentId' => $id,
                    'author'    => $actor,
                    'text'      => (string) ( $detail['text'] ?? '' ),
                ],
            ];
        }
        if ( ActivityEvents::COMMENT_DELETED === $row['event'] ) {
            $author = (array) ( $detail['author'] ?? [] );
            return [
                $base + [
                    'kind'   => 'comment_deleted',
                    'actor'  => $actor,
                    'author' => self::actor_of( (string) ( $author['type'] ?? ActorType::STAFF ), isset( $author['id'] ) ? (int) $author['id'] : null, [ 'role' => $author['role'] ?? null ], $names ),
                ],
            ];
        }
        if ( isset( $detail['money'] ) ) {
            return self::money_items( $base, $actor, (string) $row['actor_type'], $detail, $names );
        }
        return self::save_items( $base, $actor, $row['actor_type'], $detail, $names );
    }

    /**
     * A payment or refund: one item, or in a group appointment one per person. Only staff and the API show
     * as its actor: a customer's or a gateway's payment reads "Paid $60 · Stripe".
     *
     * @param array  $base
     * @param array  $actor
     * @param string $actor_type
     * @param array  $detail
     * @param array  $names
     * @return array[]
     */
    private static function money_items( array $base, array $actor, string $actor_type, array $detail, array $names ): array {
        $item = [
            'at'     => $base['at'],
            'kind'   => 'money',
            'action' => 'refunded' === $detail['money'] ? 'refunded' : 'paid',
            'actor'  => in_array( $actor_type, [ ActorType::STAFF, ActorType::API ], true ) ? $actor : null,
        ];
        if ( ! empty( $detail['gateway'] ) ) {
            $item['gateway'] = (string) $detail['gateway'];
        }
        $bookings = (array) ( $detail['bookings'] ?? [] );
        if ( ! $bookings ) {
            return [];
        }
        if ( empty( $detail['group'] ) ) {
            return [ [ 'id' => $base['id'] ] + $item + [ 'amount' => (string) ( reset( $bookings )['amount'] ?? '0' ) ] ];
        }
        $items = [];
        $n     = 0;
        foreach ( $bookings as $booking_id => $entry ) {
            $customer = (string) ( $names['bookings'][ (int) $booking_id ] ?? ( isset( $entry['customer_id'] ) ? ( $names['customers'][ (int) $entry['customer_id'] ] ?? '' ) : '' ) );
            $items[]  = [ 'id' => $base['id'] . ( 0 === $n++ ? '' : '-' . $n ) ] + $item + [
                'amount' => (string) ( $entry['amount'] ?? '0' ),
                'person' => self::person( $customer, (string) ( $entry['ref'] ?? '' ) ),
            ];
        }
        return $items;
    }

    /**
     * @param array  $base
     * @param array  $actor
     * @param string $actor_type
     * @param array  $detail
     * @param array  $names
     * @return array[]
     */
    private static function save_items( array $base, array $actor, string $actor_type, array $detail, array $names ): array {
        $items   = [];
        $group   = ! empty( $detail['group'] );
        $merged  = [];
        $n       = 0;
        $next_id = function () use ( $base, &$n ) {
            return $base['id'] . ( 0 === $n++ ? '' : '-' . $n );
        };
        foreach ( (array) ( $detail['bookings'] ?? [] ) as $booking_id => $entry ) {
            $customer = (string) ( $names['bookings'][ (int) $booking_id ] ?? ( isset( $entry['customer_id'] ) ? ( $names['customers'][ (int) $entry['customer_id'] ] ?? '' ) : '' ) );
            $ref      = (string) ( $entry['ref'] ?? '' );
            if ( ! empty( $entry['created'] ) || ! empty( $entry['deleted'] ) ) {
                $by_customer = ActorType::CUSTOMER === $actor_type && ! empty( $entry['created'] );
                $item        = [
                    'id'     => $next_id(),
                    'at'     => $base['at'],
                    'kind'   => 'record',
                    'action' => ! empty( $entry['created'] ) ? 'created' : 'deleted',
                    'actor'  => $by_customer ? null : $actor,
                    'ref'    => $ref,
                ];
                if ( $by_customer ) {
                    $item['customerName'] = $customer;
                }
                if ( ! empty( $entry['order_ref'] ) ) {
                    $item['orderRef'] = (string) $entry['order_ref'];
                }
                if ( $group ) {
                    $item['person'] = self::person( $customer, $ref );
                }
                $items[] = $item;
                continue;
            }//end if
            $parts = self::booking_parts( $entry );
            if ( $group ) {
                $items[] = [
                    'id'     => $next_id(),
                    'at'     => $base['at'],
                    'kind'   => 'save',
                    'actor'  => $actor,
                    'person' => self::person( $customer, $ref ),
                    'parts'  => $parts,
                ];
            } else {
                $merged = array_merge( $merged, $parts );
            }
        }//end foreach

        $parts = self::merge_parts( $merged, self::appointment_parts( $detail, $names ) );
        if ( $parts ) {
            $items[] = [
                'id'    => $next_id(),
                'at'    => $base['at'],
                'kind'  => 'save',
                'actor' => $actor,
                'parts' => $parts,
            ];
        }
        return $items;
    }

    /**
     * Status, payment, other edits.
     *
     * @param array $entry
     */
    private static function booking_parts( array $entry ): array {
        $parts = [];
        if ( isset( $entry['status'] ) ) {
            $parts[] = [
                'type'   => 'status',
                'status' => (string) $entry['status'],
            ];
        }
        if ( isset( $entry['payment'] ) ) {
            $part = [
                'type'  => 'payment',
                'state' => (string) $entry['payment'],
            ];
            if ( in_array( $entry['payment'], [ 'paid', 'partly_paid' ], true ) && isset( $entry['paid'] ) ) {
                $part['amount'] = (string) $entry['paid'];
            }
            $parts[] = $part;
        }
        if ( ! empty( $entry['fields'] ) ) {
            $parts[] = [
                'type'  => 'fields',
                'names' => array_map( [ ActivityEvents::class, 'field_label' ], (array) $entry['fields'] ),
            ];
        }
        return $parts;
    }

    /**
     * Move, other edits.
     *
     * @param array $detail
     * @param array $names
     */
    private static function appointment_parts( array $detail, array $names ): array {
        $parts = [];
        $move  = (array) ( $detail['move'] ?? [] );
        if ( $move ) {
            $part = [ 'type' => 'move' ];
            if ( isset( $move['to'] ) ) {
                $part['to'] = (string) $move['to'];
            }
            if ( isset( $move['from'] ) && ( $move['from'] !== ( $move['to'] ?? null ) ) ) {
                $part['from'] = (string) $move['from'];
            }
            if ( isset( $move['agents_to'] ) ) {
                $part['agent'] = implode( ', ', array_filter( array_map( fn( $agent_id ) => (string) ( $names['agents'][ (int) $agent_id ] ?? '' ), (array) $move['agents_to'] ) ) );
            }
            if ( isset( $part['to'] ) || ! empty( $part['agent'] ) ) {
                $parts[] = $part;
            }
        }
        if ( ! empty( $detail['fields'] ) ) {
            $parts[] = [
                'type'  => 'fields',
                'names' => array_map( [ ActivityEvents::class, 'field_label' ], (array) $detail['fields'] ),
            ];
        }
        return $parts;
    }

    /**
     * One part per type, in the order status, payment, move, other edits; field names of both join.
     *
     * @param array[] $booking
     * @param array[] $appointment
     */
    private static function merge_parts( array $booking, array $appointment ): array {
        $by_type = [];
        foreach ( array_merge( $booking, $appointment ) as $part ) {
            $type = $part['type'];
            if ( 'fields' === $type && isset( $by_type['fields'] ) ) {
                $by_type['fields']['names'] = array_values( array_unique( array_merge( $by_type['fields']['names'], $part['names'] ) ) );
            } elseif ( ! isset( $by_type[ $type ] ) ) {
                $by_type[ $type ] = $part;
            }
        }
        $out = [];
        foreach ( [ 'status', 'payment', 'move', 'fields' ] as $type ) {
            if ( isset( $by_type[ $type ] ) ) {
                $out[] = $by_type[ $type ];
            }
        }
        return $out;
    }

    /**
     * @param string $name
     * @param string $ref
     */
    private static function person( string $name, string $ref ): array {
        return [
            'name' => $name,
            'ref'  => $ref,
        ];
    }

    /**
     * Who acted, as the tab names them. A deleted user keeps the role stored with the row.
     *
     * @param string   $type   ActorType.
     * @param int|null $id
     * @param array    $detail The row's detail: `role`, `source`.
     * @param array    $names
     * @return array{id: int, name: string, role: string, deleted?: bool}
     */
    public static function actor_of( string $type, ?int $id, array $detail, array $names ): array {
        $role = ActivityEvents::role_label( (string) ( $detail['role'] ?? '' ) );
        if ( ActorType::STAFF === $type ) {
            if ( null === $id || ! isset( $names['users'][ $id ] ) ) {
                return [
                    'id'      => (int) $id,
                    'name'    => '',
                    'role'    => $role,
                    'deleted' => true,
                ];
            }
            return [
                'id'   => $id,
                'name' => (string) $names['users'][ $id ],
                'role' => $role,
            ];
        }
        if ( ActorType::CUSTOMER === $type ) {
            return [
                'id'   => 0,
                'name' => null === $id ? __( 'Customer', 'bookster' ) : (string) ( $names['customers'][ $id ] ?? __( 'Customer', 'bookster' ) ),
                'role' => __( 'Customer', 'bookster' ),
            ];
        }
        if ( ActorType::API === $type ) {
            return [
                'id'   => 0,
                'name' => __( 'API', 'bookster' ),
                'role' => '',
            ];
        }
        return [
            'id'   => 0,
            'name' => ActivityEvents::source_label( (string) ( $detail['source'] ?? '' ) ),
            'role' => '',
        ];
    }
}
