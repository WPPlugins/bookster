<?php
namespace Bookster\Features\Runs;

/**
 * Does a run's work for one slice. Registered by name on `bookster_run_handlers`; a run names its
 * handler in `workflow_key`. Work that must not repeat goes through `RunContext::step()`.
 */
interface RunHandler {

    public function handle( RunContext $run ): RunOutcome;
}
