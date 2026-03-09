<?php
namespace Bookster\Engine\Intergration;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\InAppNotificationService;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\CustomerModel;
use Bookster\Features\Auth\Roles;

// phpcs:disable WordPress.PHP.YodaConditions

/**
 * Bookster In-App Notification Hooks
 */
class InAppNotification {
    use SingletonTrait;

    /** @var InAppNotificationService */
    private $notification_service;

    /** Hooks Initialization */
    protected function __construct() {
        $this->notification_service = InAppNotificationService::get_instance();

        // Hook into appointment lifecycle events
        add_action( 'bookster_request_booking_success', [ $this, 'send_new_booking_notification' ], 10, 5 );
        add_action( 'bookster_manager_create_appointment', [ $this, 'send_manager_created_appointment_notification' ], 10, 1 );
        add_action( 'bookster_agent_create_appointment', [ $this, 'send_agent_created_appointment_notification' ], 10, 1 );
        add_action( 'bookster_manager_update_appointment', [ $this, 'handle_appointment_update' ], 10, 2 );
        // add_action( 'bookster_agent_update_appointment', [ $this, 'handle_appointment_update' ], 10, 2 );
        add_action( 'bookster_manager_delete_appointment', [ $this, 'send_appointment_deleted_notification' ], 10, 1 );
        // add_action( 'bookster_agent_delete_appointment', [ $this, 'send_appointment_deleted_notification' ], 10, 1 );

        // Hook into license expiration events
        add_action( 'bookster_license_expiring_soon', [ $this, 'send_license_expiring_soon_notification' ], 10, 2 );
        add_action( 'bookster_license_expired', [ $this, 'send_license_expired_notification' ], 10, 2 );
    }

    /**
     * Send In-App Notification When New Booking Created
     *
     * @param AppointmentModel $appt
     * @param BookingModel     $booking
     * @param mixed            $transaction
     * @param CustomerModel    $customer
     * @param array            $booking_request_input
     */
    public function send_new_booking_notification( $appt, $booking, $transaction, $customer, $booking_request_input ) {
        $title   = __( 'New Booking', 'bookster' );
        $message = $this->format_booking_message( $appt, $customer );
        $data    = $this->build_notification_data( $appt, $booking, $customer );

        $this->notify_managers( $appt, 'book_created', $title, $message, $data );
        $this->notify_agents( $appt, 'book_created', $title, $message, $data );
    }

    /**
     * Handle appointment update - detect type of change and send appropriate notification
     *
     * @param AppointmentModel $new_appt
     * @param AppointmentModel $old_appt
     */
    public function handle_appointment_update( $new_appt, $old_appt ) {
        if ( $this->is_status_changed( $old_appt, $new_appt, 'any', 'approved' ) ) {
            $this->send_appointment_approved_notification( $new_appt );
        }

        if ( $this->is_status_changed( $old_appt, $new_appt, 'any', 'canceled' ) ) {
            $this->send_appointment_cancelled_notification( $new_appt );
        }

        if ( $new_appt->book_status !== 'canceled' && $this->is_time_changed( $old_appt, $new_appt ) ) {
            $this->send_appointment_time_changed_notification( $new_appt, $old_appt );
        }
    }

    /**
     * Send notification when appointment is approved
     *
     * @param AppointmentModel $appt
     */
    public function send_appointment_approved_notification( $appt ) {
        $title   = __( 'Appointment Approved', 'bookster' );
        $message = $this->format_approved_message( $appt );
        $data    = $this->build_notification_data( $appt );

        $this->notify_agents( $appt, 'book_approved', $title, $message, $data );
    }

    /**
     * Send notification when appointment is cancelled
     *
     * @param AppointmentModel $appt
     */
    public function send_appointment_cancelled_notification( $appt ) {
        $title   = __( 'Appointment Cancelled', 'bookster' );
        $message = $this->format_cancelled_message( $appt );
        $data    = $this->build_notification_data( $appt );

        $this->notify_agents( $appt, 'book_cancelled', $title, $message, $data );
    }

    /**
     * Send notification when appointment time is changed
     *
     * @param AppointmentModel $appt
     * @param AppointmentModel $old_appt
     */
    public function send_appointment_time_changed_notification( $appt, $old_appt ) {
        $title   = __( 'Appointment Rescheduled', 'bookster' );
        $message = $this->format_time_changed_message( $appt, $old_appt );
        $data    = $this->build_notification_data( $appt );

        $this->notify_agents( $appt, 'book_time_changed', $title, $message, $data );
    }

    /**
     * Send notification when appointment is deleted
     *
     * @param AppointmentModel $appt
     */
    public function send_appointment_deleted_notification( $appt ) {
        $title   = __( 'Appointment Deleted', 'bookster' );
        $message = $this->format_deleted_message( $appt );
        $data    = $this->build_notification_data( $appt );

        $this->notify_agents( $appt, 'book_deleted', $title, $message, $data );
    }

    /**
     * Send notification when manager creates an appointment
     *
     * @param AppointmentModel $appt
     */
    public function send_manager_created_appointment_notification( $appt ) {
        $title   = __( 'New Appointment', 'bookster' );
        $message = $this->format_manager_created_message( $appt );
        $data    = $this->build_notification_data( $appt );

        $this->notify_agents( $appt, 'book_created', $title, $message, $data );
    }

    /**
     * Send notification when agent creates an appointment
     *
     * @param AppointmentModel $appt
     */
    public function send_agent_created_appointment_notification( $appt ) {
        $title   = __( 'New Appointment', 'bookster' );
        $message = $this->format_agent_created_message( $appt );
        $data    = $this->build_notification_data( $appt );

        $this->notify_managers( $appt, 'book_created', $title, $message, $data );
    }

    /**
     * Send notification when a license is expiring soon.
     *
     * @param string $license_name The license name.
     * @param string $expiry_date  The expiry date in Y-m-d format.
     */
    public function send_license_expiring_soon_notification( $license_name, $expiry_date ) {
        $title   = __( 'License Expiring Soon', 'bookster' );
        $message = sprintf(
            /* translators: %s: License name */
            __( 'Your %s license will expire soon. Renew now to avoid interruption.', 'bookster' ),
            $license_name
        );

        $managers = $this->get_manager_recipients();
        foreach ( $managers as $manager ) {
            $this->notification_service->create(
                $manager->ID,
                [
                    'type'    => 'license_expiring_soon',
                    'title'   => $title,
                    'message' => $message,
                    'data'    => [
                        'license_name' => $license_name,
                        'expiry_date'  => $expiry_date,
                    ],
                ]
            );
        }
    }

    /**
     * Send notification when a license has expired.
     *
     * @param string $license_name The license name.
     * @param string $expiry_date  The expiry date in Y-m-d format.
     */
    public function send_license_expired_notification( $license_name, $expiry_date ) {
        $title   = __( 'License Expired', 'bookster' );
        $message = sprintf(
            /* translators: %s: License name */
            __( 'Your %s license has expired and system features may be restricted.', 'bookster' ),
            $license_name
        );

        $managers = $this->get_manager_recipients();
        foreach ( $managers as $manager ) {
            $this->notification_service->create(
                $manager->ID,
                [
                    'type'    => 'license_expired',
                    'title'   => $title,
                    'message' => $message,
                    'data'    => [
                        'license_name' => $license_name,
                        'expiry_date'  => $expiry_date,
                    ],
                ]
            );
        }
    }


    /**
     * Notify managers
     *
     * @param AppointmentModel $appt
     * @param string           $type
     * @param string           $title
     * @param string           $message
     * @param array            $data
     */
    private function notify_managers( $appt, $type, $title, $message, $data ) {
        $managers = $this->get_manager_recipients();
        foreach ( $managers as $manager ) {
            $this->notification_service->create(
                $manager->ID,
                [
                    'type'    => $type,
                    'title'   => $title,
                    'message' => $message,
                    'data'    => $data,
                ]
            );
        }
    }

    /**
     * Notify managers
     *
     * @param AppointmentModel $appt
     * @param string           $type
     * @param string           $title
     * @param string           $message
     * @param array            $data
     */
    private function notify_agents( $appt, $type, $title, $message, $data ) {
        $agent_ids = $this->get_agent_ids( $appt );
        foreach ( $agent_ids as $agent_id ) {
            $this->notification_service->create_agent_notification(
                $agent_id,
                [
                    'type'    => $type,
                    'title'   => $title,
                    'message' => $message,
                    'data'    => $data,
                ]
            );
        }
    }


    /**
     * Get all managers and administrators
     *
     * @return \WP_User[]
     */
    private function get_manager_recipients() {
        return get_users(
            [
                'role__in' => [ Roles::MANAGER_ROLE, 'administrator' ],
            ]
        );
    }

    /**
     * Get agent IDs from appointment
     *
     * @param AppointmentModel $appt
     * @return int[] Array of agent IDs
     */
    private function get_agent_ids( $appt ) {
        return $appt->agent_ids ?? [];
    }

    /**
     * Build notification data payload
     *
     * @param AppointmentModel $appt
     * @param BookingModel     $booking  Optional booking model.
     * @param CustomerModel    $customer Optional customer model.
     * @return array
     */
    private function build_notification_data( $appt, $booking = null, $customer = null ) {
        $data = [
            'appointment_id' => $appt->appointment_id,
            'service_name'   => $appt->service->name ?? '',
            'datetime_start' => $appt->datetime_start,
            'datetime_end'   => $appt->datetime_end,
            'book_status'    => $appt->book_status,
        ];

        if ( $booking ) {
            $data['booking_id'] = $booking->booking_id;
        }

        // if ( $customer ) {
        // $data['customer_id']    = $customer->customer_id;
        // $data['customer_name']  = trim( $customer->first_name . ' ' . $customer->last_name );
        // $data['customer_email'] = $customer->email;
        // } elseif ( ! empty( $appt->bookings ) ) {
        // Get customer from appointment's first booking
        // $first_booking          = $appt->bookings[0];
        // $data['booking_id']     = $first_booking->booking_id;
        // $data['customer_id']    = $first_booking->customer_id;
        // $data['customer_name']  = trim( $first_booking->first_name . ' ' . $first_booking->last_name );
        // $data['customer_email'] = $first_booking->email ?? '';
        // }

        return $data;
    }

    /**
     * Check if appointment status changed, supporting 'any' for from/to.
     *
     * @param AppointmentModel $old_appt  Previous appointment state.
     * @param AppointmentModel $new_appt  Updated appointment state.
     * @param string           $from_status         Expected old status or 'any'.
     * @param string           $to_status           Expected new status or 'any'.
     *
     * @return bool True if the change matches the rules.
     */
    private function is_status_changed( $old_appt, $new_appt, $from_status, $to_status ) {

        $old = $old_appt->book_status;
        $new = $new_appt->book_status;

        // Must be a change if using "any"
        if ( $from_status === 'any' || $to_status === 'any' ) {
            if ( $old === $new ) {
                return false;
            }

            // If from is specific, it must match old
            if ( $from_status !== 'any' && $old !== $from_status ) {
                return false;
            }

            // If to is specific, it must match new
            if ( $to_status !== 'any' && $new !== $to_status ) {
                return false;
            }

            return true;
        }

        // Normal case: exact match
        return $old === $from_status && $new === $to_status;
    }

    /**
     * Check if appointment time changed
     *
     * @param AppointmentModel $old_appt
     * @param AppointmentModel $new_appt
     * @return bool
     */
    private function is_time_changed( $old_appt, $new_appt ) {
        return $old_appt->datetime_start !== $new_appt->datetime_start
            || $old_appt->datetime_end !== $new_appt->datetime_end;
    }

    /**
     * Format booking notification message
     *
     * @param AppointmentModel $appt
     * @param CustomerModel    $customer
     * @return string
     */
    private function format_booking_message( $appt, $customer ) {
        $name  = trim( $customer->first_name . ' ' . $customer->last_name );
        $email = $customer->email ?? '';

        if ( $email ) {
            $customer_display = sprintf( '%s (%s)', $name ?: __( 'A customer', 'bookster' ), $email );
        } else {
            $customer_display = $name ?: __( 'A customer', 'bookster' );
        }

        return sprintf(
            /* translators: %s: Customer name and email */
            __( '%s has booked a service.', 'bookster' ),
            $customer_display
        );
    }

    /**
     * Format approved notification message
     *
     * @param AppointmentModel $appt
     * @return string
     */
    private function format_approved_message( $appt ) {
        $customer_display = $this->get_customer_display_from_appt( $appt );

        return sprintf(
            /* translators: %s: Customer name and email */
            __( '%s\'s booking has been approved.', 'bookster' ),
            $customer_display
        );
    }

    /**
     * Format cancelled notification message
     *
     * @param AppointmentModel $appt
     * @return string
     */
    private function format_cancelled_message( $appt ) {
        $customer_display = $this->get_customer_display_from_appt( $appt );

        return sprintf(
            /* translators: %s: Customer name and email */
            __( '%s cancelled a booking.', 'bookster' ),
            $customer_display
        );
    }

    /**
     * Format time changed notification message
     *
     * @param AppointmentModel $appt
     * @param AppointmentModel $old_appt
     * @return string
     */
    private function format_time_changed_message( $appt, $old_appt ) {
        $customer_display = $this->get_customer_display_from_appt( $appt );

        return sprintf(
            /* translators: %s: Customer name and email */
            __( '%s rescheduled a booking.', 'bookster' ),
            $customer_display
        );
    }

    /**
     * Format deleted notification message
     *
     * @param AppointmentModel $appt
     * @return string
     */
    private function format_deleted_message( $appt ) {
        $customer_display = $this->get_customer_display_from_appt( $appt );

        return sprintf(
            /* translators: %s: Customer name and email */
            __( '%s\'s booking was removed from the system.', 'bookster' ),
            $customer_display
        );
    }

    /**
     * Format manager-created appointment notification message
     *
     * @param AppointmentModel $appt
     * @return string
     */
    private function format_manager_created_message( $appt ) {
        $customer_display = $this->get_customer_display_from_appt( $appt );

        return sprintf(
            /* translators: %s: Customer name and email */
            __( 'A booking was created for %s.', 'bookster' ),
            $customer_display
        );
    }

    /**
     * Format agent-created appointment notification message
     *
     * @param AppointmentModel $appt
     * @return string
     */
    private function format_agent_created_message( $appt ) {
        $customer_display = $this->get_customer_display_from_appt( $appt );

        return sprintf(
            /* translators: %s: Customer name and email */
            __( 'A booking was created for %s.', 'bookster' ),
            $customer_display
        );
    }

    /**
     * Get customer display string from appointment's bookings (Name + email format)
     *
     * @param AppointmentModel $appt
     * @return string Customer display in "Name (email)" format
     */
    private function get_customer_display_from_appt( $appt ) {
        if ( ! empty( $appt->bookings ) ) {
            $first_booking = $appt->bookings[0];
            $name          = trim( $first_booking->first_name . ' ' . $first_booking->last_name );
            $email         = $first_booking->email ?? '';

            if ( $email ) {
                return sprintf( '%s (%s)', $name ?: __( 'A customer', 'bookster' ), $email );
            }
            return $name ?: __( 'A customer', 'bookster' );
        }
        return __( 'A customer', 'bookster' );
    }
}
