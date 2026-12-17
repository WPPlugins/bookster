<?php
namespace Bookster\Features\Runs;

/** Starting runs from feature code. */
class Runs {

    /**
     * Creates a run and wakes a process for it when this request ends.
     *
     * @param array $run Columns of `bookster_runs`; `kind` and `workflow_key` (the handler's name) are required.
     * @return int The run's id.
     */
    public static function start( array $run ): int {
        if ( empty( $run['workflow_key'] ) ) {
            throw new \InvalidArgumentException( 'A run names its handler in workflow_key' );
        }
        $run_id = RunStore::create( $run );
        RunWorker::wake();
        return $run_id;
    }
}
