<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Logger;
use Bookster\Features\Runs\ActorType;
use Bookster\Features\Notice\ActionTriggers;
use Bookster\Features\Notice\TriggerCatalog;
use Bookster\Features\Record\RecordTypes;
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

    /** What a system change names as its `source`; the writer puts it in the event context. */
    public const SOURCES = [ 'google-calendar', 'payment-gateway', 'schedule', 'import' ];

    /** @var array[] scope (null or order_id + trigger), trigger_by, actor, events, roots (add-on triggers) — in the order they started. */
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
            'actor'      => null,
            'events'     => [],
            'roots'      => [],
        ];
        $this->open_order = count( $this->batches ) - 1;
        try {
            return $callback();
        } finally {
            $this->open_order = null;
        }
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
     * A status change records its named trigger, and any change to BOOKING_COLUMNS records booking.updated
     * with the old values, for a webhook's `previous`.
     *
     * @param BookingModel     $booking
     * @param BookingModel     $old_booking
     * @param AppointmentModel $appointment
     * @param array            $context
     */
    public function record_booking_updated( $booking, $old_booking, $appointment, $context ) {
        $this->record( $booking, TriggerCatalog::booking_trigger_of( 'updated', $old_booking->book_status, $booking->book_status, false ), $context );
        $before = self::changed( self::values_of( $old_booking, self::BOOKING_COLUMNS ), self::values_of( $booking, self::BOOKING_COLUMNS ) );
        if ( $before ) {
            $this->record( $booking, TriggerCatalog::BOOKING_UPDATED, $context, $before );
        }
    }

    /**
     * @param BookingModel     $old_booking
     * @param AppointmentModel $old_appointment
     * @param array            $context
     */
    public function record_booking_deleted( $old_booking, $old_appointment, $context ) {
        $gone = [
            'booking'     => $old_booking,
            'appointment' => $old_appointment,
        ];
        $this->record( $old_booking, TriggerCatalog::booking_trigger_of( 'deleted', $old_booking->book_status, null, false ), $context, [], $gone );
    }

    /**
     * A new time records booking.moved; any change to APPOINTMENT_COLUMNS (time, agent, service) records
     * booking.updated, for every booking of the appointment.
     *
     * @param AppointmentModel $appointment
     * @param AppointmentModel $old_appointment
     * @param array            $context
     */
    public function record_appointment_moved( $appointment, $old_appointment, $context ) {
        $moved  = $appointment->datetime_start !== $old_appointment->datetime_start || $appointment->datetime_end !== $old_appointment->datetime_end;
        $before = self::changed( self::appointment_values_of( $old_appointment ), self::appointment_values_of( $appointment ) );
        foreach ( $appointment->bookings ?? [] as $booking ) {
            if ( $moved ) {
                $this->record( $booking, TriggerCatalog::BOOKING_MOVED, $context );
            }
            if ( $before ) {
                $this->record( $booking, TriggerCatalog::BOOKING_UPDATED, $context, $before );
            }
        }
    }

    /**
     * Booking columns whose change is a booking.updated; their old values ride on the root's `before`.
     * `appointment_id` changes when a move joins or splits a group appointment.
     */
    public const BOOKING_COLUMNS = [ 'book_status', 'payment_status', 'customer_note', 'seats', 'total_amount', 'paid_amount', 'customer_id', 'appointment_id', 'booking_details', 'guest_info' ];

    /** Appointment columns whose change is a booking.updated for each of its bookings. */
    public const APPOINTMENT_COLUMNS = [ 'datetime_start', 'datetime_end', 'utc_datetime_start', 'abs_min_start', 'abs_min_end', 'service_id', 'location_id', 'staff_note', 'agent_ids' ];

    /**
     * @param object   $model
     * @param string[] $columns
     */
    private static function values_of( $model, array $columns ): array {
        $values = [];
        foreach ( $columns as $column ) {
            $value             = $model->$column ?? null;
            $values[ $column ] = null === $value || is_scalar( $value ) ? ( null === $value ? null : (string) $value ) : wp_json_encode( $value );
        }
        return $values;
    }

    /**
     * @param AppointmentModel $appointment
     */
    private static function appointment_values_of( $appointment ): array {
        $values = self::values_of( $appointment, array_diff( self::APPOINTMENT_COLUMNS, [ 'agent_ids' ] ) );
        // A loaded appointment carries its agents, not always agent_ids.
        $ids = array_map( 'intval', (array) ( $appointment->agent_ids ?? [] ) );
        if ( ! $ids ) {
            $ids = array_map( fn( $agent ) => (int) $agent->agent_id, (array) ( $appointment->agents ?? [] ) );
        }
        sort( $ids );
        $values['agent_ids'] = $ids;
        return $values;
    }

    /**
     * @param array $old Values before the write.
     * @param array $new Values after it.
     * @return array The old values of the keys that differ.
     */
    private static function changed( array $old, array $new ): array {
        $before = [];
        foreach ( $old as $key => $value ) {
            if ( $value !== ( $new[ $key ] ?? null ) ) {
                $before[ $key ] = $value;
            }
        }
        return $before;
    }

    /**
     * Records an add-on's trigger, such as a package purchase, to fire with the request's other triggers:
     * after COMMIT, and never when its write rolls back (exec_write() → discard_since()).
     *
     * @param string $trigger    A name registered through `bookster_trigger_catalog`, or a core one marked `recorded`.
     * @param int    $subject_id Id of the record the trigger is about, of the entry's subject type.
     * @param array  $root       More root keys: booking_ids, order_id, trigger_by, and the add-on's own. For
     *                           the actor (actor_of()): customer_id of a customer acting while logged out,
     *                           source of a change with no person behind it, actor_id of an API token's owner.
     *                           A core trigger may name another subject type in subject_type.
     * @return bool False for a name not in the catalog, which is not recorded.
     */
    public function record_trigger( string $trigger, int $subject_id, array $root = [] ): bool {
        $entry = TriggerCatalog::entry( $trigger );
        $core  = TriggerCatalog::CORE[ $trigger ] ?? null;
        if ( null === $entry || ( null !== $core && empty( $core['recorded'] ) ) ) {
            _doing_it_wrong( __METHOD__, esc_html( 'Register an addon trigger in bookster_trigger_catalog first: ' . $trigger ), '3.5.0' );
            return false;
        }
        $subject_type = null !== $core && isset( $root['subject_type'] ) ? (string) $root['subject_type'] : $entry['subject'];
        unset( $root['subject_type'] );
        $trigger_by      = $root['trigger_by'] ?? [];
        $actor           = self::actor_of( $root, $this->acting_customer_id( $root, isset( $root['customer_id'] ) ? (int) $root['customer_id'] : null ) );
        $this->batches[] = [
            'scope'      => null,
            'trigger_by' => $trigger_by,
            'actor'      => $actor,
            'events'     => [],
            'roots'      => [
                array_merge(
                    [
                        'order_id'    => null,
                        'booking_ids' => [],
                    ],
                    $root,
                    [
                        'trigger_by' => $trigger_by,
                        'trigger'    => $trigger,
                        'actor'      => $actor,
                        'subject'    => [
                            'type' => $subject_type,
                            'id'   => $subject_id,
                        ],
                    ]
                ),
            ],
        ];
        // Booking events recorded later are their own action, not part of this one.
        $this->sealed = count( $this->batches );
        return true;
    }

    /**
     * Who acted, read when the change is recorded: an emit at shutdown may run as another user. The one
     * actor shape of triggers, runs, notices and webhook bodies.
     *
     * @param array    $context     Event context: `trigger_by` ([ 'bookster', 'customer' | 'manager' | 'agent' ],
     *                              [ 'api-token' ], or anything else for the system), `actor_id` (an API token's
     *                              owner) and `source` (what changed it without a person: SOURCES). `user_id`: the staff user
     *                              when no one is logged in, as a webhook finishing their action.
     * @param int|null $customer_id The acting customer, for a customer actor (acting_customer_id()).
     * @return array{type: string, id: int|null, role: string|null, source: string|null} type: customer | staff | api | system.
     */
    public static function actor_of( array $context, ?int $customer_id = null ): array {
        $by    = self::by_of( $context );
        $actor = [
            'type'   => ActorType::SYSTEM,
            'id'     => null,
            'role'   => null,
            'source' => null,
        ];
        if ( 'customer' === $by ) {
            $actor['type'] = ActorType::CUSTOMER;
            $actor['id']   = $customer_id ? $customer_id : null;
        } elseif ( 'manager' === $by || 'agent' === $by ) {
            // A webhook that finishes a staff action runs as no one: the user who started it is in `user_id`.
            $user_id       = (int) get_current_user_id();
            $user_id       = $user_id > 0 ? $user_id : (int) ( $context['user_id'] ?? 0 );
            $actor['type'] = ActorType::STAFF;
            $actor['id']   = $user_id > 0 ? $user_id : null;
            $actor['role'] = $by;
        } elseif ( 'api-token' === $by ) {
            $owner         = (int) ( $context['actor_id'] ?? 0 );
            $actor['type'] = ActorType::API;
            $actor['id']   = $owner > 0 ? $owner : null;
        } else {
            $source          = $context['source'] ?? null;
            $actor['source'] = in_array( $source, self::SOURCES, true ) ? $source : 'unknown';
            if ( 'unknown' === $actor['source'] && ! self::$warned_unknown ) {
                // Once per request: a writer that names no source fires many events.
                self::$warned_unknown = true;
                Logger::log_warning( 'A change with no person behind it names no source', [ 'trigger_by' => $context['trigger_by'] ?? [] ] );
            }
        }//end if
        return $actor;
    }

    /** @var bool */
    private static $warned_unknown = false;

    /**
     * @param array $context Event context.
     * @return string|null customer | manager | agent | api-token, or null for the system.
     */
    private static function by_of( array $context ): ?string {
        $trigger_by = (array) ( $context['trigger_by'] ?? [] );
        $by         = 'bookster' === ( $trigger_by[0] ?? null ) ? ( $trigger_by[1] ?? null ) : ( $trigger_by[0] ?? null );
        return is_string( $by ) ? $by : null;
    }

    /**
     * The customer acting: the logged-in user's customer record, else the booking's own customer (a guest
     * acts only on their own booking). A group appointment's move records every booking in it, so the
     * booking's customer alone could name another guest.
     *
     * @param array    $context
     * @param int|null $booking_customer_id
     */
    private function acting_customer_id( array $context, ?int $booking_customer_id ): ?int {
        if ( 'customer' !== self::by_of( $context ) ) {
            return null;
        }
        $user_id = (int) get_current_user_id();
        if ( $user_id > 0 ) {
            if ( ! array_key_exists( $user_id, $this->customer_of_user ) ) {
                $customer                           = CustomersService::get_instance()->find_one_with_info( [ 'wp_user_id' => $user_id ] );
                $this->customer_of_user[ $user_id ] = null === $customer ? null : (int) $customer->customer_id;
            }
            if ( null !== $this->customer_of_user[ $user_id ] ) {
                return $this->customer_of_user[ $user_id ];
            }
        }
        return $booking_customer_id;
    }

    /** @var array<int, int|null> Customer id per WP user, looked up once a request. */
    private $customer_of_user = [];

    /**
     * Fires `bookster_trigger` once per root trigger: trigger, order_id (or null), booking_ids, trigger_by,
     * subject (type + id of the booking or order), actor (actor_of()), before (old BOOKING_COLUMNS and
     * APPOINTMENT_COLUMNS values by booking id) and gone (deleted bookings as they were, by booking id).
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
                    $root['subject']    = self::subject_of( $root );
                    $root['actor']      = $batch['actor'];
                    // A booking made or deleted in this action has no `previous`.
                    $root['before']   = in_array( TriggerCatalog::action_of( $root['trigger'] ), [ 'created', 'deleted' ], true ) ? [] : self::of_bookings( $batch, $root['booking_ids'], 'before' );
                    $root['gone']     = self::of_bookings( $batch, $root['booking_ids'], 'gone' );
                    $batch['roots'][] = $root;
                }
                foreach ( $batch['roots'] as $root ) {
                    try {
                        do_action( 'bookster_trigger', $root );
                    } catch ( \Throwable $ex ) {
                        // One failing listener must not stop the other triggers of the request.
                        Logger::log_throwable( $ex );
                    }
                }
            }
        }//end for
        try {
            // For listeners that act once per request, such as in-app alerts merging a batch's roots.
            do_action( 'bookster_triggers_emitted' );
        } catch ( \Throwable $ex ) {
            Logger::log_throwable( $ex );
        }
    }

    /**
     * @param array $root A booking or order root from ActionTriggers.
     * @return array{type: string, id: int}
     */
    private static function subject_of( array $root ): array {
        $type = TriggerCatalog::CORE[ $root['trigger'] ]['subject'] ?? RecordTypes::BOOKING;
        return [
            'type' => $type,
            'id'   => RecordTypes::ORDER === $type ? (int) $root['order_id'] : (int) ( $root['booking_ids'][0] ?? 0 ),
        ];
    }

    /**
     * @param BookingModel $booking
     * @param string|null  $trigger
     * @param array        $context
     * @param array        $before  Old values of the columns that changed.
     * @param array|null   $gone    A deleted booking as it was: `booking`, `appointment`.
     */
    private function record( $booking, ?string $trigger, $context, array $before = [], ?array $gone = null ) {
        if ( null === $trigger ) {
            return;
        }
        $context    = (array) $context;
        $trigger_by = $context['trigger_by'] ?? [];
        // Who acted, apart from the customer id: an event with another source or token owner is another action.
        $who   = [ $trigger_by, $context['source'] ?? null, $context['actor_id'] ?? null ];
        $index = $this->open_order;
        if ( null === $index ) {
            // Outside an order action, each event is its own action: a batch per actor keeps a staff
            // edit and a customer edit in one request apart.
            $last  = count( $this->batches ) - 1;
            $index = ( $last >= $this->sealed && null === $this->batches[ $last ]['scope'] && ( $this->batches[ $last ]['who'] ?? null ) === $who ) ? $last : null;
            if ( null === $index ) {
                $this->batches[] = [
                    'scope'      => null,
                    'trigger_by' => null,
                    'events'     => [],
                    'roots'      => [],
                ];
                $index           = count( $this->batches ) - 1;
            }
        }
        if ( null === $this->batches[ $index ]['trigger_by'] ) {
            $this->batches[ $index ]['trigger_by'] = $trigger_by;
            $this->batches[ $index ]['who']        = $who;
            $this->batches[ $index ]['actor']      = self::actor_of( $context, $this->acting_customer_id( $context, isset( $booking->customer_id ) ? (int) $booking->customer_id : null ) );
        }
        $booking_id                          = (int) $booking->booking_id;
        $this->batches[ $index ]['events'][] = [
            'booking_id' => $booking_id,
            'order_id'   => null === $booking->order_id ? null : (int) $booking->order_id,
            'trigger'    => $trigger,
        ];
        if ( $before ) {
            // The first old value of a column is the one before the action.
            $this->batches[ $index ]['before'][ $booking_id ] = ( $this->batches[ $index ]['before'][ $booking_id ] ?? [] ) + $before;
        }
        if ( null !== $gone ) {
            $this->batches[ $index ]['gone'][ $booking_id ] = $gone;
        }
    }

    /**
     * @param array  $batch
     * @param int[]  $booking_ids
     * @param string $key   `before` or `gone`.
     * @return array By booking id, for the root's bookings only.
     */
    private static function of_bookings( array $batch, array $booking_ids, string $key ): array {
        return array_intersect_key( $batch[ $key ] ?? [], array_flip( $booking_ids ) );
    }
}
