<?php
namespace Bookster\Services\Payments;

use Bookster\Features\Record\RecordTypes;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\BookingModel;
use Bookster\Models\TransactionLineModel;
use Bookster\Services\BaseService;

/**
 * Bookings whose paid amount is not the sum of their payment lines: something wrote the column outside
 * PaymentApplierService (a database edit, a restore, another plugin). It reports only; it never changes
 * an amount or blocks a checkout. Bookings from before the upgrade date have no full lines and are skipped,
 * and so are those of its first minutes: a request that loaded its options before the upgrade still writes
 * them as 3.4 did.
 *
 * @method static LedgerCheckService get_instance()
 */
class LedgerCheckService extends BaseService {
    use SingletonTrait;

    /**
     * @param int $limit
     * @return array<int, array{booking_id: int, ref: string, paid_amount: string, lines: string}> `ref` as
     *         people see it, `BK-…`, or `#id` for a booking without one yet.
     */
    public function drift( int $limit = 20 ): array {
        $since = get_option( TransactionLineModel::SINCE_OPTION );
        if ( false === $since ) {
            return [];
        }
        global $wpdb;
        $bookings = BookingModel::get_tablename();
        $lines    = TransactionLineModel::get_tablename();
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT b.booking_id, b.ref, b.paid_amount, COALESCE( SUM( l.amount ), 0 ) AS lines_sum
                FROM $bookings b
                LEFT JOIN $lines l ON " . TransactionLineModel::OF_BOOKING . '
                WHERE b.created_at >= %s + INTERVAL 10 MINUTE
                GROUP BY b.booking_id, b.ref, b.paid_amount
                HAVING b.paid_amount <> lines_sum
                ORDER BY b.booking_id
                LIMIT %d',
                (string) $since,
                $limit
            ),
            ARRAY_A
        );
        // phpcs:enable
        $this->validate_wpdb_query( 'Checking Payment Lines' );
        return array_map(
            function ( $row ) {
                return [
                    'booking_id'  => (int) $row['booking_id'],
                    'ref'         => null === $row['ref'] ? '#' . $row['booking_id'] : RecordTypes::display_ref( RecordTypes::BOOKING, (string) $row['ref'] ),
                    'paid_amount' => (string) $row['paid_amount'],
                    'lines'       => (string) $row['lines_sum'],
                ];
            },
            (array) $rows
        );
    }
}
