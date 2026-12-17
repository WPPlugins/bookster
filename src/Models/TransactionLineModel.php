<?php
namespace Bookster\Models;

use Bookster\Features\Utils\Decimal;
use Bookster\Models\Database\DataModel;

/**
 * The part of a money row that reached one booking, signed like its row. Written only by
 * PaymentApplierService, in the DB transaction that moves the booking's `paid_amount` by the same amount.
 *
 * @property int    $line_id
 * @property int    $transaction_id
 * @property int    $booking_id
 * @property string $amount Decimal, signed.
 * @property string $created_at
 */
class TransactionLineModel extends DataModel {

    const TABLE = 'bookster_transaction_lines';

    /** When the ledger schema was found in place, on the database's clock; bookings from before it have no full lines. */
    const SINCE_OPTION = 'bookster_ledger_since';

    /**
     * Joins line `l` to its booking `b`. Lines older than the booking belong to a deleted one whose id was
     * reused: MySQL 5.7 resets AUTO_INCREMENT to MAX(id) + 1 on restart.
     */
    const OF_BOOKING = 'l.booking_id = b.booking_id AND l.created_at >= b.created_at';

    protected $primary_key = 'line_id';
    protected $properties  = [
        'line_id',
        'transaction_id',
        'booking_id',
        'amount',
        'created_at',
    ];

    protected static $keywords = [];

    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $tablename       = static::get_tablename();

        return "CREATE TABLE $tablename (
            line_id bigint(20) unsigned NOT NULL auto_increment,
            transaction_id bigint(20) unsigned NOT NULL,
            booking_id bigint(20) unsigned NOT NULL,
            amount decimal(13,2) NOT NULL,
            created_at timestamp NOT NULL default CURRENT_TIMESTAMP,
            PRIMARY KEY  (line_id),
            UNIQUE KEY transaction_booking_idx (transaction_id, booking_id),
            KEY booking_id_idx (booking_id)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'line_id',
        'transaction_id',
        'booking_id',
    ];

    /**
     * The upgrade made the table and columns. Until then, as when the plugin updates without an admin
     * request or the database refuses ALTER, payments are recorded as before 3.5: no type, payable or lines.
     */
    public static function ready(): bool {
        return false !== get_option( self::SINCE_OPTION );
    }

    /**
     * What the booking's lines add up to.
     *
     * @param int $booking_id
     * @return string Decimal string.
     */
    public static function sum_for_booking( int $booking_id ): string {
        global $wpdb;
        $table    = static::get_tablename();
        $bookings = BookingModel::get_tablename();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
        $sum = $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(l.amount), 0) FROM $table l JOIN $bookings b ON " . self::OF_BOOKING . ' WHERE b.booking_id = %d', $booking_id ) );
        return Decimal::from_string( (string) $sum )->to_string();
    }
}
