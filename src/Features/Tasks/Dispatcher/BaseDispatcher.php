<?php
namespace Bookster\Features\Tasks\Dispatcher;

/**
 * BaseDispatcher
 */
abstract class BaseDispatcher {

    protected $task_name = 'bookster_task_name';

    abstract public function dispatch( $args = [] );
}
