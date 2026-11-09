<?php
namespace Bookster\Services;

use Bookster\Features\Errors\SlotUnavailableException;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Server-side slot enforcement for the customer booking-request path
 * (`BookingRequestController::request_booking`), on the placement engine through
 * PlacementService: schedule, step, booking window, agent and customer overlaps, and group seats.
 *
 * @method static SlotEnforcementService get_instance()
 */
class SlotEnforcementService {
    use SingletonTrait;

    /**
     * Conflicts rejected even when the `bookster_enforce_slot_check` kill switch is off:
     * the booking window and a full group are settings and capacity, not availability guesses.
     */
    private const ALWAYS_ENFORCED = [ 'outside_window', 'no_seats' ];

    /** @var PlacementService */
    private $placement_service;

    protected function __construct() {
        $this->placement_service = PlacementService::get_instance();
    }

    /**
     * Places the requested slot for a customer, without rejecting. Its target says whether the
     * booking joins an existing appointment.
     *
     * @param array    $appt_input  Prepared by BookingRequestService — must already have
     *                              'service', 'agents', 'datetime_start', 'abs_min_start',
     *                              'abs_min_end', 'buffer_before', 'buffer_after'.
     * @param int|null $customer_id The customer the booking will belong to; null for one with no record yet.
     * @param int      $seats       Seats the new booking takes.
     * @param array    $context     Passed to `bookster_placement_request`.
     * @return array{request: array, result: array, policy: array}
     */
    public function place( array $appt_input, ?int $customer_id, int $seats, array $context = [] ): array {
        return $this->placement_service->place(
            [
                'datetime_start' => $appt_input['datetime_start'],
                'duration'       => (int) $appt_input['abs_min_end'] - (int) $appt_input['abs_min_start'],
                'buffer_before'  => (int) $appt_input['buffer_before'],
                'buffer_after'   => (int) $appt_input['buffer_after'],
                'service'        => $appt_input['service'],
                'agent'          => $appt_input['agents'][0],
                'location_id'    => $appt_input['location_id'] ?? null,
                'audience'       => 'customer',
                'seats'          => $seats,
                'customer_ids'   => null === $customer_id ? [] : [ $customer_id ],
                'context'        => $context,
            ]
        );
    }

    /**
     * Places the slot like place(), then rejects it when the customer policy enforces a conflict.
     *
     * @param array    $appt_input  As for place().
     * @param int|null $customer_id As for place().
     * @param int      $seats       Seats the new booking takes.
     * @param array    $context     Passed to `bookster_placement_request`.
     * @return array{request: array, result: array, policy: array}
     * @throws SlotUnavailableException When the slot is not available and the kill switch is on.
     */
    public function place_or_throw( array $appt_input, ?int $customer_id, int $seats, array $context = [] ): array {
        $placement = $this->place( $appt_input, $customer_id, $seats, $context );
        if ( ! self::must_reject( $placement ) ) {
            return $placement;
        }

        // Thrown, not logged here: this runs inside exec_write()'s transaction, and the controller
        // logs the exception after the ROLLBACK (see SlotUnavailableException).
        throw new SlotUnavailableException(
            __( 'This time is no longer available. Please pick another time.', 'bookster' ),
            self::reject_reason( $placement['result']['conflicts'] ),
            [
                'service_id'    => (int) $appt_input['service']->service_id,
                'agent_id'      => (int) $appt_input['agents'][0]->agent_id,
                'customer_id'   => $customer_id,
                'date_iso'      => $placement['request']['date'],
                'abs_min_start' => $placement['request']['start'],
                'duration'      => (int) $appt_input['abs_min_end'] - (int) $appt_input['abs_min_start'],
                'conflicts'     => array_column( $placement['result']['conflicts'], 'code' ),
            ]
        );
    }

    /**
     * Whether a customer placement must be rejected.
     *
     * Kill switch: a site owner can turn off availability rejects with one line
     * (`add_filter( 'bookster_enforce_slot_check', '__return_false' )`) if a false reject hits
     * production, without a plugin update. The booking window and full groups stay enforced.
     *
     * @param array $placement PlacementService::place() result (or ['result' => ['conflicts' => ...], 'policy' => ...]).
     * @return bool
     */
    public static function must_reject( array $placement ): bool {
        if ( ! $placement['policy']['enforce'] ) {
            return false;
        }

        /**
         * @param bool $enforce
         */
        if ( apply_filters( 'bookster_enforce_slot_check', true ) ) {
            return true;
        }

        return ! empty( array_intersect( array_column( $placement['result']['conflicts'], 'code' ), self::ALWAYS_ENFORCED ) );
    }

    /**
     * @param array $conflicts
     * @return string The conflict code logged as the reject reason.
     */
    private static function reject_reason( array $conflicts ): string {
        $codes = array_column( $conflicts, 'code' );
        foreach ( self::ALWAYS_ENFORCED as $code ) {
            if ( ! apply_filters( 'bookster_enforce_slot_check', true ) && in_array( $code, $codes, true ) ) {
                return $code;
            }
        }
        return $codes[0];
    }
}
