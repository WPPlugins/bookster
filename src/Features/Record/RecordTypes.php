<?php
namespace Bookster\Features\Record;

use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Features\Payment\BookingPayable;
use Bookster\Features\Payment\OrderPayable;
use Bookster\Features\Payment\Payable;
use Bookster\Models\TransactionModel;
use Bookster\Services\BookingsService;
use Bookster\Services\OrdersService;
use Bookster\Services\RecordRefsService;

/**
 * The record types other rows can point at, and which of them carry a display ref or can be paid.
 *
 * @parity none
 */
class RecordTypes {

    public const BOOKING     = ObjectTypeEnum::BOOKING;
    public const ORDER       = ObjectTypeEnum::ORDER;
    public const APPOINTMENT = ObjectTypeEnum::APPOINTMENT;
    public const CUSTOMER    = ObjectTypeEnum::CUSTOMER;

    private const CORE = [
        self::BOOKING     => [
            'prefix'  => 'BK',
            'payable' => true,
        ],
        self::ORDER       => [
            'prefix'  => 'OR',
            'payable' => true,
        ],
        self::APPOINTMENT => [
            'prefix'  => null,
            'payable' => false,
        ],
        self::CUSTOMER    => [
            'prefix'  => null,
            'payable' => false,
        ],
    ];

    /**
     * Core types, then the ones add-ons register. An add-on entry with a prefix also names its `table` and
     * id `key`, so refs are stored, found and kept unique there; a payable one names its `resolver`.
     *
     * @return array<string, array{prefix: ?string, payable: bool, table?: string, key?: string, resolver?: callable}> Keyed by type.
     */
    public static function all(): array {
        /**
         * Register a record type: type => prefix (two upper-case letters, or null), payable, table and key
         * (with a prefix; the table has `ref CHAR(6) NULL` with a unique key, and `updated_at`), resolver
         * (`callable( int $id ): Payable`, when payable), and optional `on_paid` / `on_failed`
         * (`callable( int $id, TransactionModel $payment ): void`): see paid() and failed(). Register only once
         * the table exists: every ref write checks it. Core types can't be replaced, and an entry breaking a
         * rule is left out.
         *
         * @param array $types
         */
        $added = apply_filters( 'bookster_record_types', self::CORE );
        $types = self::CORE;
        $taken = array_filter( array_column( self::CORE, 'prefix' ) );
        foreach ( is_array( $added ) ? $added : [] as $type => $entry ) {
            if ( isset( $types[ $type ] ) || ! is_string( $type ) || ! self::valid( $entry, $taken ) ) {
                continue;
            }
            $types[ $type ] = $entry;
            if ( null !== $entry['prefix'] ) {
                $taken[] = $entry['prefix'];
            }
        }
        return $types;
    }

    /**
     * Table and key go into SQL, so they must be plain names.
     *
     * @param mixed    $entry
     * @param string[] $taken Prefixes already used.
     */
    private static function valid( $entry, array $taken ): bool {
        if ( ! is_array( $entry ) || ! array_key_exists( 'prefix', $entry ) || ! is_bool( $entry['payable'] ?? null ) ) {
            return false;
        }
        $prefix = $entry['prefix'];
        if ( null !== $prefix && ( ! is_string( $prefix ) || 1 !== preg_match( '/\A[A-Z]{2}\z/', $prefix ) || in_array( $prefix, $taken, true )
            || ! is_string( $entry['table'] ?? null ) || 1 !== preg_match( '/\A\w+\z/', $entry['table'] )
            || ! is_string( $entry['key'] ?? null ) || 1 !== preg_match( '/\A\w+\z/', $entry['key'] ) ) ) {
            return false;
        }
        foreach ( [ 'on_paid', 'on_failed' ] as $hook ) {
            if ( isset( $entry[ $hook ] ) && ( ! $entry['payable'] || ! is_callable( $entry[ $hook ] ) ) ) {
                return false;
            }
        }
        return ! $entry['payable'] || is_callable( $entry['resolver'] ?? null );
    }

    /**
     * Tells an add-on record its payment succeeded: `PaymentApplierService::apply()` calls it once per
     * payment, after the claim and after the row is written succeeded with its payable, in the caller's DB
     * transaction. A throw rolls the payment back with it, and the provider sends its event again, so an
     * `on_paid` must not refuse for a reason that won't pass later (a plan check). Core types and types
     * without `on_paid` do nothing.
     *
     * @param string           $type
     * @param int              $id
     * @param TransactionModel $payment As written: succeeded, typed and linked.
     */
    public static function paid( string $type, int $id, TransactionModel $payment ): void {
        self::notify( 'on_paid', $type, $id, $payment );
    }

    /**
     * Tells an add-on record a payment that was pending has failed: `CheckoutService::apply_result()` calls
     * it when a failure event moves its row from `processing` to `failed`, in the caller's DB transaction. A
     * repeated failure event, or a row already failed, calls nothing.
     *
     * @param string           $type
     * @param int              $id
     * @param TransactionModel $payment As written: failed.
     */
    public static function failed( string $type, int $id, TransactionModel $payment ): void {
        self::notify( 'on_failed', $type, $id, $payment );
    }

    /**
     * @param string           $hook `on_paid` or `on_failed`.
     * @param string           $type
     * @param int              $id
     * @param TransactionModel $payment
     */
    private static function notify( string $hook, string $type, int $id, TransactionModel $payment ): void {
        if ( isset( self::CORE[ $type ] ) ) {
            return;
        }
        $callback = self::all()[ $type ][ $hook ] ?? null;
        if ( null !== $callback ) {
            $callback( $id, $payment );
        }
    }

    /** @param string $type */
    public static function prefix_of( string $type ): ?string {
        return self::all()[ $type ]['prefix'] ?? null;
    }

    /**
     * What people see: `BK-7F3K9Q`.
     *
     * @param string $type A type with a prefix.
     * @param string $code
     * @throws \InvalidArgumentException For a type without a prefix.
     */
    public static function display_ref( string $type, string $code ): string {
        $prefix = self::prefix_of( $type );
        if ( null === $prefix ) {
            throw new \InvalidArgumentException( 'This record type has no ref' );
        }
        return $prefix . '-' . $code;
    }

    /**
     * The row a typed ref points at. A bare code is tried as a booking, then an order. An old number
     * returns null: emails printed both appointment and order ids, so search handles those itself.
     * Callers still limit results to what the viewer may see: a code authorizes nothing.
     *
     * @param string $input
     * @return array{type: string, id: int}|null Null when unreadable or no row has it.
     */
    public static function find_by_code( string $input ): ?array {
        $parsed = RecordCode::parse_record_code( $input );
        if ( null === $parsed || 'number' === $parsed['kind'] ) {
            return null;
        }
        $types = 'ref' === $parsed['kind'] ? [ $parsed['type'] ] : self::with_prefix();
        foreach ( $types as $type ) {
            $id = RecordRefsService::get_instance()->find( $type, $parsed['code'] );
            if ( null !== $id ) {
                return [
                    'type' => $type,
                    'id'   => $id,
                ];
            }
        }
        return null;
    }

    /**
     * Throws NotFoundException for a missing row.
     *
     * @param string $type
     * @param int    $id
     * @throws \InvalidArgumentException For a type that can't be paid.
     * @throws \UnexpectedValueException When an add-on's resolver returns something else.
     */
    public static function payable_of( string $type, int $id ): Payable {
        if ( self::BOOKING === $type ) {
            return new BookingPayable( BookingsService::get_instance()->get_booking( $id ) );
        }
        if ( self::ORDER === $type ) {
            $orders = OrdersService::get_instance();
            return new OrderPayable( $orders->get_order( $id ), $orders->get_bookings( $id ) );
        }
        $entry = self::all()[ $type ] ?? null;
        if ( null === $entry || ! $entry['payable'] || ! isset( $entry['resolver'] ) ) {
            throw new \InvalidArgumentException( 'This record type cannot be paid' );
        }
        $payable = ( $entry['resolver'] )( $id );
        if ( ! $payable instanceof Payable ) {
            throw new \UnexpectedValueException( esc_html( "The $type resolver returned no Payable" ) );
        }
        return $payable;
    }

    /**
     * Types that carry a ref, booking and order first: a bare code is tried in this order.
     *
     * @return string[]
     */
    public static function with_prefix(): array {
        return array_keys(
            array_filter(
                self::all(),
                function ( $entry ) {
                    return null !== $entry['prefix'];
                }
            )
        );
    }
}
