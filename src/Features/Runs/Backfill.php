<?php
namespace Bookster\Features\Runs;

/**
 * A `task` run that fills a table's rows in batches by primary key, saving the last key it filled as
 * `position`, so a process that stops redoes at most one batch: `fill()` must be safe to run twice.
 * A migration step starts one with `Backfill::start()`; readers check `Backfill::finished()` and handle
 * unfilled rows until then.
 */
abstract class Backfill implements RunHandler {

    /** Each backfill's name => `open` or `done`. Kept apart from the runs, which pruning deletes. */
    public const OPTION = 'bookster_backfills';

    /** @return string The table, with its prefix. */
    abstract protected function table(): string;

    /** @return string Its integer primary key column. */
    abstract protected function key(): string;

    /**
     * Throws, or leaves `$wpdb->last_error` set, when the batch failed.
     *
     * @param int[] $ids Keys in ascending order.
     */
    abstract protected function fill( array $ids );

    protected function batch(): int {
        return 500;
    }

    /**
     * A failing batch is tried again after `RunContext::RETRY_WAITS`, then the run fails until the daily `resume()`.
     *
     * @param RunContext $run
     */
    public function handle( RunContext $run ): RunOutcome {
        global $wpdb;
        $position = (array) $run->position();
        $after    = (int) ( $position['after'] ?? 0 );
        $failures = (int) ( $position['failures'] ?? 0 );
        $table    = $this->table();
        $key      = $this->key();
        while ( ! $run->time_up() ) {
            try {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $ids = $wpdb->get_col( $wpdb->prepare( "SELECT `$key` FROM `$table` WHERE `$key` > %d ORDER BY `$key` LIMIT %d", $after, $this->batch() ) );
                self::check( 'Reading the next batch' );
                if ( ! $ids ) {
                    self::mark( $run->run->workflow_key, 'done' );
                    return RunOutcome::done();
                }
                $ids = array_map( 'intval', $ids );
                $this->fill( $ids );
                self::check( 'Filling a batch' );
            } catch ( \Throwable $ex ) {
                if ( ! isset( RunContext::RETRY_WAITS[ $failures ] ) ) {
                    throw $ex;
                }
                $wait               = RunOutcome::wait(
                    gmdate( 'Y-m-d H:i:s', time() + RunContext::RETRY_WAITS[ $failures ] ),
                    [
                        'after'    => $after,
                        'failures' => $failures + 1,
                    ]
                );
                $wait->set['error'] = $ex->getMessage();
                return $wait;
            }//end try
            $after    = end( $ids );
            $failures = 0;
            if ( ! $run->save_position( [ 'after' => $after ] ) ) {
                throw new RunLost( esc_html( 'Backfill run ' . $run->run->run_id . ' is no longer this process\'s' ) );
            }
        }//end while
        return RunOutcome::next( [ 'after' => $after ] );
    }

    /** @param string $what */
    private static function check( string $what ) {
        global $wpdb;
        if ( '' !== $wpdb->last_error ) {
            // Kept raw as the run's error, which is escaped where it's shown.
            throw new \RuntimeException( "$what: " . $wpdb->last_error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
    }

    /**
     * Starts the backfill whose handler is named `$name`, unless it is open or done. A failed one starts
     * again from where it stopped; a cancelled or skipped one stays stopped.
     *
     * @param string $name
     * @return int|null The open run's id, or null when done or stopped on purpose.
     */
    public static function start( string $name ): ?int {
        if ( self::finished( $name ) ) {
            return null;
        }
        // Two upgrades at once: the one that takes the key starts it, the other reads it.
        $starting = RunClaims::take( 'backfill-start:' . $name, [ 'expires_at' => gmdate( 'Y-m-d H:i:s', time() + MINUTE_IN_SECONDS ) ] );
        $last     = RunStore::latest( $name );
        if ( $last && RunStatus::FAILED !== $last->status ) {
            return RunStatus::is_final( $last->status ) ? null : (int) $last->run_id;
        }
        if ( ! $starting ) {
            return null;
        }
        self::mark( $name, 'open' );
        $position = $last && null !== $last->position ? json_decode( $last->position, true ) : null;
        if ( is_array( $position ) ) {
            unset( $position['failures'] );
        }
        return Runs::start(
            [
                'kind'         => RunKind::TASK,
                'workflow_key' => $name,
                'position'     => $position,
            ]
        );
    }

    /** Daily, with pruning: starts again every open backfill whose run failed. */
    public static function resume() {
        foreach ( (array) get_option( self::OPTION, [] ) as $name => $state ) {
            if ( 'open' === $state ) {
                self::start( (string) $name );
            }
        }
    }

    /** @param string $name */
    public static function finished( string $name ): bool {
        return 'done' === ( ( (array) get_option( self::OPTION, [] ) )[ $name ] ?? null );
    }

    /**
     * @param string $name
     * @param string $state
     */
    private static function mark( string $name, string $state ) {
        $all          = (array) get_option( self::OPTION, [] );
        $all[ $name ] = $state;
        update_option( self::OPTION, $all, true );
    }
}
