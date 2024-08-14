<?php
namespace Bookster\Features\Tasks\Dispatcher;

use Bookster\Features\Enums\CronEnum;

/**
 * Do the callback in Interval.
 */
class IntervalDispatcher extends BaseDispatcher {

    protected $interval;

    public function __construct( string $task_name, string $interval = CronEnum::DAILY ) {
        $this->task_name = $task_name;
        $this->interval  = $interval;

        $this->schedule_event();
    }

    public function dispatch( $args = [] ) {
        $this->schedule_event();
    }

    protected function schedule_event() {
        if ( ! wp_next_scheduled( $this->task_name . '_callback' ) ) {
            // Interval Dispatcher do not support $args
            wp_schedule_event( time(), $this->interval, $this->task_name . '_callback', [] );
        }
    }
}
