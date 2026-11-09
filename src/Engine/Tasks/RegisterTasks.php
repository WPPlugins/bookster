<?php
namespace Bookster\Engine\Tasks;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Enums\CronEnum;
use Bookster\Services\AsyncTaskService;

/**
 * Register Tasks
 */
class RegisterTasks {
    use SingletonTrait;

    /** @var AsyncTaskService */
    private $async_task_service;

    protected function __construct() {
        $this->async_task_service = AsyncTaskService::get_instance();

        add_filter( 'cron_schedules', [ $this, 'add_cron_schedules' ] );
        add_action( 'shutdown', [ $this, 'dispatch_async_tasks' ], 10 );

        CleanTransactionTask::get_instance();
        SendApptNoticeEmailsTask::get_instance();
        CheckLicenseStatusTask::get_instance();
        UpdateLatestAddonsTask::get_instance();
        ImageUploadTask::get_instance();
        SendPushTask::get_instance();
    }

    public function dispatch_async_tasks() {
        $dispatch_queue = $this->async_task_service->get_current_request_dispatch_queue();
        if ( empty( $dispatch_queue ) ) {
            return;
        }
        $current_request_queue_id = $this->async_task_service->get_current_request_queue_id();

        foreach ( $dispatch_queue as $task_name => $queue_items ) {
            $await_for_task_names   = apply_filters( 'bookster_await_for_tasks', [], $task_name );
            $await_for_option_names = [];

            foreach ( $await_for_task_names as $await_for_task_name ) {
                if ( isset( $dispatch_queue[ $await_for_task_name ] ) ) {
                    $await_for_option_names[] = $this->async_task_service->get_queue_option_name( $await_for_task_name, $current_request_queue_id );
                }
            }

            $this->async_task_service->add_queue( $task_name, $current_request_queue_id, $queue_items, $await_for_option_names );

            if ( empty( $await_for_option_names ) ) {
                $this->async_task_service->dispatch_async_request( $task_name );
            } else {
                $this->async_task_service->dispatch_awaiting_schedule( $task_name );
            }
        }//end foreach
    }

    public function add_cron_schedules( $schedules ) {
        $schedules[ CronEnum::EVERY_5_MINS ] = [
            'interval' => 5 * MINUTE_IN_SECONDS,
            'display'  => __( 'Every 5 Minutes', 'bookster' ),
        ];
        $schedules[ CronEnum::MONTHLY ]      = [
            'interval' => 30 * DAY_IN_SECONDS,
            'display'  => __( 'Once Monthly', 'bookster' ),
        ];
        return $schedules;
    }
}
