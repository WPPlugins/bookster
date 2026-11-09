<?php
namespace Bookster\Features\Errors;

use Bookster\Features\Enums\LogLevelEnum;
use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Features\Errors\Interfaces\LoggableException;
use Bookster\Features\Errors\Interfaces\LoggableExceptionTrait;
use Bookster\Features\Errors\Interfaces\ResponsableException;

/**
 * Thrown by SlotEnforcementService when a booking request's slot is not
 * available. Carries the reject reason + context as a LoggableException
 * rather than a plain log call, because the request runs inside
 * `BaseRestController::exec_write()`'s DB transaction — a log row written
 * before the throw would be erased by the `ROLLBACK` that follows it.
 * `Logger::log_throwable()` (called from the controller's catch block, which
 * runs AFTER `ROLLBACK`) reads `get_log_model()` and saves it outside that
 * transaction, so the reject is always visible regardless of the site's
 * configured log level (WARNING, forced via LoggableExceptionTrait's log_level).
 */
class SlotUnavailableException extends \Exception implements ResponsableException, LoggableException {
    use LoggableExceptionTrait;

    /** @var array|null 409 response data for API clients; null keeps the 400 the booking form expects. */
    private $conflict_response = null;

    /**
     * @param string $message User-facing rejection message.
     * @param string $reason  Placement conflict code (day_off, outside_hours, off_grid, outside_window, agent_busy, agent_buffer, customer_busy, no_seats) or stale_join.
     * @param array  $context service_id, agent_id, customer_id, date_iso, abs_min_start, duration.
     */
    public function __construct( string $message, string $reason, array $context = [] ) {
        parent::__construct( $message );

        $this->log_object_type = ObjectTypeEnum::APPOINTMENT;
        $this->log_object_id   = null;
        $this->log_level       = LogLevelEnum::WARNING;
        $this->log_message     = "Slot check rejected a placement request: {$reason}";
        $this->log_detail      = array_merge( [ 'reason' => $reason ], $context );
    }

    /**
     * A 409 `slot_unavailable` response listing the conflict codes.
     *
     * @param string   $message
     * @param string[] $conflicts Conflict codes.
     * @param array    $context   Logged with the reject.
     * @param array    $data      Extra response data, e.g. the rejected items of a series.
     * @return self
     */
    public static function conflict( string $message, array $conflicts, array $context = [], array $data = [] ): self {
        $exception                    = new self( $message, $conflicts[0] ?? 'busy', array_merge( $context, [ 'conflicts' => $conflicts ] ) );
        $exception->conflict_response = array_merge(
            $data,
            [
                'status'    => 409,
                'conflicts' => array_values( array_unique( $conflicts ) ),
            ]
        );
        return $exception;
    }

    public function get_response_error(): \WP_Error {
        if ( null !== $this->conflict_response ) {
            return new \WP_Error( 'slot_unavailable', $this->getMessage(), $this->conflict_response );
        }
        return new \WP_Error( 'invalid_argument', $this->getMessage(), [ 'status' => 400 ] );
    }
}
