<?php
namespace Bookster\Features\Runs;

/**
 * A run's status and the moves between them. Every write of a status goes through `RunStore::move()`,
 * which checks the move here and changes the row only while it still has the status it was read with.
 */
class RunStatus {

    const QUEUED    = 'queued';
    const RUNNING   = 'running';
    const WAITING   = 'waiting';
    const COMPLETED = 'completed';
    const FAILED    = 'failed';
    const CANCELLED = 'cancelled';
    const SKIPPED   = 'skipped';

    /**
     * Running goes back to queued for its next slice or after its process died, and to waiting for a
     * delay or a retry. Cancel reaches a running run too; the worker's next write then matches nothing.
     * The last four are final.
     */
    const MOVES = [
        self::QUEUED    => [ self::RUNNING, self::CANCELLED, self::SKIPPED ],
        self::WAITING   => [ self::RUNNING, self::CANCELLED, self::SKIPPED ],
        self::RUNNING   => [ self::QUEUED, self::WAITING, self::COMPLETED, self::FAILED, self::CANCELLED, self::SKIPPED ],
        self::COMPLETED => [],
        self::FAILED    => [],
        self::CANCELLED => [],
        self::SKIPPED   => [],
    ];

    /** Statuses the runner picks up once `wait_until` has passed. */
    const DUE = [ self::QUEUED, self::WAITING ];

    /** @return string[] */
    public static function all(): array {
        return array_keys( self::MOVES );
    }

    public static function can_move( string $from, string $to ): bool {
        return in_array( $to, self::MOVES[ $from ] ?? [], true );
    }

    public static function is_final( string $status ): bool {
        return isset( self::MOVES[ $status ] ) && [] === self::MOVES[ $status ];
    }
}
