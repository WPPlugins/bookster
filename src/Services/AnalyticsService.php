<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AppointmentModel;
use Bookster\Models\ServiceModel;
use Bookster\Models\BookingModel;
use Bookster\Models\CustomerModel;
use Bookster\Models\AssignmentModel;
use Bookster\Models\AgentModel;
use Bookster\Models\TransactionLineModel;
use Bookster\Models\TransactionModel;
use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Enums\PaymentStatusEnum;
use Bookster\Features\Enums\TransactionStatusEnum;
use Bookster\Features\Enums\TransactionTypeEnum;
use Bookster\Features\Payment\Payable;

/**
 * AnalyticsService Service
 *
 * @method static AnalyticsService get_instance()
 */
class AnalyticsService extends BaseService {
    use SingletonTrait;

    /** @var AppointmentsService */
    private $appointments_service;
    /** @var CustomersService */
    private $customers_service;

    protected function __construct() {
        $this->appointments_service = AppointmentsService::get_instance();
        $this->customers_service    = CustomersService::get_instance();
    }

    public function query_performance_report( $from_datetime, $to_datetime, $agent_id ) {
        global $wpdb;
        $appt_tablename     = AppointmentModel::get_tablename();
        $booking_tablename  = BookingModel::get_tablename();
        $customer_tablename = CustomerModel::get_tablename();
        $assg_tablename     = AssignmentModel::get_tablename();

        $query =
        "SELECT
            COUNT(DISTINCT filtered.appointment_id) AS 'apptCount',
            COUNT(DISTINCT filtered.booking_id) AS 'bookingCount',
            COUNT(DISTINCT filtered.customer_id) AS 'customerCount',
            COALESCE(SUM(filtered.total_amount),0) AS 'revenue',
            (
                SELECT COUNT(DISTINCT customer_id)
                FROM $customer_tablename
                WHERE created_at BETWEEN %s AND %s
            ) AS 'newCustomerCount'
        FROM (
            SELECT appt.appointment_id, appt.service_id, booking.book_status, appt.datetime_start,
                booking.booking_id, booking.customer_id, booking.total_amount,
                (
                SELECT assignment.agent_id
                FROM $assg_tablename AS `assignment`
                WHERE appt.appointment_id = assignment.appointment_id
                LIMIT 1
                ) AS `agent_id`
            FROM $appt_tablename AS `appt`
            INNER JOIN $booking_tablename AS `booking`
                ON appt.appointment_id = booking.appointment_id
            WHERE booking.book_status IN ('pending', 'approved')
            AND appt.datetime_start BETWEEN %s AND %s
        ) AS filtered";
        $args  = [ $from_datetime, $to_datetime, $from_datetime, $to_datetime ];

        if ( null !== $agent_id ) {
            $query .= ' WHERE ' . self::sql_assigned_to( 'filtered.appointment_id' );
            $args[] = $agent_id;
        }

        $prepared_query = $wpdb->prepare( $query, $args );
        $report         = $wpdb->get_row( $prepared_query, ARRAY_A );
        return $this->cast_performance_report( $report ) + $this->query_money( $from_datetime, $to_datetime, $agent_id );
    }

    public function query_performance_intervals( $from_datetime, $to_datetime, $interval_step, $agent_id ) {
        global $wpdb;
        $appt_tablename    = AppointmentModel::get_tablename();
        $booking_tablename = BookingModel::get_tablename();
        $assg_tablename    = AssignmentModel::get_tablename();

        if ( 'hour' === $interval_step ) {
            $interval_select = "HOUR(filtered.datetime_start) AS 'intervalLabel', ";
        } else {
            $interval_select = "DATE(filtered.datetime_start) AS 'intervalLabel', ";
        }

        $query =
        "SELECT $interval_select
            COUNT(DISTINCT filtered.appointment_id) AS 'subtotalApptCount',
            COUNT(DISTINCT filtered.booking_id) AS 'subtotalBookingCount',
            COUNT(DISTINCT filtered.customer_id) AS 'subtotalCustomerCount',
            COALESCE(SUM(filtered.total_amount),0) AS 'subtotalRevenue'
        FROM (
            SELECT appt.appointment_id, appt.service_id, booking.book_status, appt.datetime_start,
                appt.abs_min_start, appt.abs_min_end,
                booking.booking_id, booking.customer_id, booking.total_amount,
                (
                SELECT assignment.agent_id
                FROM $assg_tablename AS `assignment`
                WHERE appt.appointment_id = assignment.appointment_id
                LIMIT 1
                ) AS `agent_id`
            FROM $appt_tablename AS `appt`
            INNER JOIN $booking_tablename AS `booking`
                ON appt.appointment_id = booking.appointment_id
            WHERE booking.book_status IN ('pending', 'approved')
            AND appt.datetime_start BETWEEN %s AND %s
        ) AS filtered";
        $args  = [ $from_datetime, $to_datetime ];

        $where = [];
        if ( null !== $agent_id ) {
            $where[] = self::sql_assigned_to( 'filtered.appointment_id' );
            $args[]  = $agent_id;
        }
        // An all-day appointment has no hour; it counts in day intervals only.
        if ( 'hour' === $interval_step ) {
            $where[] = 'NOT ' . AppointmentModel::sql_is_all_day( 'filtered' );
        }
        if ( ! empty( $where ) ) {
            $query .= ' WHERE ' . implode( ' AND ', $where );
        }

        if ( 'hour' === $interval_step ) {
            $query .= ' GROUP BY HOUR(filtered.datetime_start) ORDER BY HOUR(filtered.datetime_start) ASC';
        } else {
            $query .= ' GROUP BY DATE(filtered.datetime_start) ORDER BY DATE(filtered.datetime_start) ASC';
        }

        $prepared_query = $wpdb->prepare( $query, $args );
        $intervals      = $wpdb->get_results( $prepared_query, ARRAY_A );
        $received       = $this->query_received_intervals( $from_datetime, $to_datetime, $interval_step, $agent_id );
        return array_map(
            function ( $interval ) use ( $received ) {
                $interval['subtotalReceived'] = $received[ $interval['intervalLabel'] ] ?? 0.0;
                return $interval;
            },
            $this->cast_performance_intervals( $intervals, $from_datetime, $to_datetime, $interval_step )
        );
    }

    /**
     * Money for a site-time range: Received (lines and unbooked rows by when they were written, net of
     * refunds), Refunds (as a positive amount) and Due (still to pay on approved bookings whose appointment
     * is in the range). `receivedFrom` is the ledger's start in site time when the range starts before it.
     *
     * @param string   $from_datetime Site time `Y-m-d H:i:s`.
     * @param string   $to_datetime   Site time, inclusive.
     * @param int|null $agent_id      Only money of bookings assigned to this agent; no package sales.
     * @return array{received: float, refunds: float, due: float, receivedFrom: string|null}
     */
    public function query_money( $from_datetime, $to_datetime, $agent_id ): array {
        $from_ts  = self::site_timestamp( $from_datetime );
        $received = 0;
        $refunds  = 0;
        foreach ( $this->query_received_buckets( $from_ts, self::site_timestamp( $to_datetime ), $agent_id ) as $bucket ) {
            $received += $bucket['received'];
            $refunds  += $bucket['refunds'];
        }

        $since = $this->ledger_since_timestamp();
        return [
            'received'     => round( $received / 100, 2 ),
            'refunds'      => round( -$refunds / 100, 2 ),
            'due'          => $this->query_due( $from_datetime, $to_datetime, $agent_id ),
            'receivedFrom' => null !== $since && $from_ts < $since ? wp_date( 'Y-m-d H:i:s', $since ) : null,
        ];
    }

    /**
     * Received per interval, keyed like `intervalLabel`: the site-time hour (int) or date.
     *
     * @param string   $from_datetime
     * @param string   $to_datetime
     * @param string   $interval_step `hour` or `day`.
     * @param int|null $agent_id
     * @return array<int|string, float>
     */
    public function query_received_intervals( $from_datetime, $to_datetime, $interval_step, $agent_id ): array {
        $tz     = wp_timezone();
        $format = 'hour' === $interval_step ? 'G' : 'Y-m-d';
        $minor  = [];
        foreach ( $this->query_received_buckets( self::site_timestamp( $from_datetime ), self::site_timestamp( $to_datetime ), $agent_id ) as $bucket ) {
            $label = ( new \DateTimeImmutable( '@' . $bucket['start'] ) )->setTimezone( $tz )->format( $format );
            $label = 'hour' === $interval_step ? (int) $label : $label;

            $minor[ $label ] = ( $minor[ $label ] ?? 0 ) + $bucket['received'];
        }
        return array_map(
            function ( $amount ) {
                return round( $amount / 100, 2 );
            },
            $minor
        );
    }

    /**
     * Signed money in minor units per 15-minute bucket, the finest step any timezone offset needs, so
     * callers can group by site-time hour or day. Lines carry booking money; payments and refunds for
     * records with no bookings (a package sale) have no lines and count by their row. Package credit
     * paying a booking is skipped: that money was counted when the package sold.
     *
     * @param int      $from_ts
     * @param int      $to_ts   Inclusive.
     * @param int|null $agent_id
     * @return array<array{start: int, received: int, refunds: int}>
     */
    private function query_received_buckets( int $from_ts, int $to_ts, $agent_id ): array {
        global $wpdb;
        $lines_table = TransactionLineModel::get_tablename();
        $tx_table    = TransactionModel::get_tablename();

        // TIMESTAMP columns: UNIX_TIMESTAMP() reads the stored UTC value, whatever the connection's time zone.
        $line_rows = "SELECT UNIX_TIMESTAMP(l.created_at) AS ts, l.amount, t.transaction_type AS kind
            FROM $lines_table AS l
            INNER JOIN $tx_table AS t ON t.transaction_id = l.transaction_id";
        $args      = [];
        if ( null !== $agent_id ) {
            $booking_tablename = BookingModel::get_tablename();
            $line_rows        .= " INNER JOIN $booking_tablename AS b ON " . TransactionLineModel::OF_BOOKING
                . ' WHERE ' . self::sql_assigned_to( 'b.appointment_id' ) . ' AND';
            $args[]            = $agent_id;
        } else {
            $line_rows .= ' WHERE';
        }
        $line_rows .= ' t.payment_gateway <> %s AND UNIX_TIMESTAMP(l.created_at) BETWEEN %d AND %d';
        array_push( $args, PaymentGatewayEnum::PACKAGE, $from_ts, $to_ts );

        $rows = $line_rows;
        if ( null === $agent_id ) {
            $rows .= " UNION ALL
                SELECT UNIX_TIMESTAMP(t.created_at) AS ts, t.amount, t.transaction_type AS kind
                FROM $tx_table AS t
                WHERE t.payable_type NOT IN (%s, %s) AND t.payment_gateway <> %s
                AND (
                    ( t.transaction_type = %s AND t.transaction_status = %s )
                    OR ( t.transaction_type = %s AND t.transaction_status IN (%s, %s) )
                )
                AND UNIX_TIMESTAMP(t.created_at) BETWEEN %d AND %d";
            array_push(
                $args,
                Payable::BOOKING,
                Payable::ORDER,
                PaymentGatewayEnum::PACKAGE,
                TransactionTypeEnum::PAYMENT,
                TransactionStatusEnum::SUCCEEDED,
                TransactionTypeEnum::REFUND,
                TransactionStatusEnum::PROCESSING,
                TransactionStatusEnum::SUCCEEDED,
                $from_ts,
                $to_ts
            );
        }//end if

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT FLOOR(m.ts / 900) * 900 AS bucket_start,
                    SUM(m.amount * 100) AS received,
                    SUM(CASE WHEN m.kind = %s THEN m.amount * 100 ELSE 0 END) AS refunds
                FROM ( $rows ) AS m
                GROUP BY bucket_start",
                array_merge( [ TransactionTypeEnum::REFUND ], $args )
            ),
            ARRAY_A
        );
        // phpcs:enable
        $this->validate_wpdb_query( 'Reading Received Revenue' );

        return array_map(
            function ( $row ) {
                return [
                    'start'    => (int) $row['bucket_start'],
                    'received' => (int) round( (float) $row['received'] ),
                    'refunds'  => (int) round( (float) $row['refunds'] ),
                ];
            },
            (array) $results
        );
    }

    /**
     * Rows on appointments assigned to the agent, any assignment; takes one `%d` argument, the agent id.
     *
     * @param string $appointment_column
     */
    private static function sql_assigned_to( string $appointment_column ): string {
        $assg_tablename = AssignmentModel::get_tablename();
        return "EXISTS ( SELECT 1 FROM $assg_tablename AS a WHERE a.appointment_id = $appointment_column AND a.agent_id = %d )";
    }

    /**
     * Unpaid balance on approved bookings whose appointment is in the range; it reads the booking columns,
     * so bookings from before the ledger count too. A refund never makes money owed: each booking owes its
     * total less what it received (`PaymentApplierService::due`), and refunded bookings owe nothing.
     *
     * @param string   $from_datetime
     * @param string   $to_datetime
     * @param int|null $agent_id
     */
    private function query_due( $from_datetime, $to_datetime, $agent_id ): float {
        global $wpdb;
        $appt_tablename    = AppointmentModel::get_tablename();
        $booking_tablename = BookingModel::get_tablename();

        $refunded = BookingModel::refunded_sql( 'booking' );
        $query    = "SELECT COALESCE(SUM(GREATEST(booking.total_amount - booking.paid_amount - $refunded, 0)), 0)
            FROM $booking_tablename AS booking
            INNER JOIN $appt_tablename AS appt ON appt.appointment_id = booking.appointment_id
            WHERE booking.book_status = %s AND booking.payment_status IN (%s, %s)
            AND appt.datetime_start BETWEEN %s AND %s";
        $args     = [ BookStatusEnum::APPROVED, PaymentStatusEnum::UNPAID, PaymentStatusEnum::INCOMPLETE, $from_datetime, $to_datetime ];
        if ( null !== $agent_id ) {
            $query .= ' AND ' . self::sql_assigned_to( 'appt.appointment_id' );
            $args[] = $agent_id;
        }

        $due = $wpdb->get_var( $wpdb->prepare( $query, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $this->validate_wpdb_query( 'Reading Due' );
        return round( (float) $due, 2 );
    }

    /** The ledger's start as a Unix timestamp; it was saved on the database's clock. */
    private function ledger_since_timestamp(): ?int {
        global $wpdb;
        $since = get_option( TransactionLineModel::SINCE_OPTION );
        if ( false === $since || '' === (string) $since ) {
            return null;
        }
        $ts = $wpdb->get_var( $wpdb->prepare( 'SELECT UNIX_TIMESTAMP(%s)', (string) $since ) );
        return null === $ts ? null : (int) $ts;
    }

    /**
     * @param string $datetime `Y-m-d H:i:s` in site time.
     */
    private static function site_timestamp( string $datetime ): int {
        return ( new \DateTimeImmutable( $datetime, wp_timezone() ) )->getTimestamp();
    }

    public function query_leaderboard_agents( $from_datetime, $to_datetime, $prev_from_datetime, $prev_to_datetime ) {
        global $wpdb;
        $appt_tablename    = AppointmentModel::get_tablename();
        $booking_tablename = BookingModel::get_tablename();
        $assg_tablename    = AssignmentModel::get_tablename();
        $agent_tablename   = AgentModel::get_tablename();

        $query =
        "SELECT agent.agent_id as 'id', CONCAT(agent.first_name, ' ', agent.last_name) as 'name',
            COUNT(DISTINCT filtered.appointment_id) AS 'currentApptCount',
            COUNT(DISTINCT filtered.booking_id) AS 'currentBookingCount',
            COUNT(DISTINCT filtered.customer_id) AS 'currentCustomerCount',
            COALESCE(SUM(filtered.total_amount),0) AS 'currentRevenue',

            (
                SELECT JSON_OBJECT(
                    'apptCount', COUNT(DISTINCT prevAppt.appointment_id),
                    'bookingCount', COUNT(DISTINCT prevBooking.booking_id),
                    'customerCount', COUNT(DISTINCT prevBooking.customer_id),
                    'revenue', COALESCE(SUM(prevBooking.total_amount),0)
                )
                FROM $appt_tablename AS `prevAppt`
                INNER JOIN $booking_tablename AS `prevBooking`
                    ON prevAppt.appointment_id = prevBooking.appointment_id
                    AND prevBooking.book_status IN ('pending', 'approved')
                WHERE prevAppt.datetime_start BETWEEN  %s AND %s
                    AND EXISTS(
                        SELECT prevAssignment.agent_id
                        FROM $assg_tablename AS `prevAssignment`
                        WHERE prevAppt.appointment_id = prevAssignment.appointment_id
                        AND prevAssignment.agent_id = agent.agent_id
                    )
            ) AS 'previous'

        FROM (
            SELECT appt.appointment_id, appt.service_id, booking.book_status, appt.datetime_start,
                booking.booking_id, booking.customer_id, booking.total_amount,
                (
                SELECT assignment.agent_id
                FROM $assg_tablename AS `assignment`
                WHERE appt.appointment_id = assignment.appointment_id
                LIMIT 1
                ) AS `agent_id`
            FROM $appt_tablename AS `appt`
            INNER JOIN $booking_tablename AS `booking`
                ON appt.appointment_id = booking.appointment_id
                AND booking.book_status IN ('pending', 'approved')
            WHERE appt.datetime_start BETWEEN %s AND %s
        ) AS filtered
        INNER JOIN $agent_tablename AS `agent`
            ON filtered.agent_id = agent.agent_id
        GROUP BY agent.agent_id
        ORDER BY currentRevenue DESC";
        $args  = [ $prev_from_datetime, $prev_to_datetime, $from_datetime, $to_datetime ];

        $prepared_query   = $wpdb->prepare( $query, $args );
        $leaderboard_rows = $wpdb->get_results( $prepared_query, ARRAY_A );
        return $this->cast_leaderboard_report( $leaderboard_rows );
    }

    public function query_leaderboard_services( $from_datetime, $to_datetime, $prev_from_datetime, $prev_to_datetime ) {
        global $wpdb;
        $appt_tablename    = AppointmentModel::get_tablename();
        $booking_tablename = BookingModel::get_tablename();
        $assg_tablename    = AssignmentModel::get_tablename();
        $service_tablename = ServiceModel::get_tablename();

        $query =
        "SELECT service.service_id as 'id', service.name as 'name',
            COUNT(DISTINCT filtered.appointment_id) AS 'currentApptCount',
            COUNT(DISTINCT filtered.booking_id) AS 'currentBookingCount',
            COUNT(DISTINCT filtered.customer_id) AS 'currentCustomerCount',
            COALESCE(SUM(filtered.total_amount),0) AS 'currentRevenue',

            (
                SELECT JSON_OBJECT(
                    'apptCount', COUNT(DISTINCT prevAppt.appointment_id),
                    'bookingCount', COUNT(DISTINCT prevBooking.booking_id),
                    'customerCount', COUNT(DISTINCT prevBooking.customer_id),
                    'revenue', COALESCE(SUM(prevBooking.total_amount),0)
                )
                FROM $appt_tablename AS `prevAppt`
                INNER JOIN $booking_tablename AS `prevBooking`
                    ON prevAppt.appointment_id = prevBooking.appointment_id
                    AND prevBooking.book_status IN ('pending', 'approved')
                WHERE prevAppt.datetime_start BETWEEN  %s AND %s
                    AND prevAppt.service_id = service.service_id
            ) AS 'previous'

        FROM (
            SELECT appt.appointment_id, appt.service_id, appt.datetime_start, booking.book_status,
                booking.booking_id, booking.customer_id, booking.total_amount,
                (
                SELECT assignment.agent_id
                FROM $assg_tablename AS `assignment`
                WHERE appt.appointment_id = assignment.appointment_id
                LIMIT 1
                ) AS `agent_id`
            FROM $appt_tablename AS `appt`
            INNER JOIN $booking_tablename AS `booking`
                ON appt.appointment_id = booking.appointment_id
                AND booking.book_status IN ('pending', 'approved')
            WHERE appt.datetime_start BETWEEN %s AND %s
        ) AS filtered
        INNER JOIN $service_tablename AS `service`
            ON filtered.service_id = service.service_id
        GROUP BY service.service_id
        ORDER BY currentRevenue DESC";
        $args  = [ $prev_from_datetime, $prev_to_datetime, $from_datetime, $to_datetime ];

        $prepared_query   = $wpdb->prepare( $query, $args );
        $leaderboard_rows = $wpdb->get_results( $prepared_query, ARRAY_A );
        return $this->cast_leaderboard_report( $leaderboard_rows );
    }

    private function cast_performance_report( $report ) {
        $report['apptCount']        = (int) $report['apptCount'];
        $report['bookingCount']     = (int) $report['bookingCount'];
        $report['customerCount']    = (int) $report['customerCount'];
        $report['revenue']          = floatval( $report['revenue'] );
        $report['newCustomerCount'] = (int) $report['newCustomerCount'];
        return $report;
    }

    private function cast_performance_intervals( $intervals, $from_datetime, $to_datetime, $interval_step ) {
        foreach ( $intervals as $index => $interval ) {
            if ( 'hour' === $interval_step ) {
                $intervals[ $index ]['intervalLabel'] = (int) $interval['intervalLabel'];
            }
            $intervals[ $index ]['subtotalApptCount']     = (int) $interval['subtotalApptCount'];
            $intervals[ $index ]['subtotalBookingCount']  = (int) $interval['subtotalBookingCount'];
            $intervals[ $index ]['subtotalCustomerCount'] = (int) $interval['subtotalCustomerCount'];
            $intervals[ $index ]['subtotalRevenue']       = floatval( $interval['subtotalRevenue'] );
        }

        $filled_intervals = [];
        if ( 'hour' === $interval_step ) {
            // fill 24 hours
            for ( $i = 0; $i < 24; $i++ ) {
                $interval_label = $i;
                $found          = false;
                foreach ( $intervals as $interval ) {
                    if ( $interval_label === $interval['intervalLabel'] ) {
                        $filled_intervals[] = $interval;
                        $found              = true;
                        break;
                    }
                }
                if ( ! $found ) {
                    $filled_intervals[] = [
                        'intervalLabel'         => $interval_label,
                        'subtotalApptCount'     => 0,
                        'subtotalBookingCount'  => 0,
                        'subtotalCustomerCount' => 0,
                        'subtotalRevenue'       => 0.0,
                    ];
                }
            }//end for
        } else {
            // fill each date
            $from_date    = new \DateTime( $from_datetime );
            $to_date      = new \DateTime( $to_datetime );
            $day_interval = new \DateInterval( 'P1D' );
            $period       = new \DatePeriod( $from_date, $day_interval, $to_date );
            foreach ( $period as $date ) {
                $interval_label = $date->format( 'Y-m-d' );
                $found          = false;
                foreach ( $intervals as $interval ) {
                    if ( $interval_label === $interval['intervalLabel'] ) {
                        $filled_intervals[] = $interval;
                        $found              = true;
                        break;
                    }
                }
                if ( ! $found ) {
                    $filled_intervals[] = [
                        'intervalLabel'         => $interval_label,
                        'subtotalApptCount'     => 0,
                        'subtotalBookingCount'  => 0,
                        'subtotalCustomerCount' => 0,
                        'subtotalRevenue'       => 0.0,
                    ];
                }
            }//end foreach
        }//end if

        return $filled_intervals;
    }

    private function cast_leaderboard_report( $leaderboard_rows ) {
        foreach ( $leaderboard_rows as $index => $leaderboard_row ) {
            $leaderboard_rows[ $index ]['id']                   = (int) $leaderboard_row['id'];
            $leaderboard_rows[ $index ]['currentApptCount']     = (int) $leaderboard_row['currentApptCount'];
            $leaderboard_rows[ $index ]['currentBookingCount']  = (int) $leaderboard_row['currentBookingCount'];
            $leaderboard_rows[ $index ]['currentCustomerCount'] = (int) $leaderboard_row['currentCustomerCount'];
            $leaderboard_rows[ $index ]['currentRevenue']       = floatval( $leaderboard_row['currentRevenue'] );
            $leaderboard_rows[ $index ]['previous']             = json_decode( $leaderboard_row['previous'], true );
        }

        return $leaderboard_rows;
    }
}
