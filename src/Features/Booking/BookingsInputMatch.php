<?php
namespace Bookster\Features\Booking;

use Bookster\Features\Errors\InvalidArgumentException;

/**
 * Which existing booking each booking input writes to — no WP calls, no DB access.
 *
 * An input with `booking_id` updates that booking. Otherwise a registered customer's input
 * updates that customer's booking, and every other input (guests included) is a new booking.
 *
 * @parity none — server-only write rule.
 */
class BookingsInputMatch {

    /**
     * @param array<int, int|null> $existing booking_id => customer_id of the appointment's bookings.
     * @param array                $inputs   Booking inputs.
     * @return array<int, array{booking_id: int|null, input: array}> One entry per input, in order;
     *                                                               null booking_id inserts. `booking_id` is removed from each input.
     * @throws InvalidArgumentException When a booking_id is not one of $existing, changes its customer, or two inputs target one booking.
     */
    public static function plan( array $existing, array $inputs ): array {
        $existing = array_map( [ self::class, 'customer_id_of' ], $existing );
        $plan     = [];
        $taken    = [];

        foreach ( array_values( $inputs ) as $index => $input ) {
            $plan[ $index ] = [
                'booking_id' => null,
                'input'      => $input,
            ];
            if ( ! array_key_exists( 'booking_id', $input ) ) {
                continue;
            }
            unset( $plan[ $index ]['input']['booking_id'] );
            if ( null === $input['booking_id'] ) {
                continue;
            }
            $booking_id = is_numeric( $input['booking_id'] ) ? (int) $input['booking_id'] : 0;
            if ( ! array_key_exists( $booking_id, $existing ) ) {
                throw new InvalidArgumentException( 'Booking ' . (int) $booking_id . ' is not part of this appointment.' );
            }
            // Booking metas are keyed by appointment + customer, so a new customer is a new booking.
            if ( array_key_exists( 'customer_id', $input ) && self::customer_id_of( $input['customer_id'] ) !== $existing[ $booking_id ] ) {
                throw new InvalidArgumentException( 'The customer of booking ' . (int) $booking_id . ' cannot change. Delete it and add a new booking.' );
            }
            self::take( $taken, $booking_id );
            $plan[ $index ]['booking_id'] = $booking_id;
        }//end foreach

        foreach ( $plan as $index => $entry ) {
            if ( null !== $entry['booking_id'] ) {
                continue;
            }
            $customer_id = self::customer_id_of( $entry['input']['customer_id'] ?? null );
            if ( null === $customer_id ) {
                continue;
            }
            $booking_id = array_search( $customer_id, $existing, true );
            if ( false === $booking_id ) {
                continue;
            }
            self::take( $taken, (int) $booking_id );
            $plan[ $index ]['booking_id'] = (int) $booking_id;
        }

        return $plan;
    }

    /**
     * @param mixed $customer_id
     * @return int|null
     */
    public static function customer_id_of( $customer_id ): ?int {
        return is_numeric( $customer_id ) && (int) $customer_id > 0 ? (int) $customer_id : null;
    }

    /**
     * @param int[] $taken
     * @param int   $booking_id
     * @throws InvalidArgumentException When the booking is already taken.
     */
    private static function take( array &$taken, int $booking_id ): void {
        if ( in_array( $booking_id, $taken, true ) ) {
            throw new InvalidArgumentException( 'Booking ' . (int) $booking_id . ' is sent more than once.' );
        }
        $taken[] = $booking_id;
    }
}
