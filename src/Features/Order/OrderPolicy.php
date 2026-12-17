<?php

namespace Bookster\Features\Order;

/**
 * Order child-action policy — no WP calls, no DB access.
 * PHP mirror of packages/booking/src/order/orderPolicy.ts; the TS semantics are the reference.
 *
 * Parity fixture: packages/booking/src/order/__fixtures__/orderPolicy.cases.json.
 *
 * A policy is stored on the order at creation and never edited. A value's meaning never changes;
 * new behavior gets a new value. Core ships `linked` and `linked_v2`; addons register more through
 * the filter `bookster_order_policies`, applied by callers.
 */
class OrderPolicy {

    const LINKED = 'linked';
    /** As `linked`, and staff may add to one booking. */
    const LINKED_V2 = 'linked_v2';
    /** What an unregistered value reads as: the strictest core policy. */
    const DEFAULT = self::LINKED;
    /** What a new order gets unless its kind names another. */
    const NEW_ORDER = self::LINKED_V2;

    const ACTION_STATUS = 'status';
    const ACTION_MOVE   = 'move';
    const ACTION_DELETE = 'delete';
    /** Change what was booked: service, duration, seats, customer. */
    const ACTION_EDIT = 'edit';
    /**
     * Change a booking's price lines. Order children carry prices set by their creator (e.g. a
     * series discount), so recalculating one alone can be wrong.
     */
    const ACTION_PRICE = 'price';
    /**
     * Add extras and adjustment lines on top of a booking's price lines, every stored line kept.
     */
    const ACTION_ADD = 'add';

    const ACTOR_STAFF    = 'staff';
    const ACTOR_CUSTOMER = 'customer';

    /** Act on this booking only. */
    const SCOPE_CHILD = 'child';
    /** Act on every booking of the order. */
    const SCOPE_ORDER = 'order';
    /** Not allowed. */
    const SCOPE_BLOCKED = 'blocked';

    /** @return array<string, array<string, array<string, string>>> */
    public static function core_policies(): array {
        return [
            self::LINKED    => self::linked(),
            self::LINKED_V2 => self::with_staff_add( self::linked() ),
        ];
    }

    /** @return array<string, array<string, string>> */
    private static function linked(): array {
        return [
            // Staff act on one booking (e.g. canceling one class); customers act on their purchase.
            self::ACTION_STATUS => [
                self::ACTOR_STAFF    => self::SCOPE_CHILD,
                self::ACTOR_CUSTOMER => self::SCOPE_ORDER,
            ],
            self::ACTION_MOVE   => [
                self::ACTOR_STAFF    => self::SCOPE_CHILD,
                self::ACTOR_CUSTOMER => self::SCOPE_BLOCKED,
            ],
            self::ACTION_DELETE => [
                self::ACTOR_STAFF    => self::SCOPE_ORDER,
                self::ACTOR_CUSTOMER => self::SCOPE_BLOCKED,
            ],
            self::ACTION_EDIT   => [
                self::ACTOR_STAFF    => self::SCOPE_BLOCKED,
                self::ACTOR_CUSTOMER => self::SCOPE_BLOCKED,
            ],
            self::ACTION_PRICE  => [
                self::ACTOR_STAFF    => self::SCOPE_BLOCKED,
                self::ACTOR_CUSTOMER => self::SCOPE_BLOCKED,
            ],
            self::ACTION_ADD    => [
                self::ACTOR_STAFF    => self::SCOPE_BLOCKED,
                self::ACTOR_CUSTOMER => self::SCOPE_BLOCKED,
            ],
        ];
    }

    /**
     * A policy's matrix with staff allowed to add to one booking: what an addon's `_v2` value builds on.
     *
     * @param array<string, array<string, string>> $matrix
     * @return array<string, array<string, string>>
     */
    public static function with_staff_add( array $matrix ): array {
        $matrix[ self::ACTION_ADD ][ self::ACTOR_STAFF ]    = self::SCOPE_CHILD;
        $matrix[ self::ACTION_ADD ][ self::ACTOR_CUSTOMER ] = self::SCOPE_BLOCKED;
        return $matrix;
    }

    /**
     * The policy that applies: the stored value when registered, else `linked` (e.g. its addon is gone).
     *
     * @param string     $policy
     * @param array|null $policies Registry; core policies when null.
     */
    public static function resolve_policy( string $policy, ?array $policies = null ): string {
        $policies = $policies ?? self::core_policies();
        return array_key_exists( $policy, $policies ) ? $policy : self::DEFAULT;
    }

    /**
     * What an action on one booking of an order does. Missing or invalid cells are `blocked`.
     * Move has no whole-order shift, so a move cell of `order` is `blocked`.
     *
     * @param string     $policy
     * @param string     $action   status | move | delete | edit | price | add.
     * @param string     $actor    staff | customer.
     * @param array|null $policies Registry; core policies when null.
     * @return string child | order | blocked.
     */
    public static function resolve_child_action( string $policy, string $action, string $actor, ?array $policies = null ): string {
        $policies = $policies ?? self::core_policies();
        $name     = self::resolve_policy( $policy, $policies );
        $matrix   = $policies[ $name ] ?? self::core_policies()[ self::DEFAULT ];
        $cell     = $matrix[ $action ][ $actor ] ?? null;

        if ( ! in_array( $cell, [ self::SCOPE_CHILD, self::SCOPE_ORDER, self::SCOPE_BLOCKED ], true ) ) {
            return self::SCOPE_BLOCKED;
        }
        if ( self::ACTION_MOVE === $action && self::SCOPE_ORDER === $cell ) {
            return self::SCOPE_BLOCKED;
        }
        return $cell;
    }
}
