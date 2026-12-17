<?php
namespace Bookster\Features\Runs;

/** The status of one step try (`bookster_run_steps`). A retry is a new try, so a try never goes back. */
class StepStatus {

    const RUNNING   = 'running';
    const COMPLETED = 'completed';
    const FAILED    = 'failed';
    const SKIPPED   = 'skipped';

    /** @return string[] */
    public static function all(): array {
        return [ self::RUNNING, self::COMPLETED, self::FAILED, self::SKIPPED ];
    }
}
