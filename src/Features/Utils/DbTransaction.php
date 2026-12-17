<?php
namespace Bookster\Features\Utils;

use Bookster\Features\Logger;
use Bookster\Services\AsyncTaskService;
use Bookster\Services\TriggerService;

/**
 * One DB transaction: COMMIT, or ROLLBACK and drop the triggers and async tasks recorded meanwhile, so a
 * rolled-back write sends no notice and no task outlives its records. What the callback throws passes
 * through after the ROLLBACK. Never nested: START TRANSACTION would commit the open one.
 */
class DbTransaction {

    /** @var callable[]|null Callbacks for the open transaction's COMMIT; null when none is open. */
    private static $after_commit = null;

    /**
     * Runs `$callback` once the open transaction commits, and never if it rolls back; at once when none is
     * open. For work the database can't take back, such as deleting files.
     *
     * @param callable(): void $callback
     */
    public static function after_commit( callable $callback ): void {
        if ( null === self::$after_commit ) {
            $callback();
            return;
        }
        self::$after_commit[] = $callback;
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function run( callable $callback ) {
        global $wpdb;
        $mark      = TriggerService::get_instance()->mark();
        $task_mark = AsyncTaskService::get_instance()->mark();
        // Restored on the way out: a nested run(), which the doc above forbids, keeps the outer queue.
        $outer = self::$after_commit;
        try {
            self::$after_commit = [];
            $wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB
            $result = $callback();
            if ( false === $wpdb->query( 'COMMIT' ) ) { // phpcs:ignore WordPress.DB
                throw new \Exception( esc_html( 'Error Saving Data: ' . $wpdb->last_error ) );
            }
        } catch ( \Throwable $ex ) {
            self::$after_commit = $outer;
            $wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB
            TriggerService::get_instance()->discard_since( $mark );
            AsyncTaskService::get_instance()->discard_since( $task_mark );
            throw $ex;
        }
        $committed          = self::$after_commit;
        self::$after_commit = $outer;
        foreach ( $committed as $after ) {
            // The write is saved: a failure here must not turn its response into an error.
            try {
                $after();
            } catch ( \Throwable $ex ) {
                Logger::log_throwable( $ex );
            }
        }
        return $result;
    }

    /**
     * Like run(), started again when MariaDB refuses a locking read with "Record has changed since last read"
     * (11.6+, innodb_snapshot_isolation): a transaction that waited on a row lock while another changed
     * that row must restart to see it. Only for callbacks that touch nothing outside the database, since
     * the callback runs again.
     *
     * @template T
     * @param callable(): T $callback
     * @param int           $attempts
     * @return T
     */
    public static function run_restarting( callable $callback, int $attempts = 3 ) {
        for ( $i = 1; ; $i++ ) {
            try {
                return self::run( $callback );
            } catch ( \Throwable $ex ) {
                if ( $i >= $attempts || false === strpos( $ex->getMessage(), 'Record has changed since last read' ) ) {
                    throw $ex;
                }
            }
        }
    }
}
