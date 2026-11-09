<?php
namespace Bookster\Features\Booking;

use Bookster\Features\Errors\InvalidArgumentException;

/** Contact details stored on a booking that has no customer record (`guest_info`). */
class GuestInfo {

    public const FIELDS = [ 'first_name', 'last_name', 'email', 'phone' ];

    /**
     * Keeps only the known fields, as strings. An invalid email and a phone that is only a
     * dial code (what an untouched phone input submits) are blanked.
     *
     * @param mixed $guest_info
     * @return array{first_name: string, last_name: string, email: string, phone: string}|null Null when nothing is left.
     */
    public static function normalize( $guest_info ) {
        if ( ! is_array( $guest_info ) ) {
            return null;
        }

        $clean = [];
        foreach ( self::FIELDS as $field ) {
            $value           = $guest_info[ $field ] ?? '';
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
     * @param array $input A booking input; `guest_info` is normalised only when sent.
     * @return array
     */
    public static function normalize_input( array $input ): array {
        if ( array_key_exists( 'guest_info', $input ) ) {
            $input['guest_info'] = self::normalize( $input['guest_info'] );
        }
        return $input;
    }

    /**
     * @param mixed $bookings_input `bookingsInput` from a request.
     * @return array Each input with `guest_info` normalised and an empty `customer_id` as null.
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
}
