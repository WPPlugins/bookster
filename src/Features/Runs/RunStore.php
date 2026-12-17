<?php
namespace Bookster\Features\Runs;

use Bookster\Models\Runs\RunClaimModel;
use Bookster\Models\Runs\RunModel;
use Bookster\Models\Runs\RunStepModel;

/**
 * Every SQL statement on `bookster_runs`. A process owns a run only while its `claim_token` is on the row:
 * claims and moves are single UPDATEs guarded by the status read, so of two processes only the one whose
 * UPDATE changed the row goes on. Times are UTC.
 */
class RunStore {

    /**
     * @param array $run Columns of `bookster_runs`. `kind` is required; `status` is queued (default) or
     *                   waiting, `wait_until` defaults to now.
     * @return int The new run's id.
     */
    public static function create( array $run ): int {
        global $wpdb;
        $now = self::now();
        $run = array_merge(
            [
                'status'     => RunStatus::QUEUED,
                'actor_type' => ActorType::SYSTEM,
                'wait_until' => $now,
            ],
            RunModel::pick_properties( $run ),
            [
                'created_at'  => $now,
                'claim_token' => null,
                'claimed_at'  => null,
                'started_at'  => null,
                'finished_at' => null,
            ]
        );
        unset( $run['run_id'] );
        if ( ! in_array( $run['kind'] ?? null, RunKind::all(), true ) ) {
            throw new \InvalidArgumentException( esc_html( 'Unknown run kind: ' . ( $run['kind'] ?? '' ) ) );
        }
        if ( ! in_array( $run['actor_type'], ActorType::all(), true ) ) {
            throw new \InvalidArgumentException( esc_html( 'Unknown actor type: ' . $run['actor_type'] ) );
        }
        if ( ! in_array( $run['status'], RunStatus::DUE, true ) ) {
            throw new \InvalidArgumentException( esc_html( 'A run starts queued or waiting, not ' . $run['status'] ) );
        }
        // Always encoded, so a string position reads back as that string.
        foreach ( [ 'position', 'scope' ] as $json ) {
            if ( isset( $run[ $json ] ) ) {
                $run[ $json ] = wp_json_encode( $run[ $json ] );
            }
        }
        if ( ! $wpdb->insert( RunModel::get_tablename(), $run ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            throw new \RuntimeException( esc_html( 'Creating a run: ' . $wpdb->last_error ) );
        }
        return (int) $wpdb->insert_id;
    }

    /**
     * Takes one due run for the process holding `$token`. False when it isn't due or another process took it.
     *
     * @param int    $run_id
     * @param string $token  The claiming process's token.
     */
    public static function claim( int $run_id, string $token ): bool {
        global $wpdb;
        $table = RunModel::get_tablename();
        $now   = self::now();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $changed = $wpdb->query(
            $wpdb->prepare(
                "UPDATE $table SET " . self::CLAIM_SET . '
                WHERE run_id = %d AND status IN ( %s, %s ) AND wait_until <= %s',
                RunStatus::RUNNING,
                $token,
                $now,
                $now,
                $run_id,
                RunStatus::QUEUED,
                RunStatus::WAITING,
                $now
            )
        );
        if ( false === $changed ) {
            throw new \RuntimeException( esc_html( 'Claiming a run: ' . $wpdb->last_error ) );
        }
        return 1 === $changed;
    }

    /**
     * Claims up to `$limit` due runs of one kind: queued first, then waiting, each oldest due first, read in
     * `due_idx` order. Each run is claimed by its own UPDATE on the primary key: one UPDATE over the index
     * range deadlocks between processes. A process that lost its candidates to another reads again, so it
     * stops only when it has `$limit` runs or none are due.
     *
     * @param string $kind
     * @param int    $limit
     * @param string $token The claiming process's token.
     * @return int[] The ids this call claimed, in claim order.
     */
    public static function claim_due( string $kind, int $limit, string $token ): array {
        global $wpdb;
        $table   = RunModel::get_tablename();
        $claimed = [];
        foreach ( RunStatus::DUE as $status ) {
            $left = $limit - count( $claimed );
            while ( $left > 0 ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $ids = $wpdb->get_col(
                    $wpdb->prepare(
                        "SELECT run_id FROM $table WHERE status = %s AND kind = %s AND wait_until <= %s
                        ORDER BY wait_until, run_id LIMIT %d",
                        $status,
                        $kind,
                        self::now(),
                        $left
                    )
                );
                if ( '' !== $wpdb->last_error ) {
                    throw new \RuntimeException( esc_html( 'Reading due runs: ' . $wpdb->last_error ) );
                }
                if ( ! $ids ) {
                    break;
                }
                foreach ( $ids as $run_id ) {
                    if ( self::claim( (int) $run_id, $token ) ) {
                        $claimed[] = (int) $run_id;
                        --$left;
                    }
                }
            }//end while
        }//end foreach
        return $claimed;
    }

    /**
     * `started_at` is the first slice's start; `claimed_at` the current slice's, which stale recovery reads.
     * A new try starts without the last try's error.
     */
    private const CLAIM_SET = 'status = %s, claim_token = %s, claimed_at = %s, started_at = COALESCE( started_at, %s ), error = NULL';

    /**
     * Moves a run from the status it was read with. A running run moves only for the process holding
     * `$token`. Leaving running drops the token; a final status sets `finished_at`.
     *
     * @param int         $run_id
     * @param string      $from  The status the run was read with.
     * @param string      $to
     * @param array       $set   Other columns to write with the move, e.g. `position`, `wait_until`, `error`.
     * @param string|null $token Required when `$from` is running.
     * @return bool False when the row no longer has `$from` (or another token): someone else moved it.
     */
    public static function move( int $run_id, string $from, string $to, array $set = [], ?string $token = null ): bool {
        global $wpdb;
        if ( ! RunStatus::can_move( $from, $to ) ) {
            throw new \InvalidArgumentException( esc_html( "A run can't move from $from to $to" ) );
        }
        if ( RunStatus::RUNNING === $to ) {
            throw new \InvalidArgumentException( 'A run starts running only by a claim' );
        }
        if ( RunStatus::RUNNING === $from && null === $token ) {
            throw new \InvalidArgumentException( 'Moving a running run needs its claim token' );
        }

        $set = RunModel::pick_properties( $set );
        unset( $set['run_id'], $set['status'], $set['claim_token'], $set['claimed_at'], $set['created_at'], $set['started_at'] );
        foreach ( [ 'position', 'scope' ] as $json ) {
            if ( isset( $set[ $json ] ) ) {
                $set[ $json ] = wp_json_encode( $set[ $json ] );
            }
        }
        $set['status'] = $to;
        if ( RunStatus::RUNNING === $from ) {
            $set['claim_token'] = null;
        }
        if ( RunStatus::is_final( $to ) ) {
            $set['finished_at'] = self::now();
        }

        $where = [
            'run_id' => $run_id,
            'status' => $from,
        ];
        if ( RunStatus::RUNNING === $from ) {
            $where['claim_token'] = $token;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $changed = $wpdb->update( RunModel::get_tablename(), $set, $where );
        if ( false === $changed ) {
            throw new \RuntimeException( esc_html( 'Moving a run: ' . $wpdb->last_error ) );
        }
        return 1 === $changed;
    }

    /**
     * @param int $run_id
     * @return object|null The run's row.
     */
    public static function get( int $run_id ) {
        global $wpdb;
        $table = RunModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE run_id = %d", $run_id ) );
    }

    /**
     * Saves a running run's progress mid-slice, so a process that stops loses only what came after.
     *
     * @param int    $run_id
     * @param string $token    The claiming process's token.
     * @param mixed  $position
     * @return bool False when the run is no longer this process's.
     */
    public static function save_position( int $run_id, string $token, $position ): bool {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $changed = $wpdb->update(
            RunModel::get_tablename(),
            [ 'position' => wp_json_encode( $position ) ],
            [
                'run_id'      => $run_id,
                'status'      => RunStatus::RUNNING,
                'claim_token' => $token,
            ]
        );
        if ( false === $changed ) {
            throw new \RuntimeException( esc_html( 'Saving a run\'s position: ' . $wpdb->last_error ) );
        }
        // 0 rows also when the position is unchanged.
        return 1 === $changed || self::owns( $run_id, $token );
    }

    /**
     * @param int    $run_id
     * @param string $step_id
     * @param int    $iteration
     * @return object|null The step's latest try.
     */
    public static function last_try( int $run_id, string $step_id, int $iteration ) {
        global $wpdb;
        $table = RunStepModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM $table WHERE run_id = %d AND step_id = %s AND iteration = %d ORDER BY attempt DESC LIMIT 1",
                $run_id,
                $step_id,
                $iteration
            )
        );
    }

    /**
     * @param array $step `run_id`, `step_id`, `iteration`, `attempt`, and optional `input`, `recipient`.
     * @return int The try's row id.
     */
    public static function start_try( array $step ): int {
        global $wpdb;
        $now  = self::now();
        $step = array_merge(
            RunStepModel::pick_properties( $step ),
            [
                'status'     => StepStatus::RUNNING,
                'created_at' => $now,
                'started_at' => $now,
            ]
        );
        if ( isset( $step['input'] ) && ! is_string( $step['input'] ) ) {
            $step['input'] = wp_json_encode( $step['input'] );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        if ( ! $wpdb->insert( RunStepModel::get_tablename(), $step ) ) {
            throw new \RuntimeException( esc_html( 'Starting a step: ' . $wpdb->last_error ) );
        }
        return (int) $wpdb->insert_id;
    }

    /**
     * Ends a try still running. A try that stale recovery already failed stays failed.
     *
     * @param int         $run_step_id
     * @param string      $status
     * @param mixed       $output
     * @param string|null $error
     */
    public static function finish_try( int $run_step_id, string $status, $output = null, ?string $error = null ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $changed = $wpdb->update(
            RunStepModel::get_tablename(),
            [
                'status'      => $status,
                'output'      => null === $output ? null : wp_json_encode( $output ),
                'error'       => $error,
                'finished_at' => self::now(),
            ],
            [
                'run_step_id' => $run_step_id,
                'status'      => StepStatus::RUNNING,
            ]
        );
        if ( false === $changed ) {
            throw new \RuntimeException( esc_html( 'Finishing a step: ' . $wpdb->last_error ) );
        }
    }

    /**
     * Runs still running whose slice began before `$before`: their process stopped. Each goes back to
     * queued, with its running tries failed, until it has stopped `$max` times; then it fails. Of two
     * processes recovering one run, only the one whose move matched its token goes on.
     *
     * @param string $before UTC.
     * @param int    $max
     * @return int[] The ids recovered or failed.
     */
    public static function recover_stale( string $before, int $max ): array {
        global $wpdb;
        $runs  = RunModel::get_tablename();
        $steps = RunStepModel::get_tablename();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $stale = $wpdb->get_results(
            $wpdb->prepare( "SELECT run_id, claim_token FROM $runs WHERE status = %s AND claimed_at < %s LIMIT 100", RunStatus::RUNNING, $before )
        );
        $moved = [];
        foreach ( $stale as $run ) {
            $stops = 1 + (int) $wpdb->get_var(
                $wpdb->prepare( "SELECT MAX( attempt ) FROM $steps WHERE run_id = %d AND step_id = %s AND iteration = 0", $run->run_id, self::STOPPED_STEP )
            );
            $error = $stops >= $max ? "Its process stopped $stops times" : self::STOPPED_ERROR;
            $to    = $stops >= $max ? RunStatus::FAILED : RunStatus::QUEUED;
            // Read before the move: a process that claims the run after it starts tries with higher ids.
            $last_try = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX( run_step_id ) FROM $steps WHERE run_id = %d", $run->run_id ) );
            if ( ! self::move( (int) $run->run_id, RunStatus::RUNNING, $to, [ 'error' => $error ], (string) $run->claim_token ) ) {
                continue;
            }
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE $steps SET status = %s, error = %s, finished_at = %s WHERE run_id = %d AND status = %s AND run_step_id <= %d",
                    StepStatus::FAILED,
                    self::STOPPED_ERROR,
                    self::now(),
                    $run->run_id,
                    StepStatus::RUNNING,
                    $last_try
                )
            );
            $now = self::now();
            $wpdb->insert(
                $steps,
                [
                    'run_id'      => $run->run_id,
                    'step_id'     => self::STOPPED_STEP,
                    'iteration'   => 0,
                    'attempt'     => $stops,
                    'status'      => StepStatus::FAILED,
                    'error'       => self::STOPPED_ERROR,
                    'created_at'  => $now,
                    'finished_at' => $now,
                ]
            );
            $moved[] = (int) $run->run_id;
        }//end foreach
        // phpcs:enable
        return $moved;
    }

    /**
     * @param string $workflow_key
     * @return object|null The newest run with this handler name.
     */
    public static function latest( string $workflow_key ) {
        global $wpdb;
        $table = RunModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE workflow_key = %s ORDER BY run_id DESC LIMIT 1", $workflow_key ) );
    }

    /**
     * Runs with this handler name, newest first: a webhook's delivery log.
     *
     * @param string $workflow_key
     * @param int    $limit
     * @param int    $offset
     * @return object[]
     */
    public static function runs_of( string $workflow_key, int $limit, int $offset ): array {
        global $wpdb;
        $table = RunModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE workflow_key = %s ORDER BY created_at DESC, run_id DESC LIMIT %d OFFSET %d", $workflow_key, $limit, $offset ) );
    }

    /**
     * Every try of one step of these runs, oldest first.
     *
     * @param int[]  $run_ids
     * @param string $step_id
     * @return array<int, object[]> By run id.
     */
    public static function tries_of( array $run_ids, string $step_id ): array {
        global $wpdb;
        $ids = array_filter( array_map( 'intval', $run_ids ) );
        if ( ! $ids ) {
            return [];
        }
        $steps = RunStepModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $steps WHERE step_id = %s AND run_id IN ( " . implode( ', ', $ids ) . ' ) ORDER BY run_id, attempt', $step_id ) );
        $tries = [];
        foreach ( $rows as $row ) {
            $tries[ (int) $row->run_id ][] = $row;
        }
        return $tries;
    }

    /**
     * The next retry among the other runs with this handler name waiting for one. A run waiting for a
     * retry carries the failed try's error; a run only held back has none.
     *
     * @param string $workflow_key
     * @param int    $run_id       The asking run, left out.
     * @return string|null UTC, or null when none waits for a retry.
     */
    public static function retrying_until( string $workflow_key, int $run_id ): ?string {
        global $wpdb;
        $table = RunModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $until = $wpdb->get_var( $wpdb->prepare( "SELECT MIN( wait_until ) FROM $table WHERE workflow_key = %s AND run_id <> %d AND status = %s AND error IS NOT NULL", $workflow_key, $run_id, RunStatus::WAITING ) );
        return null === $until ? null : (string) $until;
    }

    /** The step row that counts a run's stopped processes. */
    public const STOPPED_STEP = '_stopped';

    /** The error of a try whose process stopped while it ran. */
    public const STOPPED_ERROR = 'Its process stopped';

    /**
     * @param int    $run_id
     * @param string $token
     */
    public static function owns( int $run_id, string $token ): bool {
        global $wpdb;
        $table = RunModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM $table WHERE run_id = %d AND status = %s AND claim_token = %s", $run_id, RunStatus::RUNNING, $token ) );
    }

    /**
     * Whether a run of one of `$kinds` is due now.
     *
     * @param string[] $kinds
     */
    public static function has_due( array $kinds ): bool {
        global $wpdb;
        $table = RunModel::get_tablename();
        foreach ( RunStatus::DUE as $status ) {
            foreach ( $kinds as $kind ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                if ( $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM $table WHERE status = %s AND kind = %s AND wait_until <= %s LIMIT 1", $status, $kind, self::now() ) ) ) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * How late the runner is on a kind: seconds since the oldest due run of it fell due, 0 when none is
     * waiting. For the Troubleshoot health check (T6) to warn that cron runs late.
     *
     * @param string $kind
     */
    public static function due_lag( string $kind ): int {
        global $wpdb;
        $table = RunModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $oldest = $wpdb->get_var(
            $wpdb->prepare( "SELECT MIN( wait_until ) FROM $table WHERE status IN ( %s, %s ) AND kind = %s AND wait_until <= %s", RunStatus::QUEUED, RunStatus::WAITING, $kind, self::now() )
        );
        return null === $oldest ? 0 : max( 0, time() - (int) strtotime( $oldest . ' UTC' ) );
    }

    /** Whether any run is queued, waiting or running: the cron fallback keeps going until none is. */
    public static function has_open(): bool {
        global $wpdb;
        $table = RunModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (bool) $wpdb->get_var(
            $wpdb->prepare( "SELECT 1 FROM $table WHERE status IN ( %s, %s, %s ) LIMIT 1", RunStatus::QUEUED, RunStatus::WAITING, RunStatus::RUNNING )
        );
    }

    /**
     * Deletes up to `$limit` final runs of `$kind` finished before `$before`, with their steps.
     *
     * @param string $kind
     * @param string $before UTC.
     * @param int    $limit
     * @return int How many runs it deleted.
     */
    public static function prune_runs( string $kind, string $before, int $limit ): int {
        global $wpdb;
        $runs   = RunModel::get_tablename();
        $steps  = RunStepModel::get_tablename();
        $finals = array_values( array_filter( RunStatus::all(), [ RunStatus::class, 'is_final' ] ) );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
        $ids = array_map(
            'intval',
            $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT run_id FROM $runs WHERE status IN ( " . implode( ', ', array_fill( 0, count( $finals ), '%s' ) ) . ' )
                    AND finished_at < %s AND kind = %s LIMIT %d',
                    array_merge( $finals, [ $before, $kind, $limit ] )
                )
            )
        );
        if ( $ids ) {
            $in = implode( ', ', $ids );
            $wpdb->query( "DELETE FROM $steps WHERE run_id IN ( $in )" );
            $wpdb->query( "DELETE FROM $runs WHERE run_id IN ( $in )" );
        }
        // phpcs:enable
        return count( $ids );
    }

    /**
     * Clears the input and output of up to `$limit` finished runs' steps of `$kind`, finished before
     * `$before`, and the `body` in their scope: a webhook's body outlives its need long before its run does.
     *
     * @param string $kind
     * @param string $before UTC.
     * @param int    $limit
     * @return int How many runs it cleared.
     */
    public static function clear_bodies( string $kind, string $before, int $limit ): int {
        global $wpdb;
        $runs  = RunModel::get_tablename();
        $steps = RunStepModel::get_tablename();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows    = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT r.run_id, r.scope FROM $runs r WHERE r.kind = %s AND r.finished_at < %s AND ( r.scope LIKE %s OR EXISTS (
                    SELECT 1 FROM $steps s WHERE s.run_id = r.run_id AND ( s.input IS NOT NULL OR s.output IS NOT NULL )
                ) ) LIMIT %d",
                $kind,
                $before,
                '%' . $wpdb->esc_like( '"body":{' ) . '%',
                $limit
            )
        );
        $ids     = array_map( fn( $row ) => (int) $row->run_id, $rows );
        $cleared = [];
        if ( $ids ) {
            $in      = implode( ', ', $ids );
            $cleared = array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT run_id FROM $steps WHERE run_id IN ( $in ) AND ( input IS NOT NULL OR output IS NOT NULL )" ) );
            $wpdb->query( "UPDATE $steps SET input = NULL, output = NULL WHERE run_id IN ( $in )" );
        }
        foreach ( $rows as $row ) {
            $scope = json_decode( (string) $row->scope, true );
            if ( is_array( $scope ) && isset( $scope['body'] ) ) {
                $scope['body'] = null;
                $wpdb->update( $runs, [ 'scope' => wp_json_encode( $scope ) ], [ 'run_id' => (int) $row->run_id ] );
                $cleared[] = (int) $row->run_id;
            }
        }
        // phpcs:enable
        // Only runs it changed: a scope that matched the LIKE but holds no top-level body must not keep the
        // prune loop going.
        return count( array_unique( $cleared ) );
    }

    /**
     * Deletes up to `$limit` claims that expired before `$before`. A claim with no expiry stays.
     *
     * @param string $before UTC.
     * @param int    $limit
     * @return int How many it deleted.
     */
    public static function prune_claims( string $before, int $limit ): int {
        global $wpdb;
        $table = RunClaimModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE expires_at < %s LIMIT %d", $before, $limit ) );
        return (int) $deleted;
    }

    public static function now(): string {
        return gmdate( 'Y-m-d H:i:s' );
    }
}
