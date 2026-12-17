<?php
namespace Bookster\Features\Runs;

/** The run a handler works on in this slice, and the helpers it works through. */
class RunContext {

    /** Waits before the 2nd, 3rd and 4th try of a step, in seconds. */
    public const RETRY_WAITS = [ 5 * MINUTE_IN_SECONDS, 30 * MINUTE_IN_SECONDS, 120 * MINUTE_IN_SECONDS ];

    /** @var object The run's row. */
    public $run;
    /** @var string */
    private $token;
    /** @var int */
    private $deadline;
    /** @var bool */
    private $checked = false;

    /**
     * @param object $run
     * @param string $token    The claiming process's token.
     * @param int    $deadline Unix time the slice should end by.
     */
    public function __construct( $run, string $token, int $deadline ) {
        $this->run      = $run;
        $this->token    = $token;
        $this->deadline = $deadline;
    }

    /** @return mixed Where this slice starts: the decoded `position`, null on the first. */
    public function position() {
        return null === $this->run->position ? null : json_decode( $this->run->position, true );
    }

    /** @return mixed */
    public function scope() {
        return null === $this->run->scope ? null : json_decode( $this->run->scope, true );
    }

    /**
     * True once the slice should end: return `RunOutcome::next()` with where to go on. False on the first
     * call, so a slice claimed late, or on a site already near its memory limit, still makes progress.
     */
    public function time_up(): bool {
        if ( ! $this->checked ) {
            $this->checked = true;
            return false;
        }
        return time() >= $this->deadline || memory_get_usage( true ) > 0.9 * self::memory_limit();
    }

    /**
     * Saves progress mid-slice.
     *
     * @param mixed $position
     * @return bool False when the run is no longer this process's (cancelled or recovered): stop.
     */
    public function save_position( $position ): bool {
        $this->run->position = wp_json_encode( $position );
        return RunStore::save_position( (int) $this->run->run_id, $this->token, $position );
    }

    /**
     * Runs `$fn` once for this run: a step that completed in an earlier slice or try returns its stored
     * output without running again. A throw records a failed try; the run waits and tries again
     * (`waits`), and fails after the last.
     *
     * @param string   $step_id
     * @param callable $fn      Returns the step's output, stored as JSON.
     * @param array    $options `iteration` (a loop's pass, default 0), `input`, `recipient`, `waits` (seconds
     *                          before each retry, default RETRY_WAITS), `once` (true: a try cut off by a
     *                          stopped process may have done its work, so it throws StepUnknown instead of
     *                          trying again).
     * @return mixed The output.
     */
    public function step( string $step_id, callable $fn, array $options = [] ) {
        $run_id    = (int) $this->run->run_id;
        $iteration = (int) ( $options['iteration'] ?? 0 );
        $waits     = $options['waits'] ?? self::RETRY_WAITS;
        $last      = RunStore::last_try( $run_id, $step_id, $iteration );
        if ( $last && StepStatus::COMPLETED === $last->status ) {
            return null === $last->output ? null : json_decode( $last->output, true );
        }
        if ( $last && ! empty( $options['once'] ) && StepStatus::FAILED === $last->status && RunStore::STOPPED_ERROR === $last->error ) {
            throw new StepUnknown( esc_html( "$step_id: its process stopped mid-step" ) );
        }
        // A process that lost its run must not repeat the step its new owner may be running.
        if ( ! RunStore::owns( $run_id, $this->token ) ) {
            throw new RunLost( esc_html( "Run $run_id is no longer this process's" ) );
        }
        $attempt = $last ? (int) $last->attempt + 1 : 1;
        $try     = RunStore::start_try(
            [
                'run_id'    => $run_id,
                'step_id'   => $step_id,
                'iteration' => $iteration,
                'attempt'   => $attempt,
                'input'     => $options['input'] ?? null,
                'recipient' => $options['recipient'] ?? null,
            ]
        );
        try {
            $output = $fn();
        } catch ( \Throwable $ex ) {
            RunStore::finish_try( $try, StepStatus::FAILED, null, $ex->getMessage() );
            if ( isset( $waits[ $attempt - 1 ] ) ) {
                throw new RetryLater( $step_id . ': ' . $ex->getMessage(), (int) $waits[ $attempt - 1 ], $ex );
            }
            throw $ex;
        }
        RunStore::finish_try( $try, StepStatus::COMPLETED, $output );
        return $output;
    }

    private static function memory_limit(): int {
        $limit = function_exists( 'ini_get' ) ? ini_get( 'memory_limit' ) : '128M';
        return ( ! $limit || '-1' === (string) $limit ) ? PHP_INT_MAX : (int) wp_convert_hr_to_bytes( $limit );
    }
}
