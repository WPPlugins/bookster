<?php
namespace Bookster\Services;

use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\OrderModel;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Fire granular hooks for appointment and booking lifecycle events.
 * Use this Service to keep new convention, for webhooks, external systems and 3rd party integrations.
 * Old role-specific hooks (bookster_manager_create_appointment, etc.) are fired
 * by the controllers and kept for backward compatibility.
 *
 * @since 3.3.0

 * @method static BookingEventService get_instance()
 */
class BookingEventService extends BaseService {
    use SingletonTrait;

    /**
     * Fires all complex events, after complex update process.
     * appointment_updated / booking_created / booking_updated / booking_deleted for each change.
     *
     * @param AppointmentModel            $appointment     New state with bookings loaded.
     * @param AppointmentModel            $old_appointment Old state with bookings loaded.
     * @param array{trigger_by: string[]} $context Optional. List of dependencies.
     */
    public function fire_appointment_updated_and_booking_events( AppointmentModel $appointment, AppointmentModel $old_appointment, array $context = [ 'trigger_by' => [] ] ) {
        $this->fire_appointment_updated( $appointment, $old_appointment, $context );

        $new_bookings = $appointment->bookings;
        $old_bookings = $old_appointment->bookings;

        $new_by_id = [];
        foreach ( $new_bookings as $booking ) {
            $new_by_id[ $booking->booking_id ] = $booking;
        }

        $old_by_id = [];
        foreach ( $old_bookings as $booking ) {
            $old_by_id[ $booking->booking_id ] = $booking;
        }

        // Deleted: in old, not in new
        foreach ( $old_by_id as $id => $old_booking ) {
            if ( ! isset( $new_by_id[ $id ] ) ) {
                $this->fire_booking_deleted( $old_booking, $old_appointment, $context );
            }
        }

        // Created: in new, not in old
        foreach ( $new_by_id as $id => $new_booking ) {
            if ( ! isset( $old_by_id[ $id ] ) ) {
                $this->fire_booking_created( $new_booking, $appointment, $context );
            }
        }

        // Updated: in both
        foreach ( $new_by_id as $id => $new_booking ) {
            if ( isset( $old_by_id[ $id ] ) ) {
                $this->fire_booking_updated( $new_booking, $old_by_id[ $id ], $appointment, $context );
            }
        }
    }

    /**
     * @param AppointmentModel            $appointment         Appointment with bookings loaded.
     * @param array{trigger_by: string[]} $context             Optional. List of dependencies.
     * @param bool                        $fire_booking_created Whether to fire booking created event.
     */
    public function fire_appointment_created( AppointmentModel $appointment, array $context = [ 'trigger_by' => [] ], bool $fire_booking_created = true ) {
        do_action( 'bookster_appointment_created', $appointment, $context );

        if ( $fire_booking_created ) {
            foreach ( $appointment->bookings as $booking ) {
                $this->fire_booking_created( $booking, $appointment, $context );
            }
        }
    }

    /**
     * Fires bookster_appointment_updated only. Booking events are NOT fired.
     * Use when booking events are already handled separately (e.g. customer cancel).
     *
     * @param AppointmentModel            $appointment     New state with bookings loaded.
     * @param AppointmentModel            $old_appointment Old state with bookings loaded.
     * @param array{trigger_by: string[]} $context Optional. List of dependencies.
     */
    public function fire_appointment_updated( AppointmentModel $appointment, AppointmentModel $old_appointment, array $context = [ 'trigger_by' => [] ] ) {
        do_action( 'bookster_appointment_updated', $appointment, $old_appointment, $context );
    }

    /**
     * Fires bookster_appointment_deleted, then fires booking_deleted for each old booking.
     *
     * @param AppointmentModel            $old_appointment Old state with bookings loaded.
     * @param array{trigger_by: string[]} $context Optional. List of dependencies.
     * @param bool                        $fire_booking_deleted Whether to fire booking deleted event.
     */
    public function fire_appointment_deleted( AppointmentModel $old_appointment, array $context = [ 'trigger_by' => [] ], bool $fire_booking_deleted = true ) {
        do_action( 'bookster_appointment_deleted', $old_appointment, $context );

        if ( $fire_booking_deleted ) {
            foreach ( $old_appointment->bookings as $old_booking ) {
                $this->fire_booking_deleted( $old_booking, $old_appointment, $context );
            }
        }
    }

    /**
     * Fires bookster_appointment_before_delete. DB data is available for this action.
     *
     * @param AppointmentModel            $will_be_deleted_appointment Model state with bookings loaded.
     * @param array{trigger_by: string[]} $context Optional. List of dependencies.
     */
    public function fire_appointment_before_delete( AppointmentModel $will_be_deleted_appointment, array $context = [ 'trigger_by' => [] ] ) {
        do_action( 'bookster_appointment_before_delete', $will_be_deleted_appointment, $context );
    }

    /**
     * @param BookingModel                $booking     Booking model.
     * @param AppointmentModel            $appointment Appointment with bookings loaded.
     * @param array{trigger_by: string[]} $context Optional. List of dependencies.
     */
    public function fire_booking_created( BookingModel $booking, AppointmentModel $appointment, array $context = [ 'trigger_by' => [] ] ) {
        do_action( 'bookster_booking_created', $booking, $appointment, $context );
    }

    /**
     * @param BookingModel                $booking     Booking model.
     * @param BookingModel                $old_booking Old booking state.
     * @param AppointmentModel            $appointment Appointment with bookings loaded (new state).
     * @param array{trigger_by: string[]} $context Optional. List of dependencies.
     */
    public function fire_booking_updated( BookingModel $booking, BookingModel $old_booking, AppointmentModel $appointment, array $context = [ 'trigger_by' => [] ] ) {
        do_action( 'bookster_booking_updated', $booking, $old_booking, $appointment, $context );
    }

    /**
     * @param BookingModel                $old_booking     Old booking state.
     * @param AppointmentModel            $old_appointment Old state with bookings loaded.
     * @param array{trigger_by: string[]} $context Optional. List of dependencies.
     */
    public function fire_booking_deleted( BookingModel $old_booking, AppointmentModel $old_appointment, array $context = [ 'trigger_by' => [] ] ) {
        do_action( 'bookster_booking_deleted', $old_booking, $old_appointment, $context );
    }

    /**
     * Fire after the order and its bookings are saved; the order's booking events fire separately.
     *
     * @param OrderModel                  $order   Order row.
     * @param array{trigger_by: string[]} $context Optional. List of dependencies.
     */
    public function fire_order_created( OrderModel $order, array $context = [ 'trigger_by' => [] ] ) {
        do_action( 'bookster_order_created', $order, $context );
    }

    /**
     * Fire once per order-level change (status, payment), after its booking events.
     *
     * @param OrderModel                  $order   Order row.
     * @param array{trigger_by: string[]} $context Optional. List of dependencies; `action` names the change.
     */
    public function fire_order_updated( OrderModel $order, array $context = [ 'trigger_by' => [] ] ) {
        do_action( 'bookster_order_updated', $order, $context );
    }

    /**
     * Only sync when trigger by Bookster users.
     * Exclude bots, webhooks, external tools, etc.
     * To avoid infinite loop.
     *
     * @param array $trigger_by
     * @return bool
     */
    public function is_trigger_by_bookster_user( array $trigger_by ): bool {
        return count( $trigger_by ) >= 1 && $trigger_by[0] === 'bookster';
    }

    public function is_trigger_by_customer( array $trigger_by ): bool {
        return count( $trigger_by ) >= 2 && $trigger_by[0] === 'bookster' && $trigger_by[1] === 'customer';
    }

    public function is_trigger_by_manager( array $trigger_by ): bool {
        return count( $trigger_by ) >= 2 && $trigger_by[0] === 'bookster' && $trigger_by[1] === 'manager';
    }

    public function is_trigger_by_agent( array $trigger_by ): bool {
        return count( $trigger_by ) >= 2 && $trigger_by[0] === 'bookster' && $trigger_by[1] === 'agent';
    }
}
