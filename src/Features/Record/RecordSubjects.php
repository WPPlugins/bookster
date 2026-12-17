<?php
namespace Bookster\Features\Record;

use Bookster\Models\BookingModel;

/**
 * The subjects that are about a record, so a read by subject finds rows filed under a related record: an
 * order's covers its bookings and their appointments, a booking's its appointment and order, an
 * appointment's its bookings and their orders.
 *
 * @parity none — reads the database.
 */
class RecordSubjects {

    /**
     * @param string $type booking | order | appointment.
     * @param int    $id
     * @return array<array{0: string, 1: int}> The record first, then the related ones, without repeats.
     */
    public static function of( string $type, int $id ): array {
        global $wpdb;
        $bookings = BookingModel::get_tablename();
        $subjects = [ [ $type, $id ] ];
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ( RecordTypes::BOOKING === $type ) {
            $row = $wpdb->get_row( $wpdb->prepare( "SELECT appointment_id, order_id FROM $bookings WHERE booking_id = %d", $id ) );
            if ( $row ) {
                $subjects[] = [ RecordTypes::APPOINTMENT, (int) $row->appointment_id ];
                if ( null !== $row->order_id ) {
                    $subjects[] = [ RecordTypes::ORDER, (int) $row->order_id ];
                }
            }
        } elseif ( RecordTypes::ORDER === $type ) {
            foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT booking_id, appointment_id FROM $bookings WHERE order_id = %d", $id ) ) as $row ) {
                $subjects[] = [ RecordTypes::BOOKING, (int) $row->booking_id ];
                $subjects[] = [ RecordTypes::APPOINTMENT, (int) $row->appointment_id ];
            }
        } elseif ( RecordTypes::APPOINTMENT === $type ) {
            foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT booking_id, order_id FROM $bookings WHERE appointment_id = %d", $id ) ) as $row ) {
                $subjects[] = [ RecordTypes::BOOKING, (int) $row->booking_id ];
                if ( null !== $row->order_id ) {
                    $subjects[] = [ RecordTypes::ORDER, (int) $row->order_id ];
                }
            }
        }//end if
        // phpcs:enable
        return self::unique( $subjects );
    }

    /**
     * The SQL condition matching any of the subjects, escaped; `0 = 1` for none.
     *
     * @param array<array{0: string, 1: int}> $subjects
     * @param string                          $alias Table alias of the `subject_type` and `subject_id` columns.
     */
    public static function where( array $subjects, string $alias ): string {
        global $wpdb;
        $ids = [];
        foreach ( $subjects as [ $type, $id ] ) {
            $ids[ $type ][] = (int) $id;
        }
        $or = [];
        foreach ( $ids as $type => $list ) {
            $or[] = $wpdb->prepare( "( $alias.subject_type = %s AND $alias.subject_id IN ( " . implode( ', ', $list ) . ' ) )', $type ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        }
        return $or ? '( ' . implode( ' OR ', $or ) . ' )' : '0 = 1';
    }

    /**
     * @param array<array{0: string, 1: int}> $subjects
     * @return array<array{0: string, 1: int}>
     */
    private static function unique( array $subjects ): array {
        $out = [];
        foreach ( $subjects as $subject ) {
            $out[ $subject[0] . ':' . $subject[1] ] = $subject;
        }
        return array_values( $out );
    }
}
