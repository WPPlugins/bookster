<?php
namespace Bookster\Features\Runs;

/**
 * Thrown by `RunContext::step()` with `once`: the step's last try was cut off by a stopped process, so
 * nobody knows whether it did its work. The handler decides; it never tries again on its own.
 */
class StepUnknown extends \RuntimeException {
}
