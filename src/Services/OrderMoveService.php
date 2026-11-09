<?php
namespace Bookster\Services;

use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Errors\SlotUnavailableException;
use Bookster\Features\Errors\WpErrorException;
use Bookster\Features\Order\OrderMoveItems;
use Bookster\Features\Order\SeriesItems;
use Bookster\Features\Slot\PlacementCore;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AppointmentModel;

/**
 * Move several appointments of one order together, all or none. The caller sends each
 * appointment's target; callers run commit() inside one DB transaction and AgentLock
 * (agents_to_lock()), and fire events after COMMIT.
 *
 * @parity none — WP-dependent (DB + settings reads).
 * @method static OrderMoveService get_instance()
 */
class OrderMoveService extends BaseService {
    use SingletonTrait;

    /** @var AppointmentsService */
    private $appointments_service;
    /** @var AppointmentMoveService */
    private $appointment_move_service;
    /** @var PlacementService */
    private $placement_service;
    /** @var OrderGuardService */
    private $order_guard;
    /** @var OrdersService */
    private $orders_service;

    protected function __construct() {
        $this->appointments_service     = AppointmentsService::get_instance();
        $this->appointment_move_service = AppointmentMoveService::get_instance();
        $this->placement_service        = PlacementService::get_instance();
        $this->order_guard              = OrderGuardService::get_instance();
        $this->orders_service           = OrdersService::get_instance();
    }

    /**
     * Agents to lock, read before the write's own validation so the lock is taken first. Bad
     * items lock nothing: the write rejects them.
     *
     * @param mixed $items Raw items.
     * @return int[]
     */
    public function agents_to_lock( $items ): array {
        try {
            $items = OrderMoveItems::parse( $items );
            $old   = [];
            foreach ( $items as $item ) {
                $old[ $item['appointment_id'] ] = (array) $this->appointments_service->find_by_id_with_info( $item['appointment_id'] )->agent_ids;
            }
        } catch ( InvalidArgumentException | NotFoundException $ex ) {
            return [];
        }
        return OrderMoveItems::agent_ids( $items, $old );
    }

    /**
     * Appointments of the order that may still move, earliest first.
     *
     * @param int      $order_id
     * @param int|null $agent_id   Only this agent's appointments; null for all.
     * @param bool     $started_ok A manager may correct a past one.
     * @return AppointmentModel[]
     */
    public function movable( int $order_id, ?int $agent_id = null, bool $started_ok = false ): array {
        $this->orders_service->get_order( $order_id );
        $now     = gmdate( 'Y-m-d H:i:s' );
        $movable = [];
        $active  = array_filter(
            $this->orders_service->get_bookings( $order_id ),
            static fn( $booking ) => in_array( $booking->book_status, [ BookStatusEnum::PENDING, BookStatusEnum::APPROVED ], true )
        );
        foreach ( array_unique( array_map( static fn( $booking ) => (int) $booking->appointment_id, $active ) ) as $appointment_id ) {
            $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
            if ( null !== $agent_id && ! in_array( $agent_id, array_map( 'intval', (array) $appointment->agent_ids ), true ) ) {
                continue;
            }
            if ( null === OrderMoveItems::ineligible_reason( self::eligibility_input( $appointment ), $order_id, $now, $started_ok ) ) {
                $movable[] = $appointment;
            }
        }
        usort( $movable, static fn( $a, $b ) => strcmp( $a->datetime_start, $b->datetime_start ) );
        return $movable;
    }

    /**
     * The appointments the items move, validated against the order and its policy.
     *
     * @param int        $order_id
     * @param mixed      $items  Raw items.
     * @param int[]|null $locked Agents the caller locked; null for a check.
     * @param bool       $started_ok A manager may correct a past one.
     * @return array{items: array, appointments: array<int, AppointmentModel>, overlaps: array<int, int[]>}
     * @throws WpErrorException 409 `agent_locked` when an appointment changed agent after the lock list was read.
     */
    public function load( int $order_id, $items, ?array $locked = null, bool $started_ok = false ): array {
        $order        = $this->orders_service->get_order( $order_id );
        $items        = OrderMoveItems::parse( $items );
        $appointments = [];
        foreach ( $items as $item ) {
            $appointments[ $item['appointment_id'] ] = $this->appointments_service->find_by_id_with_info( $item['appointment_id'] );
        }

        OrderMoveItems::reject_ineligible( array_map( [ self::class, 'eligibility_input' ], array_values( $appointments ) ), $order_id, gmdate( 'Y-m-d H:i:s' ), $started_ok );
        $overlaps = $this->overlaps_or_throw( $appointments, $items, $started_ok );
        $this->order_guard->check_order_move( $order, array_keys( $appointments ) );

        if ( null !== $locked ) {
            $needed = OrderMoveItems::agent_ids( $items, array_map( static fn( $appointment ) => (array) $appointment->agent_ids, $appointments ) );
            if ( ! empty( array_diff( $needed, $locked ) ) ) {
                throw new WpErrorException( new \WP_Error( 'agent_locked', __( "Sorry, we're processing another request for this time. Please try again.", 'bookster' ), [ 'status' => 409 ] ) );
            }
        }

        return [
            'items'        => $items,
            'appointments' => $appointments,
            'overlaps'     => $overlaps,
        ];
    }

    /**
     * Appointments that overlap each other at their targets. Those that already did only warn, so an
     * old mistake never traps staff; a move can't add a new one. The same shift for all never does,
     * so that takes a request by hand or moving several onto one agent.
     *
     * @param array<int, AppointmentModel> $appointments
     * @param array                        $items
     * @param bool                         $started_ok
     * @return array<int, int[]> appointment_id => the ones it overlaps, each already overlapping.
     * @throws InvalidArgumentException On a new overlap, a target that can't hold the session, or one in the past without `$started_ok`.
     */
    private function overlaps_or_throw( array $appointments, array $items, bool $started_ok ): array {
        $format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
        $target = [];
        foreach ( $items as $item ) {
            try {
                $target[ $item['appointment_id'] ] = $this->target_times( $appointments[ $item['appointment_id'] ], $item );
            } catch ( InvalidArgumentException $ex ) {
                throw new InvalidArgumentException(
                    sprintf( '%s: %s', mysql2date( $format, $item['datetime_start'] ), $ex->getMessage() ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- shown as plain text.
                );
            }
            // A session staff may not touch once started can't be sent into the past either.
            if ( ! $started_ok && $target[ $item['appointment_id'] ]['datetime_start'] <= current_time( 'mysql' ) ) {
                throw new InvalidArgumentException(
                    sprintf(
                        /* translators: %s: the session's new date and time */
                        __( 'This move would put a session in the past: %s.', 'bookster' ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- shown as plain text.
                        mysql2date( $format, $item['datetime_start'] )
                    )
                );
            }
        }
        $current = array_map(
            static fn( $appointment ) => [
                'datetime_start'      => $appointment->datetime_start,
                'datetime_end'        => $appointment->datetime_end,
                'busy_datetime_start' => $appointment->busy_datetime_start,
                'busy_datetime_end'   => $appointment->busy_datetime_end,
                'agent_ids'           => (array) $appointment->agent_ids,
            ],
            $appointments
        );
        $already = SeriesItems::overlapping_pairs( $current );

        $overlaps = [];
        foreach ( SeriesItems::overlapping_pairs( $target ) as $pair ) {
            if ( ! in_array( $pair, $already, true ) ) {
                throw new InvalidArgumentException(
                    sprintf(
                        /* translators: 1, 2: the two sessions' dates and times */
                        __( 'Two sessions would overlap after this move: %1$s and %2$s. Move them one at a time.', 'bookster' ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- shown as plain text.
                        mysql2date( $format, $target[ $pair[0] ]['datetime_start'] ),
                        mysql2date( $format, $target[ $pair[1] ]['datetime_start'] )
                    )
                );
            }
            $overlaps[ $pair[0] ][] = $pair[1];
            $overlaps[ $pair[1] ][] = $pair[0];
        }
        return $overlaps;
    }

    /**
     * Conflicts of every item at its target. The old slots of every moving appointment never block.
     *
     * @param array $loaded load() result.
     * @return array<int, array{appointment_id: int, datetime_start: string, conflicts: array, policy: array}>
     */
    public function check( array $loaded ): array {
        $moving = [];
        foreach ( $loaded['appointments'] as $appointment ) {
            foreach ( $appointment->bookings as $booking ) {
                $moving[] = (int) $booking->booking_id;
            }
        }

        return array_map(
            function ( $item ) use ( $moving, $loaded ) {
                $check       = $this->appointment_move_service->check( $item['appointment_id'], $item['datetime_start'], $item['agent_id'], 'staff', $moving );
                $conflicts   = $check['conflicts'];
                $overlapping = $loaded['overlaps'][ $item['appointment_id'] ] ?? [];
                if ( ! empty( $overlapping ) ) {
                    $conflicts[] = [
                        'code'  => 'customer_busy',
                        'layer' => 'appointment',
                        'with'  => $overlapping[0],
                    ];
                }
                return [
                    'appointment_id' => $item['appointment_id'],
                    'datetime_start' => $item['datetime_start'],
                    'conflicts'      => $conflicts,
                    'policy'         => $check['policy'],
                ];
            },
            $loaded['items']
        );
    }

    /**
     * Rejects the whole move when any item has a conflict the caller may not pass.
     *
     * @param array    $checked      check() result.
     * @param string[] $acknowledged Conflict codes from the check, or ["manager_override"].
     * @param bool     $may_override Staff may book over enforced conflicts; agents may not.
     * @param array    $context      Logged with the reject.
     * @throws SlotUnavailableException 409 listing the rejected items.
     */
    public function reject_unacknowledged( array $checked, array $acknowledged, bool $may_override, array $context ): void {
        if ( $may_override && in_array( AppointmentMoveService::MANAGER_OVERRIDE, $acknowledged, true ) ) {
            return;
        }

        $rejected = [];
        $codes    = [];
        foreach ( $checked as $item ) {
            $placement = [
                'result' => [ 'conflicts' => $item['conflicts'] ],
                'policy' => $item['policy'],
            ];
            $missing   = ! $may_override && SlotEnforcementService::must_reject( $placement )
                ? array_column( $item['conflicts'], 'code' )
                : PlacementCore::acknowledgement_missing( $item['conflicts'], $acknowledged, false );
            if ( ! empty( $missing ) ) {
                $rejected[] = [
                    'appointment_id' => $item['appointment_id'],
                    'datetime_start' => $item['datetime_start'],
                    'conflicts'      => $missing,
                ];
                $codes      = array_merge( $codes, $missing );
            }
        }
        if ( empty( $rejected ) ) {
            return;
        }

        throw SlotUnavailableException::conflict(
            __( 'Some appointments in this order are not available.', 'bookster' ),
            $codes,
            array_merge( $context, [ 'items' => $rejected ] ),
            [ 'items' => $rejected ]
        );
    }

    /**
     * @param mixed $acknowledged Raw `acknowledged` from the request.
     * @return string[]
     */
    public static function acknowledged( $acknowledged ): array {
        return is_array( $acknowledged ) ? array_values( array_map( 'sanitize_text_field', array_filter( $acknowledged, 'is_string' ) ) ) : [];
    }

    /**
     * @param array $moved apply() result.
     * @return array The committed move's response.
     */
    public static function to_response( array $moved ): array {
        return [ 'appointments' => array_map( static fn( $pair ) => $pair['new']->to_array(), $moved ) ];
    }

    /**
     * Write every item. Callers check first (reject_unacknowledged()).
     *
     * @param array $loaded load() result.
     * @return array<int, array{old: AppointmentModel, new: AppointmentModel}>
     */
    public function apply( array $loaded ): array {
        return $this->order_guard->as_order(
            function () use ( $loaded ) {
                return array_map(
                    fn( $item ) => [
                        'old' => $loaded['appointments'][ $item['appointment_id'] ],
                        'new' => $this->appointment_move_service->apply_move( $item['appointment_id'], $item['datetime_start'], $item['agent_id'], $item['replaces_agent_id'] ),
                    ],
                    $loaded['items']
                );
            }
        );
    }

    private static function eligibility_input( AppointmentModel $appointment ): array {
        return [
            'appointment_id'     => $appointment->appointment_id,
            'utc_datetime_start' => $appointment->utc_datetime_start,
            'bookings'           => array_map( static fn( $booking ) => $booking->to_array(), $appointment->bookings ),
        ];
    }

    /**
     * @param AppointmentModel $appointment
     * @param array            $item
     * @return array busy_datetime_start / busy_datetime_end at the target.
     */
    private function target_times( AppointmentModel $appointment, array $item ): array {
        return $this->placement_service->time_fields(
            $item['datetime_start'],
            PlacementService::stored_duration( $appointment ),
            (int) $appointment->buffer_before,
            (int) $appointment->buffer_after
        ) + [ 'agent_ids' => null !== $item['agent_id'] ? [ $item['agent_id'] ] : (array) $appointment->agent_ids ];
    }
}
