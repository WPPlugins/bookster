<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Logger;
use Bookster\Features\Notice\ActionTriggers;
use Bookster\Features\Notice\TriggerCatalog;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;

/**
 * Turns the booking events of a request into one `bookster_trigger` per user action. Order actions wrap
 * their events in within_order(); everything else is a booking action. Triggers go out at shutdown, after
 * every COMMIT and before the async task queue is written; events of a rolled-back write are dropped.
 *
 * @method static TriggerService get_instance()
 */
class TriggerService extends BaseService {
    use SingletonTrait;

    /** Before PushService (5) and RegisterTasks (10) flush, so the pushes and notices a trigger queues still go out. */
    public const SHUTDOWN_PRIORITY = 4;

    /** @var array[] scope (null or order_id + trigger), trigger_by, events — in the order they started. */
    private $batches = [];

    /** @var int|null Index of the open order batch. */
    private $open_order = null;

    /** @var int Batches before this index belong to an earlier write and take no new events. */
    private $sealed = 0;

    protected function __construct() {
        add_action( 'bookster_booking_created', [ $this, 'record_booking_created' ], 5, 3 );
        add_action( 'bookster_booking_updated', [ $this, 'record_booking_updated' ], 5, 4 );
        add_action( 'bookster_booking_deleted', [ $this, 'record_booking_deleted' ], 5, 3 );
        add_action( 'bookster_appointment_updated', [ $this, 'record_appointment_moved' ], 5, 3 );
        add_action( 'shutdown', [ $this, 'emit' ], self::SHUTDOWN_PRIORITY );
    }

    /**
     * Runs $callback as one order action: the booking events it fires become one order trigger. Nested
     * calls join the outer action.
     *
     * @param int      $order_id
     * @param string   $trigger  TriggerCatalog order trigger.
     * @param callable $callback
     * @return mixed What $callback returns.
     */
    public function within_order( int $order_id, string $trigger, callable $callback ) {
        if ( null !== $this->open_order ) {
            return $callback();
        }
        $this->batches[]  = [
            'scope'      => [
                'order_id' => $order_id,
                'trigger'  => $trigger,
            ],
            'trigger_by' => null,
            'events'     => [],
        ];
        $this->open_order = count( $this->batches ) - 1;
        try {
            return $callback();
        } finally {
            $this->open_order = null;
        }
    }

    /**
     * Whether $order_id's action is open, so its booking events are left to the order trigger.
     *
     * @param int|null $order_id
     */
    public function in_order_action( ?int $order_id ): bool {
        return null !== $this->open_order && null !== $order_id && (int) $this->batches[ $this->open_order ]['scope']['order_id'] === $order_id;
    }

    /** A mark to pass to discard_since() when the write rolls back. */
    public function mark(): int {
        $this->sealed = count( $this->batches );
        return $this->sealed;
    }

    /**
     * Drops the events recorded since $mark: their write was rolled back.
     *
     * @param int $mark From mark().
     */
    public function discard_since( int $mark ) {
        array_splice( $this->batches, $mark );
        $this->sealed = min( $this->sealed, $mark );
        if ( null !== $this->open_order && $this->open_order >= $mark ) {
            $this->open_order = null;
        }
    }

    /**
     * @param BookingModel     $booking
     * @param AppointmentModel $appointment
     * @param array            $context
     */
    public function record_booking_created( $booking, $appointment, $context ) {
        $this->record( $booking, TriggerCatalog::booking_trigger_of( 'created', null, $booking->book_status, false ), $context );
    }

    /**
     * @param BookingModel     $booking
     * @param BookingModel     $old_booking
     * @param AppointmentModel $appointment
     * @param array            $context
     */
    public function record_booking_updated( $booking, $old_booking, $appointment, $context ) {
        $this->record( $booking, TriggerCatalog::booking_trigger_of( 'updated', $old_booking->book_status, $booking->book_status, false ), $context );
    }

    /**
     * @param BookingModel     $old_booking
     * @param AppointmentModel $old_appointment
     * @param array            $context
     */
    public function record_booking_deleted( $old_booking, $old_appointment, $context ) {
        $this->record( $old_booking, TriggerCatalog::booking_trigger_of( 'deleted', $old_booking->book_status, null, false ), $context );
    }

    /**
     * @param AppointmentModel $appointment
     * @param AppointmentModel $old_appointment
     * @param array            $context
     */
    public function record_appointment_moved( $appointment, $old_appointment, $context ) {
        if ( $appointment->datetime_start === $old_appointment->datetime_start && $appointment->datetime_end === $old_appointment->datetime_end ) {
            return;
        }
        foreach ( $appointment->bookings ?? [] as $booking ) {
            $this->record( $booking, TriggerCatalog::BOOKING_MOVED, $context );
        }
    }

    /**
     * Fires `bookster_trigger` once per root trigger: trigger, order_id (or null), booking_ids, trigger_by.
     */
    public function emit() {
        // A listener may write bookings and fire events of its own; those go out in the next pass.
        for ( $pass = 0; $pass < 3 && ! empty( $this->batches ); $pass++ ) {
            $batches          = $this->batches;
            $this->batches    = [];
            $this->open_order = null;
            $this->sealed     = 0;

            foreach ( $batches as $batch ) {
                foreach ( ActionTriggers::roots_of( $batch['events'], $batch['scope'] ) as $root ) {
                    $root['trigger_by'] = $batch['trigger_by'] ?? [];
                    try {
                        do_action( 'bookster_trigger', $root );
                    } catch ( \Throwable $ex ) {
                        // One failing listener must not stop the other triggers of the request.
                        Logger::log_throwable( $ex );
                    }
                }
            }
        }
    }

    /**
     * @param BookingModel $booking
     * @param string|null  $trigger
     * @param array        $context
     */
    private function record( $booking, ?string $trigger, $context ) {
        if ( null === $trigger ) {
            return;
        }
        $trigger_by = $context['trigger_by'] ?? [];
        $index      = $this->open_order;
        if ( null === $index ) {
            // Outside an order action, each event is its own action: a batch per actor keeps a staff
            // edit and a customer edit in one request apart.
            $last  = count( $this->batches ) - 1;
            $index = ( $last >= $this->sealed && null === $this->batches[ $last ]['scope'] && $this->batches[ $last ]['trigger_by'] === $trigger_by ) ? $last : null;
            if ( null === $index ) {
                $this->batches[] = [
                    'scope'      => null,
                    'trigger_by' => $trigger_by,
                    'events'     => [],
                ];
                $index           = count( $this->batches ) - 1;
            }
        }
        if ( null === $this->batches[ $index ]['trigger_by'] ) {
            $this->batches[ $index ]['trigger_by'] = $trigger_by;
        }
        $this->batches[ $index ]['events'][] = [
            'booking_id' => (int) $booking->booking_id,
            'order_id'   => null === $booking->order_id ? null : (int) $booking->order_id,
            'trigger'    => $trigger,
        ];
    }
}
