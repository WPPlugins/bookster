<?php
namespace Bookster\Features\Runs;

use Bookster\Features\Enums\CronEnum;
use Bookster\Features\Logger;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\AsyncTaskService;

/**
 * Works through due runs in slices. One loopback request (`bookster_async_request`) wakes the next process
 * while runs are due; a cron event every 5 minutes is the fallback while any run is open, so a site that
 * blocks loopback still finishes its runs. Each process takes at most `KIND_LIMITS` runs of a kind, one
 * kind after another, so a slow kind can't hold up the others.
 *
 * @method static RunWorker get_instance()
 */
class RunWorker {
    use SingletonTrait;

    /** The loopback's ajax action; the fallback cron hook is this plus `_process_healthcheck`. */
    public const TASK          = 'bookster_runs';
    public const PRUNE_HOOK    = 'bookster_runs_prune';
    public const SLICE_SECONDS = 20;
    /** A run claimed this long ago and still running lost its process. */
    public const STALE_AFTER = 10 * MINUTE_IN_SECONDS;
    /** A run whose process stops this many times fails. */
    public const MAX_STOPS = 3;
    /** Runs of each kind one process takes; `bookster_run_kind_limits` changes them. */
    public const KIND_LIMITS = [
        RunKind::NOTICE    => 20,
        RunKind::TASK      => 3,
        RunKind::WEBHOOK   => 5,
        RunKind::WORKFLOW  => 10,
        RunKind::ASSISTANT => 5,
    ];
    /**
     * Kinds a process takes only once none of the listed kinds is due: a webhook try can wait seconds on
     * a slow receiver, and must not sit between the booking emails of the same slice.
     */
    public const AFTER = [
        RunKind::WEBHOOK => [ RunKind::NOTICE ],
    ];
    /** Days a finished run is kept; `bookster_run_retention_days` changes them. */
    public const RETENTION_DAYS = [
        RunKind::NOTICE    => 365,
        RunKind::TASK      => 30,
        RunKind::WEBHOOK   => 30,
        RunKind::WORKFLOW  => 365,
        RunKind::ASSISTANT => 30,
    ];
    /** Days a finished webhook run keeps its steps' input and output. */
    public const WEBHOOK_BODY_DAYS = 7;
    private const PRUNE_BATCH      = 500;

    /** @var bool */
    private $wake = false;
    /** @var bool */
    private $working = false;
    /** Set while a loopback is on its way, so a burst of requests sends one, not one each. */
    private const IN_FLIGHT = 'bookster_runs_loopback';

    protected function __construct() {
        add_action( 'wp_ajax_' . self::TASK, [ $this, 'serve_loopback' ] );
        add_action( 'wp_ajax_nopriv_' . self::TASK, [ $this, 'serve_loopback' ] );
        add_action( self::TASK . '_process_healthcheck', [ $this, 'work' ] );
        add_action( self::PRUNE_HOOK, [ $this, 'prune' ] );
        add_action( 'shutdown', [ $this, 'maybe_wake' ], 20 );
        add_action( 'init', [ $this, 'schedule_prune' ] );
        // Also on activation, before the plugin's own start-up has added the schedule.
        add_filter( 'cron_schedules', [ $this, 'add_cron_schedule' ] );
    }

    /** @param array $schedules */
    public function add_cron_schedule( $schedules ) {
        $schedules[ CronEnum::EVERY_5_MINS ] = $schedules[ CronEnum::EVERY_5_MINS ] ?? [
            'interval' => 5 * MINUTE_IN_SECONDS,
            'display'  => __( 'Every 5 Minutes', 'bookster' ),
        ];
        return $schedules;
    }

    /** Wakes a process when this request ends. */
    public static function wake() {
        self::get_instance()->wake = true;
    }

    public function maybe_wake() {
        if ( $this->wake && ! $this->working ) {
            $this->wake = false;
            $this->loopback();
        }
    }

    /** The loopback also moves the 5-minute cron to 15 seconds from now, in case the request never arrives. */
    private function loopback() {
        if ( get_transient( self::IN_FLIGHT ) ) {
            return;
        }
        set_transient( self::IN_FLIGHT, 1, 30 );
        AsyncTaskService::get_instance()->dispatch_async_request( self::TASK );
    }

    public function serve_loopback() {
        // Don't hold the visitor's session while working.
        session_write_close();
        check_ajax_referer( self::TASK, 'nonce' );
        $this->work();
        wp_die();
    }

    /**
     * One slice: recovers runs whose process stopped, then claims and runs due runs until the slice
     * ends or no kind has a due run left under its limit. Then wakes the next process or keeps the cron.
     *
     * @param int $seconds
     * @return int[] The ids it ran, in order.
     */
    public function work( $seconds = self::SLICE_SECONDS ): array {
        $this->working = true;
        delete_transient( self::IN_FLIGHT );
        $token    = bin2hex( random_bytes( 16 ) );
        $deadline = time() + (int) $seconds;
        RunStore::recover_stale( gmdate( 'Y-m-d H:i:s', time() - self::STALE_AFTER ), self::MAX_STOPS );

        $limits = self::limits();
        $left   = $limits;
        $ran    = [];
        do {
            $claimed = false;
            foreach ( RunKind::all() as $kind ) {
                if ( $left[ $kind ] <= 0 ) {
                    continue;
                }
                // A paused kind can't hold others back.
                $first = array_filter( self::AFTER[ $kind ] ?? [], fn( $other ) => $limits[ $other ] > 0 );
                if ( $first && RunStore::has_due( $first ) ) {
                    continue;
                }
                if ( $ran && time() >= $deadline ) {
                    break 2;
                }
                $ids = RunStore::claim_due( $kind, 1, $token );
                if ( ! $ids ) {
                    $left[ $kind ] = 0;
                    continue;
                }
                --$left[ $kind ];
                $claimed = true;
                $this->run( $ids[0], $token, $deadline );
                $ran[] = $ids[0];
            }//end foreach
        } while ( $claimed && time() < $deadline );

        $this->working = false;
        // Runs a handler started are covered by schedule_next.
        $this->wake = false;
        $this->schedule_next();
        return $ran;
    }

    /**
     * Runs one run now, in this request, when it is due: a resend staff wait for.
     *
     * @param int $run_id
     * @return bool False when its kind is paused or another process took it first.
     */
    public function run_now( int $run_id ): bool {
        $token = bin2hex( random_bytes( 16 ) );
        $run   = RunStore::get( $run_id );
        // A paused kind runs nothing, by hand or not: the run waits until it is resumed.
        if ( ! $run || 0 === ( self::limits()[ $run->kind ] ?? 0 ) ) {
            self::wake();
            return false;
        }
        if ( ! RunStore::claim( $run_id, $token ) ) {
            return false;
        }
        $this->run( $run_id, $token, time() + self::SLICE_SECONDS );
        // A refused run now waits: keep the cron for its retry.
        $this->schedule_next();
        return true;
    }

    /** @return array<string, int> Runs of each kind one process takes. A kind at 0 is paused. */
    private static function limits(): array {
        $limits = array_merge( self::KIND_LIMITS, (array) apply_filters( 'bookster_run_kind_limits', self::KIND_LIMITS ) );
        $left   = [];
        foreach ( RunKind::all() as $kind ) {
            $left[ $kind ] = max( 0, (int) ( $limits[ $kind ] ?? 0 ) );
        }
        return $left;
    }

    /**
     * Runs one claimed run's handler and moves the run by its outcome. A move that matches nothing means
     * the run was cancelled or recovered meanwhile; it stays as that left it.
     *
     * @param int    $run_id
     * @param string $token
     * @param int    $deadline Unix time.
     */
    private function run( int $run_id, string $token, int $deadline ) {
        $run = RunStore::get( $run_id );
        try {
            $handler = RunHandlers::get( (string) $run->workflow_key );
            $outcome = $handler
                ? $handler->handle( new RunContext( $run, $token, $deadline ) )
                : RunOutcome::fail( 'No handler named ' . $run->workflow_key );
        } catch ( RunLost $lost ) {
            return;
        } catch ( RetryLater $retry ) {
            $outcome               = RunOutcome::wait( gmdate( 'Y-m-d H:i:s', time() + $retry->wait ) );
            $outcome->set['error'] = $retry->error;
        } catch ( \Throwable $ex ) {
            Logger::log_throwable( $ex, true );
            $outcome = RunOutcome::fail( $ex->getMessage() );
        }
        RunStore::move( $run_id, RunStatus::RUNNING, $outcome->status, $outcome->set, $token );
    }

    /**
     * Loopback while runs of a kind not paused are due; the cron alone while runs wait or another process
     * runs one; neither after. Activation calls it too, as deactivating clears the cron.
     */
    public function schedule_next() {
        $tasks = AsyncTaskService::get_instance();
        if ( RunStore::has_due( array_keys( array_filter( self::limits() ) ) ) ) {
            $this->loopback();
        } elseif ( RunStore::has_open() ) {
            if ( ! wp_next_scheduled( self::TASK . '_process_healthcheck' ) ) {
                $tasks->schedule_healthcheck_event( self::TASK, time() + 5 * MINUTE_IN_SECONDS );
            }
        } else {
            $tasks->clear_healthcheck_event( self::TASK );
        }
    }

    public function schedule_prune() {
        if ( ! wp_next_scheduled( self::PRUNE_HOOK ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::PRUNE_HOOK );
        }
    }

    /**
     * Deletes finished runs past their kind's retention, old webhook bodies and expired claims, in batches,
     * and starts again backfills that failed.
     */
    public function prune() {
        Backfill::resume();
        $now      = time();
        $deadline = $now + self::SLICE_SECONDS;
        $days     = array_merge( self::RETENTION_DAYS, (array) apply_filters( 'bookster_run_retention_days', self::RETENTION_DAYS ) );
        $ago      = function ( int $days ) use ( $now ) {
            return gmdate( 'Y-m-d H:i:s', $now - $days * DAY_IN_SECONDS );
        };
        foreach ( $days as $kind => $keep ) {
            while ( RunStore::prune_runs( (string) $kind, $ago( (int) $keep ), self::PRUNE_BATCH ) === self::PRUNE_BATCH && time() < $deadline ) {
                continue;
            }
        }
        while ( RunStore::clear_bodies( RunKind::WEBHOOK, $ago( self::WEBHOOK_BODY_DAYS ), self::PRUNE_BATCH ) === self::PRUNE_BATCH && time() < $deadline ) {
            continue;
        }
        while ( RunStore::prune_claims( gmdate( 'Y-m-d H:i:s', $now ), self::PRUNE_BATCH ) === self::PRUNE_BATCH && time() < $deadline ) {
            continue;
        }
    }
}
