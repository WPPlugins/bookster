<?php
namespace Bookster\Features\Notice;

use Bookster\Features\Record\RecordTypes;
use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Services\RecordRefsService;

/**
 * The number tags in notices. `{appt_number}` and `{order_number}` render the booking's and order's ref
 * at send time, though saved text keeps them; `{booking_ref}` and `{order_ref}` are the same values
 * under their own names. Until a row has a ref, the old `#id` shows.
 */
class NoticeRefs {

    /**
     * Saved text says `#{appt_number}`, and a ref brings its own prefix. An order tag left empty for a
     * single booking leaves no stray `#` either.
     *
     * @param string $text
     */
    public static function without_hash( string $text ): string {
        return str_replace( [ '#{appt_number}', '#{order_number}' ], [ '{appt_number}', '{order_number}' ], $text );
    }

    /**
     * @param string|null $booking_code
     * @param int         $appointment_id What `{appt_number}` printed before refs.
     * @param string|null $order_code
     * @param int|null    $order_id       Null for a booking without an order.
     * @return array<string, string>
     */
    public static function values( ?string $booking_code, int $appointment_id, ?string $order_code, ?int $order_id ): array {
        $booking = null === $booking_code ? '#' . $appointment_id : RecordTypes::display_ref( RecordTypes::BOOKING, $booking_code );
        $order   = '';
        if ( null !== $order_id ) {
            $order = null === $order_code ? '#' . $order_id : RecordTypes::display_ref( RecordTypes::ORDER, $order_code );
        }
        return [
            '{appt_number}'  => $booking,
            '{booking_ref}'  => $booking,
            '{order_number}' => $order,
            '{order_ref}'    => $order,
        ];
    }

    /**
     * @param object $booking A BookingModel, or a booking from an appointment's list.
     * @param int    $appointment_id
     * @return array<string, string>
     */
    public static function of_booking( $booking, int $appointment_id ): array {
        // Read into locals: DataModel has no __isset, so `??` and empty() on an attribute always see it unset.
        $booking_id = (int) $booking->booking_id;
        $code       = $booking->ref;
        $order_id   = (int) $booking->order_id;
        if ( null === $code && $booking_id > 0 ) {
            $code = RecordRefsService::get_instance()->ensure( RecordTypes::BOOKING, $booking_id );
        }
        $order_id   = $order_id > 0 ? $order_id : null;
        $order_code = $booking->order_ref;
        if ( null === $order_code && null !== $order_id ) {
            $order_code = RecordRefsService::get_instance()->ensure( RecordTypes::ORDER, $order_id );
        }
        return self::values( $code, $appointment_id, $order_code, $order_id );
    }

    /**
     * For a notice about a whole appointment, such as a calendar event: one booking shows its ref, several
     * show how many people, since an appointment has no ref. Canceled bookings count only when all are.
     *
     * @param object[] $bookings
     * @param int      $appointment_id
     * @return array<string, string>
     */
    public static function of_appointment( array $bookings, int $appointment_id ): array {
        $attending = array_values(
            array_filter(
                $bookings,
                function ( $booking ) {
                    return BookStatusEnum::CANCELED !== $booking->book_status;
                }
            )
        );
        $bookings  = $attending ? $attending : $bookings;
        if ( 1 === count( $bookings ) ) {
            return self::of_booking( $bookings[0], $appointment_id );
        }
        if ( ! $bookings ) {
            return self::values( null, $appointment_id, null, null );
        }
        $people = 0;
        foreach ( $bookings as $booking ) {
            $seats   = (int) $booking->seats;
            $people += max( 1, $seats );
        }
        /* translators: %d: how many people booked one appointment. */
        $count = sprintf( _n( '%d person', '%d people', $people, 'bookster' ), $people );
        return array_merge(
            self::values( null, $appointment_id, null, null ),
            [
                '{appt_number}' => $count,
                '{booking_ref}' => $count,
            ]
        );
    }
}
