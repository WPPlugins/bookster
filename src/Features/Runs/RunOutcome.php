<?php
namespace Bookster\Features\Runs;

/** What a handler's slice ended with: the run's next status and what to write with it. */
class RunOutcome {

    /** @var string */
    public $status;
    /** @var array */
    public $set;

    private function __construct( string $status, array $set = [] ) {
        $this->status = $status;
        $this->set    = $set;
    }

    public static function done(): self {
        return new self( RunStatus::COMPLETED );
    }

    /**
     * Another slice, as soon as a process is free.
     *
     * @param mixed $position Where the next slice starts.
     */
    public static function next( $position ): self {
        return new self(
            RunStatus::QUEUED,
            [
                'position'   => $position,
                'wait_until' => RunStore::now(),
            ]
        );
    }

    /**
     * @param string $until    UTC.
     * @param mixed  $position Where the run goes on; null keeps it.
     */
    public static function wait( string $until, $position = null ): self {
        $set = [ 'wait_until' => $until ];
        if ( null !== $position ) {
            $set['position'] = $position;
        }
        return new self( RunStatus::WAITING, $set );
    }

    public static function fail( string $error ): self {
        return new self( RunStatus::FAILED, [ 'error' => $error ] );
    }

    /**
     * @param string $reason Why there was nothing to do: the booking was cancelled, say.
     */
    public static function skip( string $reason ): self {
        return new self( RunStatus::SKIPPED, [ 'error' => $reason ] );
    }
}
