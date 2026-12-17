<?php
namespace Bookster\Features\Runs;

/**
 * What a run is. Usage metering counts runs per kind and month, and each runner slice takes a limited
 * number of each kind.
 */
class RunKind {

    const NOTICE    = 'notice';
    const TASK      = 'task';
    const WEBHOOK   = 'webhook';
    const WORKFLOW  = 'workflow';
    const ASSISTANT = 'assistant';

    /** @return string[] */
    public static function all(): array {
        return [ self::NOTICE, self::TASK, self::WEBHOOK, self::WORKFLOW, self::ASSISTANT ];
    }
}
