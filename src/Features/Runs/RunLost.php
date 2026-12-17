<?php
namespace Bookster\Features\Runs;

/** Thrown when this process no longer holds its run (cancelled, or recovered as stopped): it writes nothing more. */
class RunLost extends \RuntimeException {
}
