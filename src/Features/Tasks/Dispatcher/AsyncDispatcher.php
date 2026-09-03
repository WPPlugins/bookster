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
        $this->lock_process();

        // Flags to start next process when done
        $need_await     = false;
        $limit_exceeded = false;

        // Each process, run 3 queues
        $queues = $this->async_task_service->get_queues( $this->task_name, 3 );

        foreach ( $queues as $index => $queue ) {
            $awaiting = $this->need_await( $queue );
            if ( $awaiting ) {
                $need_await = true;
                continue;
            }

            $queue_items = $queue['queue_items'];
            $queue_id    = $queue['queue_id'];

            foreach ( $queue_items as $queue_item_id => $args ) {
                try {
                    do_action( $this->task_name . '_callback', $args );
                } catch ( \Throwable $ex ) {
                    // Do not block a queue by a single error. Always log the error in Async Task.
                    Logger::log_throwable( $ex, true );
                }

                unset( $queue_items[ $queue_item_id ] );

                if ( $this->is_limit_exceeded() ) {
                    $limit_exceeded = true;
                    break;
                }
            }//end foreach

            if ( ! empty( $queue_items ) ) {
                $this->async_task_service->update_queue( $this->task_name, $queue_id, $queue_items );
            } else {
                unset( $queues[ $index ] );
                $this->async_task_service->delete_queue( $this->task_name, $queue_id );
            }

            if ( $limit_exceeded ) {
                break;
            }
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

        if ( ! $memory_limit || -1 === $memory_limit ) {
            // Unlimited, set to 32GB.
            $memory_limit = '32000M';
        }

        return wp_convert_hr_to_bytes( $memory_limit );
    }

    // Lock Region

    protected function is_process_locked() {
        if ( get_transient( $this->task_name . '_process_locked' ) ) {
            return true;
        }
        return false;
    }

    public function lock_process() {
        $this->start_time = time();
        set_transient( $this->task_name . '_process_locked', microtime(), $this->lock_duration );
    }

    protected function unlock_process() {
        delete_transient( $this->task_name . '_process_locked' );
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
