<?php
namespace Bookster\Features\Booking;

use Bookster\Features\Runs\Backfill;
use Bookster\Models\BookingModel;

/**
 * Copies `guest_info` into `contact` on walk-ins from before 3.5 that have none, keeping `updated_at`. A booking
 * with a customer is skipped: 3.4 left a walk-in's `guest_info` behind when staff picked a customer for it.
 *
 * @parity none
 */
class ContactBackfill extends Backfill {

    /**
     * @param array $handlers The `bookster_run_handlers` map.
     * @return array
     */
    public static function register( array $handlers ): array {
        return $handlers + [ BookingContact::BACKFILL => self::class ];
    }

    protected function table(): string {
        return BookingModel::get_tablename();
    }

    protected function key(): string {
        return 'booking_id';
    }

    /** @param int[] $ids */
    protected function fill( array $ids ) {
        global $wpdb;
        $table = $this->table();
        $list  = implode( ',', array_map( 'intval', $ids ) );
        // `updated_at = updated_at` stops ON UPDATE CURRENT_TIMESTAMP stamping a copy as an edit.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query( "UPDATE `$table` SET contact = guest_info, updated_at = updated_at WHERE booking_id IN ( $list ) AND customer_id IS NULL AND contact IS NULL AND guest_info IS NOT NULL" );
    }
}
