<?php
namespace Bookster\Services;

use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Errors\SlotUnavailableException;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\BookingModel;

/**
 * Server-side slot enforcement for the customer booking-request path
 * (`BookingRequestController::request_booking`), on the placement engine through
 * PlacementService: schedule, step, booking window, agent and customer overlaps, and group seats.
 *
 * @method static SlotEnforcementService get_instance()
 */
class SlotEnforcementService {
    use SingletonTrait;

    /** The join target holds a canceled booking of the customer (PlacementCore::holds_canceled()). */
    public const CUSTOMER_CANCELED = 'customer_canceled';

    /**
     * Conflicts rejected even when the `bookster_enforce_slot_check` kill switch is off:
     * the booking window and a full group are settings and capacity, not availability guesses;
     * a canceled booking of the customer can't be written over.
     */
    private const ALWAYS_ENFORCED = [ 'outside_window', 'no_seats', self::CUSTOMER_CANCELED ];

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
        $placement  = $this->place( $appt_input, $customer_id, $seats, $context );
        $conflicts  = $placement['result']['conflicts'];
        $log_detail = [
            'service_id'    => (int) $appt_input['service']->service_id,
            'agent_id'      => (int) $appt_input['agents'][0]->agent_id,
            'customer_id'   => $customer_id,
            'date_iso'      => $placement['request']['date'],
            'abs_min_start' => $placement['request']['start'],
            'duration'      => (int) $appt_input['abs_min_end'] - (int) $appt_input['abs_min_start'],
        ];
        self::reject_customer_canceled( $conflicts, 'customer', $log_detail );
        if ( ! self::must_reject( $placement ) ) {
            return $placement;
        }

        // Thrown, not logged here: this runs inside exec_write()'s transaction, and the controller
        // logs the exception after the ROLLBACK (see SlotUnavailableException).
        throw new SlotUnavailableException(
            __( 'This time is no longer available. Please pick another time.', 'bookster' ),
            self::reject_reason( $conflicts ),
            $log_detail + [ 'conflicts' => array_column( $conflicts, 'code' ) ]
        );
    }

    /**
     * @param string $audience 'customer' or 'staff'.
     * @return string What to do about a customer_canceled reject.
     */
    public static function customer_canceled_message( string $audience ): string {
        return 'staff' === $audience
            ? __( 'This customer canceled their booking in that session. Open it and set the booking back to Approved.', 'bookster' )
            : __( 'You canceled this session earlier. To join it again, please contact us.', 'bookster' );
    }

    /**
     * Refuses a placement into a session that holds a canceled booking of the customer, for every
     * audience, with no override and whatever the kill switch: the bookings table keeps one row per
     * customer and appointment, so the write would fail.
     *
     * @param array  $conflicts  Placement conflicts.
     * @param string $audience   'customer' or 'staff'.
     * @param array  $log_detail Logged with the reject.
     * @param array  $data       Extra response data, e.g. the rejected items of a series.
     * @throws SlotUnavailableException 409 `customer_canceled`.
     */
    public static function reject_customer_canceled( array $conflicts, string $audience, array $log_detail = [], array $data = [] ): void {
        if ( in_array( self::CUSTOMER_CANCELED, array_column( $conflicts, 'code' ), true ) ) {
            throw SlotUnavailableException::conflict( self::customer_canceled_message( $audience ), [ self::CUSTOMER_CANCELED ], $log_detail, $data );
        }
    }

    /**
     * The safety net for a write that slipped past the placement check: a duplicate key on
     * `appt_customer_idx` becomes a 409 instead of a 500, `customer_canceled` when the row it
     * clashed with is canceled, `customer_busy` otherwise.
     *
     * @param string $db_error       `$wpdb->last_error` of the failed write.
     * @param string $audience       'customer' or 'staff'.
     * @param int    $appointment_id The appointment written to.
     * @param int[]  $customer_ids   Customers of the bookings written.
     * @param array  $log_detail     Logged with the reject.
     * @throws SlotUnavailableException When the error is that duplicate key.
     */
    public static function reject_duplicate_booking( string $db_error, string $audience, int $appointment_id, array $customer_ids, array $log_detail = [] ): void {
        if ( false === strpos( $db_error, 'appt_customer_idx' ) ) {
            return;
        }
        $log_detail  += [ 'db_error' => $db_error ];
        $customer_ids = array_values( array_filter( array_map( 'intval', $customer_ids ) ) );

        global $wpdb;
        $canceled = [] !== $customer_ids && (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- the IN list is built by build_in_query
            $wpdb->prepare( 'SELECT COUNT(*) FROM ' . BookingModel::get_tablename() . ' WHERE appointment_id = %d AND book_status = %s AND ', $appointment_id, BookStatusEnum::CANCELED )
            . BookingModel::build_in_query( $customer_ids, '%d', 'customer_id' )
        ) > 0;
        if ( $canceled ) {
            throw SlotUnavailableException::conflict( self::customer_canceled_message( $audience ), [ self::CUSTOMER_CANCELED ], $log_detail );
        }
        throw SlotUnavailableException::conflict(
            'staff' === $audience
                ? __( 'This customer already has a booking in that session.', 'bookster' )
                : __( 'You already have a booking at this time.', 'bookster' ),
            [ 'customer_busy' ],
            $log_detail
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
