<?php
namespace Bookster\Features\Booking;

use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Models\BookingModel;

/**
 * The contact a booking was made with (`bookster_bookings.contact`): what the customer, staff or the
 * External API typed for this booking. The customer record is only the index for history; a guest never
 * writes one after it exists.
 *
 * Bookings from before 3.5 have no `contact`: `guest_info` is read until the backfill copying it is done,
 * then the customer record. `guest_info` stays an alias in the External API for one major version.
 *
 * @parity none — no TS writer; the admin reads the resolved contact from REST.
 */
class BookingContact {

    public const FIELDS = [ 'first_name', 'last_name', 'email', 'phone' ];

    /** Booking input key set by following(); BookingsService drops it before the write. */
    public const FOLLOWS = '_contact_follows';

    /** The `task` run copying `guest_info` into `contact`, started by the v3.5 migration's `contact` step. */
    public const BACKFILL = 'backfill:booking-contact';

    /** Set once the upgrade made the `contact` column: until it exists a booking reads and writes `guest_info`, as in 3.4. */
    public const READY_OPTION = 'bookster_booking_contact_ready';

    /** @var bool|null The column found before the step ran: a step before it threw. */
    private static $column;

    public static function ready(): bool {
        if ( get_option( self::READY_OPTION ) ) {
            return true;
        }
        if ( null === self::$column ) {
            global $wpdb;
            $table = BookingModel::get_tablename();
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            self::$column = (bool) $wpdb->get_col( "SHOW COLUMNS FROM `$table` LIKE 'contact'" );
        }
        return self::$column;
    }

    /**
     * Keeps only the known fields, as strings. An invalid email and a phone that is only a
     * dial code (what an untouched phone input submits) are blanked.
     *
     * @param mixed $contact
     * @return array{first_name: string, last_name: string, email: string, phone: string}|null Null when nothing is left.
     */
    public static function normalize( $contact ) {
        if ( ! is_array( $contact ) ) {
            return null;
        }

        $clean = [];
        foreach ( self::FIELDS as $field ) {
            $value           = $contact[ $field ] ?? '';
            $clean[ $field ] = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
        }

        if ( '' !== $clean['email'] && ! is_email( $clean['email'] ) ) {
            $clean['email'] = '';
        }
        if ( 1 === preg_match( '/^\+\d{1,4}$/', $clean['phone'] ) ) {
            $clean['phone'] = '';
        }

        return '' === implode( '', $clean ) ? null : $clean;
    }

    /**
     * A booking input with `contact` normalised. `guest_info` is the older name: read when `contact` is
     * not sent, then dropped, so only `contact` is stored.
     *
     * @deprecated 3.5 The `guest_info` input alias is removed in v4; `contact` stays.
     * @param array $input
     * @return array
     */
    public static function normalize_input( array $input ): array {
        if ( ! array_key_exists( 'contact', $input ) && array_key_exists( 'guest_info', $input ) ) {
            $input['contact'] = $input['guest_info'];
        }
        unset( $input['guest_info'] );
        if ( array_key_exists( 'contact', $input ) ) {
            $input['contact'] = self::normalize( $input['contact'] );
        }
        return $input;
    }

    /**
     * @param mixed $bookings_input `bookingsInput` from a request.
     * @return array Each input with `contact` normalised and an empty `customer_id` as null.
     * @throws InvalidArgumentException When an item is not an object.
     */
    public static function normalize_bookings_input( $bookings_input ): array {
        return array_map(
            static function ( $input ) {
                if ( ! is_array( $input ) ) {
                    throw new InvalidArgumentException( 'Each bookingsInput item must be an object.' );
                }
                if ( array_key_exists( 'customer_id', $input ) ) {
                    $input['customer_id'] = BookingsInputMatch::customer_id_of( $input['customer_id'] );
                }
                return self::normalize_input( $input );
            },
            array_values( (array) $bookings_input )
        );
    }

    /**
     * What a booking request stores: the typed values, with the account email for a logged-in customer,
     * whose form doesn't send one.
     *
     * @param array  $values  `contactInput.values`.
     * @param string $email   The account email; '' for a guest.
     * @return array{first_name: string, last_name: string, email: string, phone: string}|null
     */
    public static function from_request( array $values, string $email ) {
        if ( '' !== $email ) {
            $values['email'] = $email;
        }
        return self::normalize( $values );
    }

    /**
     * What a guest's booking writes to the customer record found by its email: a new record's fields, or
     * null for an existing one, which a guest never changes, whether it has an account or not.
     *
     * @param array|null $existing The record found by email, as an array; null for none.
     * @param array      $typed    From from_request().
     * @return array|null
     */
    public static function guest_customer_insert( ?array $existing, array $typed ): ?array {
        if ( null !== $existing ) {
            return null;
        }
        $insert = [];
        foreach ( self::FIELDS as $field ) {
            $insert[ $field ] = (string) ( $typed[ $field ] ?? '' );
        }
        return $insert;
    }

    /**
     * The staff save rule for a linked booking: a contact equal to the customer's record in all four fields
     * is not stored, so the booking keeps following the record; one that differs in any is stored whole.
     *
     * @param array|null $contact  Normalised.
     * @param array|null $customer The linked record, as an array.
     * @return array|null
     */
    public static function for_customer( ?array $contact, ?array $customer ): ?array {
        if ( null === $contact || null === $customer ) {
            return $contact;
        }
        return self::normalize( $customer ) === $contact ? null : $contact;
    }

    /**
     * A staff booking input that stores no contact, so the booking follows its customer record. Other
     * writers sending none still get the record's details copied.
     *
     * @param array $input
     * @return array
     */
    public static function following( array $input ): array {
        return array_merge(
            $input,
            [
                'contact'     => null,
                self::FOLLOWS => true,
            ]
        );
    }

    /**
     * The read rule: the booking's contact, else its `guest_info` while the backfill is open, else the
     * customer record.
     *
     * @param array|null $contact    The `contact` column.
     * @param array|null $guest_info The `guest_info` column; pass null once the backfill is done.
     * @param array|null $customer   The customer record, as an array.
     * @return array{first_name: string, last_name: string, email: string, phone: string}|null
     */
    public static function resolve( ?array $contact, ?array $guest_info, ?array $customer ) {
        foreach ( [ $contact, $guest_info ] as $typed ) {
            $resolved = self::normalize( $typed );
            if ( null !== $resolved ) {
                return $resolved;
            }
        }
        if ( null === $customer ) {
            return null;
        }
        // A customer record is shown as saved.
        $picked = [];
        foreach ( self::FIELDS as $field ) {
            $value            = $customer[ $field ] ?? '';
            $picked[ $field ] = is_scalar( $value ) ? (string) $value : '';
        }
        if ( '' !== implode( '', $picked ) ) {
            return $picked;
        }
        return null;
    }

    /**
     * The columns a booking write sets for its contact. `guest_info` is cleared, so neither the read rule nor
     * the backfill brings an old one back. Before the upgrade made `contact`, only a walk-in keeps one, in
     * `guest_info`, as in 3.4.
     *
     * @param array|null $contact     Normalised.
     * @param int|null   $customer_id
     * @return array
     */
    public static function columns( ?array $contact, ?int $customer_id ): array {
        if ( self::ready() ) {
            return [
                'contact'    => $contact,
                'guest_info' => null,
            ];
        }
        return $customer_id ? [] : [ 'guest_info' => $contact ];
    }

    /**
     * REST output: the resolved contact as `contact`, and for a walk-in as `guest_info` too, which 3.4 sent
     * only for a booking with no customer.
     *
     * @deprecated 3.5 The `guest_info` output alias is removed in v4; `contact` stays.
     * @param array|null $resolved    From resolve().
     * @param int|null   $customer_id
     * @return array{contact: array|null, guest_info: array|null}
     */
    public static function api_fields( $resolved, ?int $customer_id = null ): array {
        return [
            'contact'    => $resolved,
            'guest_info' => $customer_id ? null : $resolved,
        ];
    }
}
