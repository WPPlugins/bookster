<?php
namespace Bookster\Features\Activity;

use Bookster\Features\Auth\Caps;
use Bookster\Features\Logger;
use Bookster\Features\Notice\TriggerCatalog;
use Bookster\Features\Record\RecordTypes;
use Bookster\Features\Runs\ActorType;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AppointmentModel;
use Bookster\Models\AssignmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\OrderModel;

/**
 * Writes a save's activity rows from the request's root triggers, once they all went out: one row per
 * appointment per actor (ActivitySave). Triggers fire after COMMIT, so a rolled-back write leaves no row.
 *
 * @method static ActivityWriter get_instance()
 */
class ActivityWriter {
    use SingletonTrait;

    /** @var array<string, array{actor: array, roots: array[]}> By actor. */
    private $saves = [];

    protected function __construct() {
        add_action( 'bookster_trigger', [ $this, 'collect' ] );
        add_action( 'bookster_triggers_emitted', [ $this, 'write' ] );
        add_action( 'bookster_appointment_deleted', [ $this, 'forget_appointment' ], 10, 2 );
    }

    /**
     * @param array $root A root trigger, from TriggerService::emit().
     */
    public function collect( array $root ) {
        if ( ! isset( TriggerCatalog::CORE[ $root['trigger'] ?? '' ] ) || TriggerCatalog::KIND_EVENT !== TriggerCatalog::CORE[ $root['trigger'] ]['kind'] ) {
            return;
        }
        $actor = (array) ( $root['actor'] ?? [] );
        $key   = wp_json_encode( $actor );
        if ( ! isset( $this->saves[ $key ] ) ) {
            $this->saves[ $key ] = [
                'actor' => $actor,
                'roots' => [],
            ];
        }
        $this->saves[ $key ]['roots'][] = $root;
    }

    public function write() {
        $saves       = $this->saves;
        $this->saves = [];
        if ( ! $saves || ! ActivityStore::ready() ) {
            return;
        }
        // A payment or refund and the save that changed the same booking may come from different actors.
        $money = [];
        foreach ( $saves as $save ) {
            foreach ( $save['roots'] as $root ) {
                if ( isset( ActivitySave::MONEY[ $root['trigger'] ] ) ) {
                    $money += array_fill_keys( array_map( 'intval', (array) ( $root['booking_ids'] ?? [] ) ), true );
                }
            }
        }
        foreach ( $saves as $save ) {
            try {
                $rows = ActivitySave::rows_of( $save['roots'], self::state_of( $save['roots'] ) + [ 'money' => $money ] );
                if ( ! $rows ) {
                    continue;
                }
                [ $actor_type, $actor_id ] = ActorType::of( $save['actor'] );
                $extra                     = self::actor_detail( $actor_type, $actor_id, $save['actor'] );
                foreach ( $rows as $row ) {
                    ActivityStore::insert( RecordTypes::APPOINTMENT, $row['subject_id'], $actor_type, $actor_id, $row['event'], $row['detail'] + $extra );
                }
            } catch ( \Throwable $ex ) {
                Logger::log_throwable( $ex );
            }
        }
    }

    /**
     * Rows go with their record. A move that empties its appointment hands the rows to the appointment
     * the bookings went to, the one change to a stored row. This runs before COMMIT, so a rollback keeps them.
     *
     * @param AppointmentModel $old_appointment
     * @param array            $context Event context; `move.to` for a placement move.
     */
    public function forget_appointment( $old_appointment, $context = [] ) {
        if ( ! ActivityStore::table_ready() || ! isset( $old_appointment->appointment_id ) ) {
            return;
        }
        $id = (int) $old_appointment->appointment_id;
        $to = (int) ( ( (array) $context )['move']['to'] ?? 0 );
        if ( $to > 0 && $to !== $id ) {
            ActivityStore::refile( RecordTypes::APPOINTMENT, $id, $to );
            return;
        }
        ActivityStore::delete_subject( RecordTypes::APPOINTMENT, $id );
    }

    /**
     * What a row keeps of its actor: the staff role, as the user may be gone when it's read; a system's source.
     *
     * @param string   $actor_type
     * @param int|null $actor_id
     * @param array    $actor TriggerService::actor_of().
     */
    public static function actor_detail( string $actor_type, ?int $actor_id, array $actor ): array {
        if ( ActorType::STAFF === $actor_type ) {
            return [ 'role' => self::role_of( (int) $actor_id, (string) ( $actor['role'] ?? '' ) ) ];
        }
        if ( ActorType::SYSTEM === $actor_type ) {
            return [ 'source' => (string) ( $actor['source'] ?? 'unknown' ) ];
        }
        return [];
    }

    /**
     * The user's Bookster role: admin, manager or agent.
     *
     * @param int    $user_id
     * @param string $fallback The trigger's role, for a user not found.
     */
    public static function role_of( int $user_id, string $fallback = '' ): string {
        $user = $user_id > 0 ? get_userdata( $user_id ) : false;
        if ( ! $user ) {
            return $fallback;
        }
        if ( user_can( $user, 'manage_options' ) ) {
            return ActivityEvents::ROLE_ADMIN;
        }
        if ( user_can( $user, Caps::MANAGE_SHOP_RECORDS_CAP ) ) {
            return ActivityEvents::ROLE_MANAGER;
        }
        return ActivityEvents::ROLE_AGENT;
    }

    /**
     * The bookings and appointments of the roots as they are now; a deleted booking as it was.
     *
     * @param array[] $roots
     * @return array ActivitySave::rows_of() state.
     */
    private static function state_of( array $roots ): array {
        global $wpdb;
        $ids  = [];
        $gone = [];
        foreach ( $roots as $root ) {
            foreach ( (array) ( $root['booking_ids'] ?? [] ) as $id ) {
                $ids[ (int) $id ] = (int) $id;
            }
            foreach ( (array) ( $root['gone'] ?? [] ) as $id => $was ) {
                $gone[ (int) $id ] = $was;
            }
        }
        $bookings = [];
        if ( $ids ) {
            $table    = BookingModel::get_tablename();
            $orders   = OrderModel::get_tablename();
            $refunded = BookingModel::refunded_sql( 'b' );
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results(
                "SELECT b.booking_id, b.appointment_id, b.order_id, b.customer_id, b.ref, b.book_status, b.payment_status, b.paid_amount, $refunded AS refunded_amount, o.ref AS order_ref
                FROM $table b LEFT JOIN $orders o ON o.order_id = b.order_id WHERE b.booking_id IN ( " . implode( ', ', $ids ) . ' )',
                ARRAY_A
            );
            // phpcs:enable
            foreach ( $rows as $row ) {
                $bookings[ (int) $row['booking_id'] ] = self::booking_state( $row );
            }
        }
        foreach ( $gone as $id => $was ) {
            if ( ! isset( $bookings[ $id ] ) && isset( $was['booking'] ) ) {
                $booking         = $was['booking'];
                $bookings[ $id ] = self::booking_state(
                    [
                        'appointment_id'  => $booking->appointment_id,
                        'order_id'        => $booking->order_id,
                        'customer_id'     => $booking->customer_id,
                        'ref'             => $booking->ref ?? null,
                        'book_status'     => $booking->book_status,
                        'payment_status'  => $booking->payment_status,
                        'paid_amount'     => $booking->paid_amount,
                        'refunded_amount' => $booking->refunded_amount ?? '0',
                        'order_ref'       => $booking->order_ref ?? null,
                    ]
                );
            }
        }
        return [
            'bookings'     => $bookings,
            'appointments' => self::appointments_of( array_unique( array_column( $bookings, 'appointment_id' ) ) ),
        ];
    }

    /**
     * @param array $row Booking columns and the order's ref.
     */
    private static function booking_state( array $row ): array {
        return [
            'appointment_id'  => (int) $row['appointment_id'],
            'order_id'        => null === $row['order_id'] ? null : (int) $row['order_id'],
            'customer_id'     => null === $row['customer_id'] ? null : (int) $row['customer_id'],
            'ref'             => empty( $row['ref'] ) ? '' : RecordTypes::display_ref( RecordTypes::BOOKING, (string) $row['ref'] ),
            'order_ref'       => empty( $row['order_ref'] ) ? '' : RecordTypes::display_ref( RecordTypes::ORDER, (string) $row['order_ref'] ),
            'book_status'     => (string) $row['book_status'],
            'payment_status'  => (string) $row['payment_status'],
            'paid_amount'     => (string) $row['paid_amount'],
            'refunded_amount' => (string) ( $row['refunded_amount'] ?? '0' ),
        ];
    }

    /**
     * Existing appointments only: rows of a deleted appointment go with it.
     *
     * @param int[] $ids
     * @return array<int, array{datetime_start: string, agent_ids: int[], booking_count: int}>
     */
    private static function appointments_of( array $ids ): array {
        global $wpdb;
        $ids = array_filter( array_map( 'intval', $ids ) );
        if ( ! $ids ) {
            return [];
        }
        $in       = implode( ', ', $ids );
        $appts    = AppointmentModel::get_tablename();
        $bookings = BookingModel::get_tablename();
        $assigns  = AssignmentModel::get_tablename();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows   = $wpdb->get_results( "SELECT a.appointment_id, a.datetime_start, ( SELECT COUNT(*) FROM $bookings b WHERE b.appointment_id = a.appointment_id ) AS booking_count FROM $appts a WHERE a.appointment_id IN ( $in )" );
        $agents = $wpdb->get_results( "SELECT appointment_id, agent_id FROM $assigns WHERE appointment_id IN ( $in ) ORDER BY agent_id" );
        // phpcs:enable
        $out = [];
        foreach ( $rows as $row ) {
            $out[ (int) $row->appointment_id ] = [
                'datetime_start' => (string) $row->datetime_start,
                'agent_ids'      => [],
                'booking_count'  => (int) $row->booking_count,
            ];
        }
        foreach ( $agents as $row ) {
            if ( isset( $out[ (int) $row->appointment_id ] ) ) {
                $out[ (int) $row->appointment_id ]['agent_ids'][] = (int) $row->agent_id;
            }
        }
        return $out;
    }
}
