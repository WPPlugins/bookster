<?php
namespace Bookster\Services;

use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Slot\PlacementCore;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingMetaModel;
use Bookster\Models\BookingModel;
use Bookster\Models\TransactionModel;

/**
 * Move one booking to a new time: the whole appointment when it is the only active booking,
 * otherwise into a new appointment (split) or into an existing group (join). Canceled bookings
 * stay on the source; the source is deleted only when no booking is left on it.
 *
 * The check places the booking; commit() checks again, needs every conflict acknowledged (or
 * "manager_override"), writes and fires the move events. apply() writes a checked move.
 *
 * @parity none — WP-dependent (DB + settings reads).
 * @method static BookingPlacementService get_instance()
 */
class BookingPlacementService extends BaseService {
    use SingletonTrait;

    /** @var BookingsService */
    private $bookings_service;
    /** @var AppointmentsService */
    private $appointments_service;
    /** @var AppointmentMoveService */
    private $appointment_move_service;
    /** @var PlacementService */
    private $placement_service;
    /** @var BookingEventService */
    private $booking_event_service;

    protected function __construct() {
        $this->bookings_service         = BookingsService::get_instance();
        $this->appointments_service     = AppointmentsService::get_instance();
        $this->appointment_move_service = AppointmentMoveService::get_instance();
        $this->placement_service        = PlacementService::get_instance();
        $this->booking_event_service    = BookingEventService::get_instance();
    }

    /**
     * @param int      $booking_id
     * @param string   $datetime_start 'Y-m-d H:i:s' in site timezone.
     * @param int|null $agent_id       New agent; null keeps the current agent.
     * @param string   $audience       'staff' or 'customer'.
     * @return array{conflicts: array, policy: array, outcome: array, target_appointment_id: ?int, new_capacity: int}
     * @throws InvalidArgumentException On an invalid datetime, a missing agent, a canceled booking, or a move onto its own appointment.
     */
    public function check( int $booking_id, string $datetime_start, ?int $agent_id, string $audience = 'staff' ): array {
        $booking = $this->bookings_service->get_booking( $booking_id );
        if ( BookStatusEnum::CANCELED === $booking->book_status ) {
            throw new InvalidArgumentException( __( 'A canceled booking cannot be moved.', 'bookster' ) );
        }
        $appointment = $this->appointments_service->find_by_id_with_info( (int) $booking->appointment_id );
        $agent       = $this->placement_service->move_agent( $appointment, $agent_id );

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
                'seats'              => max( 1, (int) ( $booking->seats ?? 1 ) ),
                'customer_ids'       => null === $booking->customer_id ? [] : [ (int) $booking->customer_id ],
                'moving_booking_ids' => [ $booking_id ],
                'context'            => [ 'booking_move' => $booking_id ],
            ]
        );

        $target    = $placement['result']['target'];
        $target_id = 'join' === $target['kind'] ? (int) $target['appointment_id'] : null;
        if ( $target_id === (int) $appointment->appointment_id ) {
            throw new InvalidArgumentException( __( 'The booking is already at this time.', 'bookster' ) );
        }

        $outcome = PlacementCore::move_outcome(
            array_map(
                static fn( $b ) => [
                    'booking_id' => (int) $b->booking_id,
                    'status'     => $b->book_status,
                ],
                $appointment->bookings
            ),
            [ $booking_id ],
            $target['kind']
        );

        return [
            'conflicts'             => $placement['result']['conflicts'],
            'policy'                => $placement['policy'],
            'outcome'               => $outcome,
            'target_appointment_id' => $target_id,
            'new_capacity'          => (int) $placement['request']['new_capacity'],
        ];
    }

    /**
     * @param int      $booking_id
     * @param string   $datetime_start     'Y-m-d H:i:s' in site timezone.
     * @param int|null $agent_id           New agent; null keeps the current agent.
     * @param string[] $acknowledged_codes Conflict codes from check(), or ["manager_override"].
     * @param string[] $trigger_by         Event context, e.g. ['bookster', 'manager'].
     * @return AppointmentModel The appointment the booking is now in.
     * @throws InvalidArgumentException When conflicts are not fully acknowledged.
     */
    public function commit( int $booking_id, string $datetime_start, ?int $agent_id, array $acknowledged_codes, array $trigger_by ): AppointmentModel {
        $check = $this->check( $booking_id, $datetime_start, $agent_id, 'staff' );
        // The manager override doesn't pass it: the write itself would fail.
        SlotEnforcementService::reject_customer_canceled(
            $check['conflicts'],
            'staff',
            [
                'booking_id'     => $booking_id,
                'datetime_start' => $datetime_start,
                'trigger_by'     => $trigger_by,
            ]
        );
        $override = in_array( AppointmentMoveService::MANAGER_OVERRIDE, $acknowledged_codes, true );
        $missing  = PlacementCore::acknowledgement_missing( $check['conflicts'], $acknowledged_codes, $override );
        if ( ! empty( $missing ) ) {
            throw new InvalidArgumentException( 'Conflicts must be acknowledged before moving: ' . implode( ', ', $missing ) );
        }

        return $this->apply( $booking_id, $datetime_start, $agent_id, $check, $trigger_by );
    }

    /**
     * Write a move check() returned; the caller has decided it may happen.
     *
     * @param int      $booking_id
     * @param string   $datetime_start 'Y-m-d H:i:s' in site timezone.
     * @param int|null $agent_id       New agent; null keeps the current agent.
     * @param array    $check          check() result for the same arguments.
     * @param string[] $trigger_by     Event context.
     * @return AppointmentModel The appointment the booking is now in.
     */
    public function apply( int $booking_id, string $datetime_start, ?int $agent_id, array $check, array $trigger_by ): AppointmentModel {
        $booking = $this->bookings_service->get_booking( $booking_id );
        // Rehoming writes bookings directly, so the order policy is checked here.
        OrderGuardService::get_instance()->check_booking_move( $booking );

        $source_id  = (int) $booking->appointment_id;
        $old_source = $this->appointments_service->find_by_id_with_info( $source_id );
        $outcome    = $check['outcome'];

        if ( 'move' === $outcome['source'] ) {
            $appointment = $this->appointment_move_service->apply_move( $source_id, $datetime_start, $agent_id );
            $this->booking_event_service->fire_appointment_updated( $appointment, $old_source, self::context( $trigger_by, $source_id, $source_id ) );
            return $appointment;
        }

        $old_target = null;
        if ( 'join' === $outcome['target'] ) {
            $target_id  = (int) $check['target_appointment_id'];
            $old_target = $this->appointments_service->find_by_id_with_info( $target_id );
        } else {
            $target_id = $this->create_target( $old_source, $datetime_start, $agent_id, $check['new_capacity'] );
        }
        $context = self::context( $trigger_by, $source_id, $target_id );

        // Writes first; listeners with outside effects (calendar sync, notifications) run after.
        $delete_source = 'delete' === $outcome['source'];
        $this->rehome( $outcome['rehomed_booking_ids'], $old_source, $target_id, $delete_source, in_array( 'customer', $trigger_by, true ) ? 'customer' : 'staff' );
        if ( $delete_source ) {
            // Calendar sync reads the source's metas, so this runs before they are removed.
            $this->booking_event_service->fire_appointment_before_delete( $old_source, $context );
            $this->appointments_service->delete( $source_id );
        }

        $target = $this->appointments_service->find_by_id_with_info( $target_id );
        if ( null === $old_target ) {
            $this->booking_event_service->fire_appointment_created( $target, $context, false );
        } else {
            $this->booking_event_service->fire_appointment_updated( $target, $old_target, $context );
        }

        foreach ( $outcome['rehomed_booking_ids'] as $moved_id ) {
            $old = $this->find_booking( $old_source, (int) $moved_id );
            $new = $this->find_booking( $target, (int) $moved_id );
            if ( null !== $old && null !== $new ) {
                $this->booking_event_service->fire_booking_updated( $new, $old, $target, $context );
            }
        }

        if ( $delete_source ) {
            $this->booking_event_service->fire_appointment_deleted( $old_source, $context, false );
        } else {
            $this->booking_event_service->fire_appointment_updated( $this->appointments_service->find_by_id_with_info( $source_id ), $old_source, $context );
        }

        return $target;
    }

    /**
     * A new appointment for a split: the source's service, location, length, buffers and staff note
     * at the new start, sized by the service's capacity for new groups.
     *
     * @param AppointmentModel $source
     * @param string           $datetime_start
     * @param int|null         $agent_id
     * @param int              $capacity
     * @return int The new appointment's ID.
     */
    private function create_target( AppointmentModel $source, string $datetime_start, ?int $agent_id, int $capacity ): int {
        $time_fields = $this->placement_service->time_fields(
            $datetime_start,
            PlacementService::stored_duration( $source ),
            (int) $source->buffer_before,
            (int) $source->buffer_after
        );

        $appointment = $this->appointments_service->insert(
            array_merge(
                $time_fields,
                [
                    'service_id'           => (int) $source->service_id,
                    'advanced_duration_id' => $source->advanced_duration_id ?? null,
                    'location_id'          => $source->location_id ?? null,
                    'capacity'             => max( 1, $capacity ),
                    'buffer_before'        => (int) $source->buffer_before,
                    'buffer_after'         => (int) $source->buffer_after,
                    'staff_note'           => $source->staff_note ?? null,
                    'agent_ids'            => [ (int) $this->placement_service->move_agent( $source, $agent_id )->agent_id ],
                ]
            )
        );

        return (int) $appointment->appointment_id;
    }

    /**
     * Point bookings, their metas and their transactions at the target. Older metas and
     * transactions have no booking_id: they belong to the booking of the same customer (one booking
     * per customer per appointment). When the source is about to be deleted every booking has left,
     * so all its booking metas and transactions follow and none are deleted with it.
     *
     * @param int[]            $booking_ids
     * @param AppointmentModel $source
     * @param int              $target_id
     * @param bool             $all        The source is deleted after this.
     * @param string           $audience   'customer' or 'staff', for the duplicate-booking message.
     */
    private function rehome( array $booking_ids, AppointmentModel $source, int $target_id, bool $all, string $audience ): void {
        global $wpdb;
        if ( empty( $booking_ids ) ) {
            return;
        }

        $booking_ids  = array_map( 'intval', $booking_ids );
        $customer_ids = [];
        foreach ( $source->bookings as $booking ) {
            if ( in_array( (int) $booking->booking_id, $booking_ids, true ) && null !== $booking->customer_id ) {
                $customer_ids[] = (int) $booking->customer_id;
            }
        }

        $on_source  = $wpdb->prepare( 'appointment_id = %d', (int) $source->appointment_id );
        $by_booking = BookingModel::build_in_query( $booking_ids, '%d', 'booking_id' );
        if ( $all ) {
            $owned = $on_source;
        } elseif ( empty( $customer_ids ) ) {
            $owned = $by_booking;
        } else {
            $owned = "($by_booking OR (booking_id IS NULL AND $on_source AND " . BookingModel::build_in_query( $customer_ids, '%d', 'customer_id' ) . '))';
        }

        if ( false === BookingModel::update_where( [ 'appointment_id' => $target_id ], [ 'raw' => $by_booking ] ) ) {
            SlotEnforcementService::reject_duplicate_booking(
                (string) $wpdb->last_error,
                $audience,
                $target_id,
                $customer_ids,
                [ 'booking_ids' => $booking_ids ]
            );
            throw new \Exception( esc_html( 'Error Moving Booking: ' . $wpdb->last_error ) );
        }
        $results = [
            BookingMetaModel::update_where( [ 'appointment_id' => $target_id ], [ 'raw' => $owned ] ),
            TransactionModel::update_where( [ 'appointment_id' => $target_id ], [ 'raw' => $owned ] ),
        ];
        if ( in_array( false, $results, true ) ) {
            throw new \Exception( esc_html( 'Error Moving Booking: ' . $wpdb->last_error ) );
        }
    }

    /**
     * @param string[] $trigger_by
     * @param int      $from
     * @param int      $to
     * @return array{trigger_by: string[], move: array{from: int, to: int}}
     */
    private static function context( array $trigger_by, int $from, int $to ): array {
        return [
            'trigger_by' => $trigger_by,
            'move'       => [
                'from' => $from,
                'to'   => $to,
            ],
        ];
    }

    private function find_booking( AppointmentModel $appointment, int $booking_id ): ?BookingModel {
        foreach ( $appointment->bookings as $booking ) {
            if ( (int) $booking->booking_id === $booking_id ) {
                return $booking;
            }
        }
        return null;
    }
}
