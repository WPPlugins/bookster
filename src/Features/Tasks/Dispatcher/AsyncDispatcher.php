<?php
namespace Bookster\Features\Tasks\Dispatcher;

use Bookster\Features\Logger;
use Bookster\Services\AsyncTaskService;

/**
 * Save arguments to a queue and Execute the callback in Async Request.
 * Inspired by WP_Background_Process.
 * https://github.com/A5hleyRich/wp-background-processing
 */
class AsyncDispatcher extends BaseDispatcher {

    public const MAX_AWAIT_DURATION = MINUTE_IN_SECONDS * 10;

    /** @var AsyncTaskService */
    private $async_task_service;

    public function __construct( string $task_name, $time_limit = 20, $lock_duration = 60 ) {
        $this->task_name          = $task_name;
        $this->time_limit         = $time_limit;
        $this->lock_duration      = $lock_duration;
        $this->async_task_service = AsyncTaskService::get_instance();

        add_action( 'wp_ajax_' . $this->task_name, [ $this, 'maybe_execute_tasks' ] );
        add_action( 'wp_ajax_nopriv_' . $this->task_name, [ $this, 'maybe_execute_tasks' ] );

        add_action( $this->task_name . '_process_healthcheck', [ $this, 'run_process_healthcheck' ] );
    }

    public function dispatch( $args = [] ) {
        $this->async_task_service->register_dispatch_queue_item( $this->task_name, $args );
    }

    // Execute Region

    /** @var int in second */
    protected $start_time;
    /** @var int in second */
    protected $time_limit;
    /** @var int seconds */
    protected $lock_duration;

    /**
     * Run the background task.
     * Trust the dispatcher, only check locked here.
     */
    public function maybe_execute_tasks() {
        // Don't lock up other requests while processing
        session_write_close();

        if ( $this->is_process_locked() ) {
            // A process already running this task.
            wp_die();
        }

        if ( $this->is_queue_empty() ) {
            // No item to process.
            wp_die();
        }

        check_ajax_referer( $this->task_name, 'nonce' );

        $this->execute_tasks();
        wp_die();
    }

    protected function execute_tasks() {
        if ( ! $this->lock_process() ) {
            return;
        }

        // Flags to start next process when done
        $need_await = false;

        // Each process, run 3 queues
        $queues = $this->async_task_service->get_queues( $this->task_name, 3 );

        foreach ( $queues as $queue ) {
            $awaiting = $this->need_await( $queue );
            if ( $awaiting ) {
                $need_await = true;
                continue;
            }

            foreach ( array_keys( $queue['queue_items'] ?? [] ) as $queue_item_id ) {
                // A process whose item outlasted the lock finds another holding it: it stops.
                if ( ! $this->renew_lock() ) {
                    return;
                }
                // Taken off the stored queue before it runs, so no process runs it again: one that stops
                // mid-item loses it, as an item that throws is dropped.
                $args = $this->take_item( $queue['queue_id'], $queue_item_id );
                if ( null === $args ) {
                    continue;
                }
                try {
                    do_action( $this->task_name . '_callback', $args );
                } catch ( \Throwable $ex ) {
                    // Do not block a queue by a single error. Always log the error in Async Task.
                    Logger::log_throwable( $ex, true );
                }

                if ( $this->is_limit_exceeded() ) {
                    break 2;
                }
            }//end foreach
        }//end foreach

        $this->unlock_process();

        if ( $need_await ) {
            // Send health check event to continue on next healthcheck.
            $this->async_task_service->schedule_healthcheck_event( $this->task_name, time() + MINUTE_IN_SECONDS * 2 );
        } elseif ( ! $this->is_queue_empty() ) {
            // Exceeded limit, continue on next request.
            $this->async_task_service->dispatch_async_request( $this->task_name );
        } else {
            // Complete all queues.
            $this->async_task_service->clear_healthcheck_event( $this->task_name );
        }
    }

    protected function need_await( array $queue ) {
        $await_for_option_names = $queue['await_for_option_names'];
        $trigger_at             = $queue['trigger_at'];

        if ( time() > $trigger_at + self::MAX_AWAIT_DURATION ) {
            // Max await duration exceeded.
            return false;
        }

        foreach ( $await_for_option_names as $await_for_option_name ) {
            if ( get_option( $await_for_option_name ) ) {
                // The await for queue is still in process.
                return true;
            }
        }

        return false;
    }

    protected function is_limit_exceeded() {
        if ( time() > $this->start_time + $this->time_limit ) {
            return true;
        }

        // 90% of the memory limit.
        $memory_limit   = $this->get_memory_limit() * 0.9;
        $current_memory = memory_get_usage( true );

        if ( $current_memory > $memory_limit ) {
            return true;
        }

        return false;
    }

    protected function get_memory_limit() {
        if ( function_exists( 'ini_get' ) ) {
            $memory_limit = ini_get( 'memory_limit' );
        } else {
            // Sensible default.
            $memory_limit = '128M';
        }

        // ini_get returns a string: '-1' is unlimited.
        if ( ! $memory_limit || '-1' === (string) $memory_limit ) {
            // Unlimited, set to 32GB.
            $memory_limit = '32000M';
        }

        return wp_convert_hr_to_bytes( $memory_limit );
    }

    // Lock Region

    /*
     * The lock is one wp_options row, `<token>|<expires>|<renewals>`, read and written by SQL: a transient
     * is read from this request's cache and set without checking, so two processes could both hold it.
     */

    /** @var string This process's lock token. */
    protected $lock_token = '';
    /** @var int */
    protected $renewals = 0;

    protected function lock_name(): string {
        return $this->task_name . '_process_lock';
    }

    protected function lock_value(): string {
        return $this->lock_token . '|' . ( time() + $this->lock_duration ) . '|' . ( ++$this->renewals );
    }

    protected function is_process_locked() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $value = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $this->lock_name() ) );
        return '' !== $value && (int) explode( '|', $value . '||' )[1] > time();
    }

    /** Takes the lock unless another process holds a live one. */
    public function lock_process(): bool {
        global $wpdb;
        $this->start_time = time();
        $this->lock_token = wp_generate_password( 20, false );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery
        $taken = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s
                WHERE option_name = %s AND CAST( SUBSTRING_INDEX( SUBSTRING_INDEX( option_value, '|', 2 ), '|', -1 ) AS UNSIGNED ) <= %d",
                $this->lock_value(),
                $this->lock_name(),
                time()
            )
        );
        if ( 1 !== $taken ) {
            $taken = $wpdb->query(
                $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )", $this->lock_name(), $this->lock_value() )
            );
        }
        // phpcs:enable
        return 1 === $taken;
    }

    /** Extends the lock for the next item. False when another process holds it now. */
    protected function renew_lock(): bool {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        return 1 === $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value LIKE %s",
                $this->lock_value(),
                $this->lock_name(),
                $wpdb->esc_like( $this->lock_token . '|' ) . '%'
            )
        );
    }

    protected function unlock_process() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query(
            $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value LIKE %s", $this->lock_name(), $wpdb->esc_like( $this->lock_token . '|' ) . '%' )
        );
    }

    /**
     * Removes one item from its stored queue, read fresh from the database.
     *
     * @param string $queue_id
     * @param string $queue_item_id
     * @return array|null The item's args; null when it's no longer stored.
     */
    protected function take_item( string $queue_id, string $queue_item_id ) {
        $name = $this->async_task_service->get_queue_option_name( $this->task_name, $queue_id );
        wp_cache_delete( $name, 'options' );
        $queue = get_option( $name );
        if ( ! is_array( $queue ) || ! isset( $queue['queue_items'][ $queue_item_id ] ) ) {
            return null;
        }
        $args = $queue['queue_items'][ $queue_item_id ];
        unset( $queue['queue_items'][ $queue_item_id ] );
        if ( $queue['queue_items'] ) {
            update_option( $name, $queue, false );
        } else {
            delete_option( $name );
        }
        return $args;
    }

    // Dispatch Region

    /**
     * Health Check Region.
     * Some server might block request to admin-ajax.php,
     * so we use this schedule to make sure process still running after 5 minutes.
     */
    public function run_process_healthcheck() {
        $is_locked      = $this->is_process_locked();
        $is_queue_empty = $this->is_queue_empty();

        if ( $is_locked ) {
            // Background process already running.
            exit;
        }

        if ( $is_queue_empty ) {
            // No item to process.
            $this->async_task_service->clear_healthcheck_event( $this->task_name );
            exit;
        }

        $this->execute_tasks();
    }

    // Queue Region

    protected function is_queue_empty() {
        $count = $this->async_task_service->count_task_queue( $this->task_name );
        return $count === 0;
    }
}
