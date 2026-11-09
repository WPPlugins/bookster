<?php
namespace Bookster\Services;

use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Slot\PlacementCore;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AppointmentModel;

/**
 * Move an entire appointment (all bookings) to a new time slot.
 *
 * Two-phase: check() returns conflicts; commit() writes after the caller passes back
 * all conflict codes as acknowledgement. Passing "manager_override" in acknowledged_codes
 * bypasses even enforced conflicts.
 *
 * @parity none — WP-dependent (DB + settings reads).
 * @method static AppointmentMoveService get_instance()
 */
class AppointmentMoveService extends BaseService {
    use SingletonTrait;

    /** Acknowledgement that skips the conflict check (managers only). */
    public const MANAGER_OVERRIDE = 'manager_override';

    /** @var AppointmentsService */
    private $appointments_service;
    /** @var PlacementService */
    private $placement_service;

    protected function __construct() {
        $this->appointments_service = AppointmentsService::get_instance();
        $this->placement_service    = PlacementService::get_instance();
    }

    /**
     * Check a new start for the whole appointment. Its own bookings never block it.
     * Staff: no booking window, buffers and customer double-bookings are warnings.
     * Customer: booking window and customer policy apply.
     *
     * @param int      $appointment_id
     * @param string   $datetime_start 'Y-m-d H:i:s' in site timezone.
     * @param int|null $agent_id       New agent; null keeps the current agent.
     * @param string   $audience       'staff' or 'customer'.
     * @param int[]    $also_moving    Bookings of other appointments moving in the same write; their old slots never block.
     * @return array{conflicts: array, policy: array}
     * @throws InvalidArgumentException On invalid datetime format.
     */
    public function check( int $appointment_id, string $datetime_start, ?int $agent_id, string $audience = 'staff', array $also_moving = [] ): array {
        [ $appointment, $agent ] = $this->load_context( $appointment_id, $agent_id );

        $active = $this->active_bookings( $appointment );

        $placement = $this->placement_service->place(
            [
                'datetime_start'     => $datetime_start,
                'duration'           => PlacementService::stored_duration( $appointment ),
                'buffer_before'      => (int) $appointment->buffer_before,
                'buffer_after'       => (int) $appointment->buffer_after,
                'service'            => $appointment->service,
                'agent'              => $agent,
                'location_id'        => $appointment->location_id ?? null,
                'audience'           => $audience,
                'seats'              => max( 1, array_sum( array_map( static fn( $b ) => (int) ( $b->seats ?? 1 ), $active ) ) ),
                'customer_ids'       => array_filter( array_map( static fn( $b ) => null === $b->customer_id ? null : (int) $b->customer_id, $active ) ),
                'moving_booking_ids' => array_merge( array_map( static fn( $b ) => (int) $b->booking_id, $appointment->bookings ), $also_moving ),
                'allow_join'         => false,
            ]
        );

        return [
            'conflicts' => $placement['result']['conflicts'],
            'policy'    => $placement['policy'],
        ];
    }

    /**
     * Commit the move after all conflicts are acknowledged.
     *
     * @param int      $appointment_id
     * @param string   $datetime_start     'Y-m-d H:i:s' in site timezone.
     * @param int|null $agent_id           New agent; null keeps the current agent.
     * @param string[] $acknowledged_codes Conflict codes from check(), or ["manager_override"] to force.
     * @param string   $audience           Audience the codes were checked with.
     * @return AppointmentModel Updated appointment with joined info.
     * @throws InvalidArgumentException When conflicts are not fully acknowledged.
     */
    public function commit( int $appointment_id, string $datetime_start, ?int $agent_id, array $acknowledged_codes, string $audience = 'staff' ): AppointmentModel {
        $override = in_array( self::MANAGER_OVERRIDE, $acknowledged_codes, true );
        if ( ! $override ) {
            $check   = $this->check( $appointment_id, $datetime_start, $agent_id, $audience );
            $missing = PlacementCore::acknowledgement_missing( $check['conflicts'], $acknowledged_codes, false );
            if ( ! empty( $missing ) ) {
                throw new InvalidArgumentException(
                    'Conflicts must be acknowledged before moving: ' . implode( ', ', $missing )
                );
            }
        }

        return $this->apply_move( $appointment_id, $datetime_start, $agent_id );
    }

    /**
     * Write the new start without checking; callers check first (commit(), customer reschedule).
     *
     * @param int      $appointment_id
     * @param string   $datetime_start 'Y-m-d H:i:s' in site timezone.
     * @param int|null $agent_id       New agent; null keeps the current agent.
     * @param int|null $replaces       Agent the new one replaces, keeping the others; null replaces them all.
     * @return AppointmentModel Updated appointment with joined info.
     */
    public function apply_move( int $appointment_id, string $datetime_start, ?int $agent_id, ?int $replaces = null ): AppointmentModel {
        [ $appointment ] = $this->load_context( $appointment_id, $agent_id );
        $time_fields     = $this->placement_service->time_fields(
            $datetime_start,
            PlacementService::stored_duration( $appointment ),
            (int) $appointment->buffer_before,
            (int) $appointment->buffer_after
        );

        // One update with the agent included, so the order guard sees the whole move.
        if ( null !== $agent_id ) {
            $time_fields['agent_ids'] = null === $replaces
                ? [ $agent_id ]
                : array_values( array_unique( array_map( static fn( $id ) => (int) $id === $replaces ? $agent_id : (int) $id, (array) $appointment->agent_ids ) ) );
        }
        $this->appointments_service->update( $appointment->appointment_id, $time_fields );

        return $this->appointments_service->find_by_id_with_info( $appointment->appointment_id );
    }

    /**
     * Bookings that still hold the appointment (pending or approved).
     *
     * @param AppointmentModel $appointment
     * @return array
     */
    private function active_bookings( AppointmentModel $appointment ): array {
        return array_values(
            array_filter(
                $appointment->bookings,
                static fn( $b ) => in_array( $b->book_status, [ BookStatusEnum::PENDING, BookStatusEnum::APPROVED ], true )
            )
        );
    }

    /**
     * @param int      $appointment_id
     * @param int|null $agent_id
     * @return array{0: AppointmentModel, 1: \Bookster\Models\AgentModel}
     */
    private function load_context( int $appointment_id, ?int $agent_id ): array {
        $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        return [ $appointment, $this->placement_service->move_agent( $appointment, $agent_id ) ];
    }
}
