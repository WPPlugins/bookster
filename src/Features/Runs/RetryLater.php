<?php
namespace Bookster\Features\Runs;

/** Thrown by `RunContext::step()` when a try failed and another is due later; the worker makes the run wait. */
class RetryLater extends \RuntimeException {

    /** @var string The run's error until the next try, unescaped. */
    public $error;
    /** @var int Seconds. */
    public $wait;

    public function __construct( string $error, int $wait, \Throwable $previous ) {
        parent::__construct( esc_html( $error ), 0, $previous );
        $this->error = $error;
        $this->wait  = $wait;
    }
}
