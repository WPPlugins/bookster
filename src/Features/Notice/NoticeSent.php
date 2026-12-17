<?php
namespace Bookster\Features\Notice;

use Bookster\Features\Record\RecordSubjects;
use Bookster\Features\Record\RecordTypes;
use Bookster\Features\Runs\RunClaims;
use Bookster\Features\Runs\RunKind;
use Bookster\Features\Runs\RunStatus;
use Bookster\Features\Runs\RunStore;
use Bookster\Features\Runs\StepStatus;
use Bookster\Models\BookingModel;
use Bookster\Models\OrderModel;
use Bookster\Models\Runs\RunClaimModel;
use Bookster\Models\Runs\RunModel;
use Bookster\Models\Runs\RunStepModel;
use Bookster\Services\NoticeService;

/**
 * Notifications › Sent: notice runs and their send tries, as the owner reads them. Rows carry addresses,
 * statuses and errors, never a message body. Times are UTC, ISO 8601.
 *
 * @parity none — the admin reads the REST shape.
 */
class NoticeSent {

    /** Tried and refused, with another try to come. */
    public const RETRYING = 'retrying';

    public const STATUSES = [ NoticeRuns::SENT, self::RETRYING, NoticeRuns::FAILED, NoticeRuns::UNKNOWN, NoticeRuns::SKIPPED, NoticeRuns::PENDING ];

    public const EMAIL = 'email';
    public const SMS   = 'sms';

    public const LIMIT     = 25;
    public const MAX_LIMIT = 100;

    /** A resend's once-only key: each failed row is resent at most once; the resend is its own row. */
    private const RESEND_CLAIM = 'resend:';

    /** Kept past notice runs' 12-month retention, so a pruned run's claim never frees it early. */
    private const RESEND_CLAIM_DAYS = 400;

    /**
     * What a row shows.
     *
     * @param string      $run_status     RunStatus.
     * @param string|null $error          The run's error.
     * @param bool        $has_failed_try Whether a send try was refused.
     */
    public static function status_of( string $run_status, ?string $error, bool $has_failed_try ): string {
        $result = NoticeRuns::result_of( $run_status, $error );
        return NoticeRuns::PENDING === $result && $has_failed_try ? self::RETRYING : $result;
    }

    /**
     * @param string $status A NoticeSent status.
     */
    public static function can_resend( string $status ): bool {
        return in_array( $status, [ NoticeRuns::FAILED, NoticeRuns::UNKNOWN ], true );
    }

    /**
     * Email or SMS: reminder channels are `reminder_email` and `reminder_sms`.
     *
     * @param string $channel Channel id.
     */
    public static function medium_of( string $channel ): string {
        return self::SMS === $channel || '_' . self::SMS === substr( $channel, -4 ) ? self::SMS : self::EMAIL;
    }

    /** @param int $run_id */
    public static function resend_claim_key( int $run_id ): string {
        return self::RESEND_CLAIM . $run_id;
    }

    /**
     * Takes a run's resend key, so two clicks resend once.
     *
     * @param int $run_id
     */
    public static function claim_resend( int $run_id ): bool {
        return RunClaims::take(
            self::resend_claim_key( $run_id ),
            [
                'subject_type' => 'run',
                'subject_id'   => $run_id,
                'expires_at'   => gmdate( 'Y-m-d H:i:s', time() + self::RESEND_CLAIM_DAYS * DAY_IN_SECONDS ),
            ]
        );
    }

    /**
     * One row for the admin.
     *
     * @param object      $run     A `bookster_runs` row of kind notice.
     * @param object[]    $tries   Its send tries, oldest first.
     * @param array|null  $ref     type, id, label, appointment_id: the booking or order it was about.
     * @param bool        $resent  Whether it was resent already.
     * @param string|null $label   The notice's name.
     */
    public static function row_of( $run, array $tries, ?array $ref, bool $resent, ?string $label = null ): array {
        $scope   = is_array( $run->scope ) ? $run->scope : (array) json_decode( (string) $run->scope, true );
        $channel = (string) ( $scope['channel'] ?? '' );
        $notice  = (string) ( $scope['delivery']['notice'] ?? substr( (string) $run->workflow_key, strlen( NoticeRuns::WORKFLOW_PREFIX ) ) );
        $failed  = (bool) array_filter( $tries, fn( $t ) => StepStatus::FAILED === $t->status );
        $status  = self::status_of( (string) $run->status, $run->error, $failed );
        $last    = $tries ? end( $tries ) : null;
        $to      = null;
        $to_all  = [];
        foreach ( array_reverse( $tries ) as $try ) {
            $input = json_decode( (string) $try->input, true );
            if ( null === $to && null !== $try->recipient ) {
                $to = (string) $try->recipient;
            }
            if ( ! $to_all && ! empty( $input['to'] ) ) {
                $to_all = array_values( array_map( 'strval', (array) $input['to'] ) );
            }
        }
        $is_open = ! RunStatus::is_final( (string) $run->status );
        return [
            'run_id'     => (int) $run->run_id,
            'created_at' => self::iso( $run->created_at ),
            'notice'     => $notice,
            'label'      => $label ?? NoticeCatalog::label_of( $notice ),
            'recipient'  => (string) ( $scope['delivery']['recipient'] ?? '' ),
            'channel'    => $channel,
            'medium'     => self::medium_of( $channel ),
            'to'         => $to ?? ( $to_all[0] ?? null ),
            'to_all'     => $to_all,
            'status'     => $status,
            'next_try'   => $is_open ? self::iso( $run->wait_until ) : null,
            'error'      => null === $run->error ? ( $last && $last->error ? (string) $last->error : null ) : (string) $run->error,
            'is_resend'  => ! empty( $scope['resend'] ),
            'resent'     => $resent,
            'can_resend' => ! $resent && self::can_resend( $status ),
            'ref'        => $ref,
            'tries'      => array_map(
                fn( $t ) => [
                    'attempt'     => (int) $t->attempt,
                    'status'      => (string) $t->status,
                    'recipient'   => null === $t->recipient ? null : (string) $t->recipient,
                    'error'       => null === $t->error ? null : (string) $t->error,
                    'started_at'  => self::iso( $t->started_at ),
                    'finished_at' => self::iso( $t->finished_at ),
                ],
                $tries
            ),
        ];
    }

    /**
     * A page of rows, newest first.
     *
     * @param array $query search (a ref or part of an address), status, medium (email | sms), from and to
     *                     (site dates `Y-m-d`, inclusive), limit, offset.
     * @return array{data: array[], total: int}
     */
    public static function list( array $query ): array {
        global $wpdb;
        $limit  = min( self::MAX_LIMIT, max( 1, (int) ( $query['limit'] ?? self::LIMIT ) ) );
        $offset = max( 0, (int) ( $query['offset'] ?? 0 ) );
        $empty  = [
            'data'  => [],
            'total' => 0,
        ];
        if ( ! NoticeService::runs_ready() ) {
            return $empty;
        }
        $where = self::where_of( $query );
        $runs  = RunModel::get_tablename();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
        $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $runs r WHERE $where" );
        $rows  = $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM $runs r WHERE $where ORDER BY r.created_at DESC, r.run_id DESC LIMIT %d OFFSET %d", $limit, $offset )
        );
        // phpcs:enable
        return [
            'data'  => self::rows_of( $rows ),
            'total' => $total,
        ];
    }

    /**
     * Notices that went out or failed about the subjects, newest first: what a record's History shows.
     *
     * @param array<array{0: string, 1: int}> $subjects RecordSubjects::of().
     * @param int                             $limit
     * @return array{data: array[], total: int}
     */
    public static function of_subjects( array $subjects, int $limit ): array {
        global $wpdb;
        if ( ! NoticeService::runs_ready() ) {
            return [
                'data'  => [],
                'total' => 0,
            ];
        }
        $runs  = RunModel::get_tablename();
        $where = $wpdb->prepare( 'r.kind = %s AND r.status IN ( %s, %s ) AND ', RunKind::NOTICE, RunStatus::COMPLETED, RunStatus::FAILED ) . RecordSubjects::where( $subjects, 'r' );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
        $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $runs r WHERE $where" );
        $rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $runs r WHERE $where ORDER BY r.created_at DESC, r.run_id DESC LIMIT %d", $limit ) );
        // phpcs:enable
        return [
            'data'  => self::rows_of( $rows ),
            'total' => $total,
        ];
    }

    /**
     * @param int $run_id
     * @return array|null Null when no notice run has this id.
     */
    public static function get( int $run_id ): ?array {
        $run = RunStore::get( $run_id );
        if ( ! $run || RunKind::NOTICE !== $run->kind ) {
            return null;
        }
        return self::rows_of( [ $run ] )[0];
    }

    /**
     * The SQL condition on `r` for a query, escaped.
     *
     * @param array $query
     */
    private static function where_of( array $query ): string {
        global $wpdb;
        $steps = RunStepModel::get_tablename();
        $and   = [ $wpdb->prepare( 'r.kind = %s', RunKind::NOTICE ) ];

        $failed_try = $wpdb->prepare( "EXISTS ( SELECT 1 FROM $steps s WHERE s.run_id = r.run_id AND s.step_id = %s AND s.status = 'failed' )", NoticeRuns::SEND_STEP );
        $unknown    = $wpdb->prepare( 'COALESCE( r.error, %s ) LIKE %s OR COALESCE( r.error, %s ) LIKE %s', '', $wpdb->esc_like( NoticeRuns::UNKNOWN_ERROR ) . '%', '', $wpdb->esc_like( RunStore::STOPPED_ERROR ) . '%' );
        $open       = $wpdb->prepare( 'r.status IN ( %s, %s, %s )', RunStatus::QUEUED, RunStatus::WAITING, RunStatus::RUNNING );
        switch ( $query['status'] ?? '' ) {
            case NoticeRuns::SENT:
                $and[] = $wpdb->prepare( 'r.status = %s', RunStatus::COMPLETED );
                break;
            case NoticeRuns::SKIPPED:
                $and[] = $wpdb->prepare( 'r.status IN ( %s, %s )', RunStatus::SKIPPED, RunStatus::CANCELLED );
                break;
            case NoticeRuns::UNKNOWN:
                $and[] = $wpdb->prepare( 'r.status = %s', RunStatus::FAILED ) . " AND ( $unknown )";
                break;
            case NoticeRuns::FAILED:
                $and[] = $wpdb->prepare( 'r.status = %s', RunStatus::FAILED ) . " AND NOT ( $unknown )";
                break;
            case self::RETRYING:
                $and[] = "$open AND $failed_try";
                break;
            case NoticeRuns::PENDING:
                $and[] = "$open AND NOT $failed_try";
                break;
        }

        $medium = $query['medium'] ?? '';
        if ( in_array( $medium, [ self::EMAIL, self::SMS ], true ) ) {
            // medium_of() in SQL, by the channel's name, so a run from an add-on since removed still counts.
            $is_sms = "r.scope REGEXP '\"channel\":\"([a-z0-9_]*_)?sms\"'";
            $and[]  = self::SMS === $medium ? $is_sms : "NOT $is_sms";
        }

        $timezone = wp_timezone();
        foreach ( [
            'from' => [ '>=', '00:00:00' ],
            'to'   => [ '<', '00:00:00 +1 day' ],
        ] as $key => [ $op, $time ] ) {
            $date = (string) ( $query[ $key ] ?? '' );
            if ( ! self::is_date( $date ) ) {
                continue;
            }
            $utc   = ( new \DateTimeImmutable( "$date $time", $timezone ) )->setTimezone( new \DateTimeZone( 'UTC' ) );
            $and[] = $wpdb->prepare( "r.created_at $op %s", $utc->format( 'Y-m-d H:i:s' ) );
        }

        $search = trim( (string) ( $query['search'] ?? '' ) );
        if ( '' !== $search ) {
            // `input` holds every address of a try, copies too.
            $like  = '%' . $wpdb->esc_like( $search ) . '%';
            $or    = [ $wpdb->prepare( "EXISTS ( SELECT 1 FROM $steps s WHERE s.run_id = r.run_id AND ( s.recipient LIKE %s OR s.input LIKE %s ) )", $like, $like ) ];
            $found = RecordTypes::find_by_code( $search );
            if ( null !== $found ) {
                $or[] = RecordSubjects::where( RecordSubjects::of( $found['type'], $found['id'] ), 'r' );
            }
            $and[] = '( ' . implode( ' OR ', $or ) . ' )';
        }
        return implode( ' AND ', $and );
    }

    /**
     * @param string $date `Y-m-d`.
     */
    public static function is_date( string $date ): bool {
        return 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts ) && checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
    }

    /**
     * @param object[] $runs
     * @return array[]
     */
    private static function rows_of( array $runs ): array {
        global $wpdb;
        if ( ! $runs ) {
            return [];
        }
        $ids    = array_map( fn( $r ) => (int) $r->run_id, $runs );
        $in     = implode( ', ', $ids );
        $steps  = RunStepModel::get_tablename();
        $claims = RunClaimModel::get_tablename();
        $keys   = implode( ', ', array_map( fn( $id ) => "'" . self::resend_claim_key( $id ) . "'", $ids ) );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $tries  = $wpdb->get_results(
            $wpdb->prepare( "SELECT run_id, attempt, status, recipient, input, error, started_at, finished_at FROM $steps WHERE run_id IN ( $in ) AND step_id = %s ORDER BY run_id, attempt", NoticeRuns::SEND_STEP )
        );
        $resent = array_flip( $wpdb->get_col( "SELECT claim_key FROM $claims WHERE claim_key IN ( $keys )" ) );
        // phpcs:enable
        $by_run = [];
        foreach ( $tries as $try ) {
            $by_run[ (int) $try->run_id ][] = $try;
        }

        $scopes = [];
        foreach ( $runs as $run ) {
            $scopes[ (int) $run->run_id ] = (array) json_decode( (string) $run->scope, true );
        }
        $refs   = self::refs_of( $runs, $scopes );
        $labels = [];
        $out    = [];
        foreach ( $runs as $run ) {
            $id     = (int) $run->run_id;
            $notice = (string) ( $scopes[ $id ]['delivery']['notice'] ?? '' );
            if ( ! isset( $labels[ $notice ] ) ) {
                /**
                 * The name of a notice on Notifications › Sent; the reminder add-on names its reminders.
                 *
                 * @param string $label  Core's name, or the id for a notice core doesn't know.
                 * @param string $notice The notice or reminder id.
                 */
                $labels[ $notice ] = (string) apply_filters( 'bookster_notice_label', NoticeCatalog::label_of( $notice ), $notice );
            }
            $run->scope = $scopes[ $id ];
            $out[]      = self::row_of( $run, $by_run[ $id ] ?? [], $refs[ $id ] ?? null, isset( $resent[ self::resend_claim_key( $id ) ] ), $labels[ $notice ] );
        }
        return $out;
    }

    /**
     * The booking or order each run was about: an order notice shows the order, others their first booking.
     *
     * @param object[] $runs
     * @param array[]  $scopes Run id => decoded scope.
     * @return array<int, array{type: string, id: int, label: string, appointment_id: int|null}> By run id.
     */
    private static function refs_of( array $runs, array $scopes ): array {
        global $wpdb;
        $want = [];
        foreach ( $runs as $run ) {
            $id = (int) $run->run_id;
            if ( RecordTypes::ORDER === $run->subject_type ) {
                $want[ $id ] = [ RecordTypes::ORDER, (int) $run->subject_id ];
            } elseif ( ! empty( $scopes[ $id ]['delivery']['booking_ids'][0] ) ) {
                $want[ $id ] = [ RecordTypes::BOOKING, (int) $scopes[ $id ]['delivery']['booking_ids'][0] ];
            }
        }
        $ids = [
            RecordTypes::BOOKING => [],
            RecordTypes::ORDER   => [],
        ];
        foreach ( $want as [ $type, $record_id ] ) {
            $ids[ $type ][ $record_id ] = $record_id;
        }
        $found = [
            RecordTypes::BOOKING => [],
            RecordTypes::ORDER   => [],
        ];
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ( $ids[ RecordTypes::BOOKING ] ) {
            $table = BookingModel::get_tablename();
            foreach ( $wpdb->get_results( "SELECT booking_id, appointment_id, ref FROM $table WHERE booking_id IN ( " . implode( ', ', $ids[ RecordTypes::BOOKING ] ) . ' )' ) as $row ) {
                $found[ RecordTypes::BOOKING ][ (int) $row->booking_id ] = $row;
            }
        }
        if ( $ids[ RecordTypes::ORDER ] ) {
            $table = OrderModel::get_tablename();
            foreach ( $wpdb->get_results( "SELECT order_id, ref FROM $table WHERE order_id IN ( " . implode( ', ', $ids[ RecordTypes::ORDER ] ) . ' )' ) as $row ) {
                $found[ RecordTypes::ORDER ][ (int) $row->order_id ] = $row;
            }
        }
        // phpcs:enable
        $refs = [];
        foreach ( $want as $run_id => [ $type, $record_id ] ) {
            $row = $found[ $type ][ $record_id ] ?? null;
            // A deleted record still shows its id, so the row says what it was about.
            $refs[ $run_id ] = [
                'type'           => $type,
                'id'             => $record_id,
                'label'          => $row && $row->ref ? RecordTypes::display_ref( $type, (string) $row->ref ) : '#' . $record_id,
                'appointment_id' => $row && isset( $row->appointment_id ) ? (int) $row->appointment_id : null,
            ];
        }
        return $refs;
    }

    /**
     * @param string|null $utc UTC, as `Y-m-d H:i:s`.
     */
    private static function iso( ?string $utc ): ?string {
        return null === $utc ? null : str_replace( ' ', 'T', $utc ) . 'Z';
    }
}
