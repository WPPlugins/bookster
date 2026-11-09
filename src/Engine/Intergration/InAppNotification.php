<?php
namespace Bookster\Engine\Intergration;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\InAppNotificationService;
use Bookster\Services\BookingEventService;
use Bookster\Services\NoticeService;
use Bookster\Services\TriggerService;
use Bookster\Features\Notice\TriggerCatalog;
use Bookster\Features\Notice\SystemNotices;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Features\Auth\Roles;
use Bookster\Features\Enums\BookStatusEnum;

// phpcs:disable WordPress.PHP.YodaConditions

/**
 * Bookster In-App Notification Hooks
 */
class InAppNotification {
    use SingletonTrait;

    /** @var InAppNotificationService */
    private $notification_service;
    /** @var BookingEventService */
    private $booking_event_service;

    /** Hooks Initialization */
    protected function __construct() {
        $this->notification_service  = InAppNotificationService::get_instance();
        $this->booking_event_service = BookingEventService::get_instance();

        add_action( 'bookster_booking_created', [ $this, 'notify_booking_created' ], 10, 3 );
        add_action( 'bookster_appointment_updated', [ $this, 'notify_appointment_updated' ], 10, 3 );
        add_action( 'bookster_appointment_deleted', [ $this, 'notify_appointment_deleted' ], 10, 2 );
        add_action( 'bookster_trigger', [ $this, 'notify_order_trigger' ] );

        // Hook into license expiration events
        add_action( 'bookster_license_expiring_soon', [ $this, 'send_license_expiring_soon_notification' ], 10, 2 );
        add_action( 'bookster_license_expired', [ $this, 'send_license_expired_notification' ], 10, 2 );
    }

    /**
     * @param BookingModel     $booking
     * @param AppointmentModel $appointment New appointment with bookings loaded.
     * @param array            $context     Event context.
     */
    public function notify_booking_created( $booking, $appointment, $context ) {
        // A new order notifies once, from its trigger.
        if ( TriggerService::get_instance()->in_order_action( null === $booking->order_id ? null : (int) $booking->order_id ) ) {
            return;
        }
        $trigger_by = $context['trigger_by'];
        if ( ! $this->booking_event_service->is_trigger_by_bookster_user( $trigger_by ) ) {
            return;
        }

        $book_status            = $booking->book_status;
        $customer_display       = $this->get_customer_display( $booking );
        $is_trigger_by_customer = $this->booking_event_service->is_trigger_by_customer( $trigger_by );
        $is_trigger_by_manager  = $this->booking_event_service->is_trigger_by_manager( $trigger_by );

        $title = __( 'New Appointment', 'bookster' );
        $data  = $this->build_notification_data( $appointment, $booking );

        if ( $is_trigger_by_customer ) {
            $message = sprintf(
                /* translators: %s: Customer name and email */
                __( '%s has booked a service.', 'bookster' ),
                $customer_display
            );
            $this->notify_managers( $appointment, 'book_created', $title, $message, $data );
            $this->notify_agents( $appointment, 'book_created', $title, $message, $data );
        }

        if ( $is_trigger_by_manager && $book_status === BookStatusEnum::APPROVED ) {
            $message = __( 'A new appointment is on your schedule.', 'bookster' );
            $this->notify_agents( $appointment, 'book_created', $title, $message, $data );
        }
    }

    /**
     * @param AppointmentModel $appointment New appointment with bookings loaded.
     * @param AppointmentModel $old_appointment Old appointment with bookings loaded.
     * @param array            $context     Event context.
     */
    public function notify_appointment_updated( $appointment, $old_appointment, $context ) {
        $trigger_by = $context['trigger_by'];
        if ( ! $this->booking_event_service->is_trigger_by_bookster_user( $trigger_by ) ) {
            return;
        }
        if ( empty( $appointment->bookings ) ) {
            return;
        }
        $booking                = $appointment->bookings[0];
        $is_trigger_by_customer = $this->booking_event_service->is_trigger_by_customer( $trigger_by );
        $is_trigger_by_manager  = $this->booking_event_service->is_trigger_by_manager( $trigger_by );
        if ( ! $is_trigger_by_customer && ! $is_trigger_by_manager ) {
            return;
        }

        $has_updated_schedule      = $appointment->datetime_start !== $old_appointment->datetime_start || $appointment->datetime_end !== $old_appointment->datetime_end;
        $has_more_approved_booking = true;
        $has_more_canceled_booking = true;
        $data                      = $this->build_notification_data( $appointment, $booking );

        if ( $has_updated_schedule ) {
            $title   = __( 'Appointment Rescheduled', 'bookster' );
            $message = __( 'Your appointment schedule has been changed.', 'bookster' );
            $this->notify_agents( $appointment, 'book_time_changed', $title, $message, $data );
        } elseif ( $has_more_approved_booking ) {
            $title   = __( 'Appointment Approved', 'bookster' );
            $message = __( 'Your appointment is approved.', 'bookster' );
            $this->notify_agents( $appointment, 'book_approved', $title, $message, $data );
        } elseif ( $has_more_canceled_booking ) {
            $title   = __( 'Appointment Canceled', 'bookster' );
            $message = __( 'Your appointment is canceled.', 'bookster' );
            $this->notify_agents( $appointment, 'book_cancelled', $title, $message, $data );
        }
    }

    /**
     * @param AppointmentModel $old_appointment Old appointment with bookings loaded.
     * @param array            $context     Event context.
     */
    public function notify_appointment_deleted( $old_appointment, $context ) {
        $trigger_by = $context['trigger_by'];
        if ( ! $this->booking_event_service->is_trigger_by_bookster_user( $trigger_by ) ) {
            return;
        }
        $booking               = $old_appointment->bookings[0];
        $is_trigger_by_manager = $this->booking_event_service->is_trigger_by_manager( $trigger_by );

        if ( $is_trigger_by_manager ) {
            $data    = $this->build_notification_data( $old_appointment, $booking );
            $title   = __( 'Appointment Deleted', 'bookster' );
            $message = __( 'Your appointment has been deleted.', 'bookster' );
            $this->notify_agents( $old_appointment, 'book_deleted', $title, $message, $data );
        }
    }



    /**
     * A new order notifies once: managers once, each group of agents once for its own bookings.
     *
     * @param array $trigger See TriggerService::emit().
     */
    public function notify_order_trigger( array $trigger ) {
        $trigger_by = $trigger['trigger_by'];
        if ( TriggerCatalog::ORDER_CREATED !== $trigger['trigger'] || ! $this->booking_event_service->is_trigger_by_bookster_user( $trigger_by ) ) {
            return;
        }
        $by_customer = $this->booking_event_service->is_trigger_by_customer( $trigger_by );
        $by_manager  = $this->booking_event_service->is_trigger_by_manager( $trigger_by );
        if ( ! $by_customer && ! $by_manager ) {
            return;
        }

        [ $bookings, $appointments ] = NoticeService::get_instance()->bookings_of( $trigger['booking_ids'] );
        if ( ! $by_customer ) {
            // Staff-created bookings notify agents only once approved, as a single booking does.
            $bookings = array_values(
                array_filter(
                    $bookings,
                    function ( $booking ) {
                        return BookStatusEnum::APPROVED === $booking->book_status;
                    }
                )
            );
        }
        if ( empty( $bookings ) ) {
            return;
        }
        $title = __( 'New Appointment', 'bookster' );
        $first = $appointments[ (int) $bookings[0]->appointment_id ];

        if ( $by_customer ) {
            $message = sprintf(
                /* translators: %s: Customer name and email */
                __( '%s has booked a service.', 'bookster' ),
                $this->get_customer_display( $bookings[0] )
            );
            $this->notify_managers( $first, 'book_created', $title, $message . $this->count_suffix( count( $bookings ) ), $this->build_notification_data( $first, $bookings[0] ) );
        } else {
            $message = __( 'A new appointment is on your schedule.', 'bookster' );
        }

        $by_id = [];
        foreach ( $bookings as $booking ) {
            $by_id[ (int) $booking->booking_id ] = $booking;
        }
        $items = array_map(
            function ( $booking ) use ( $appointments ) {
                return [
                    'booking_id' => (int) $booking->booking_id,
                    'agent_ids'  => $appointments[ (int) $booking->appointment_id ]->agent_ids,
                ];
            },
            $bookings
        );
        foreach ( SystemNotices::agent_groups_of( $items ) as $group ) {
            $booking     = $by_id[ $group['booking_ids'][0] ];
            $appointment = $appointments[ (int) $booking->appointment_id ];
            foreach ( $group['recipient_ids'] as $agent_id ) {
                $this->notification_service->create_agent_notification(
                    $agent_id,
                    [
                        'type'    => 'book_created',
                        'title'   => $title,
                        'message' => $message . $this->count_suffix( count( $group['booking_ids'] ) ),
                        'data'    => $this->build_notification_data( $appointment, $booking ),
                    ]
                );
            }
        }
    }

    /**
     * @param int $count
     */
    private function count_suffix( int $count ): string {
        /* translators: %d: number of appointments */
        return 1 === $count ? '' : ' ' . sprintf( __( '(%d appointments)', 'bookster' ), $count );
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
     * @return array
     */
    private function build_notification_data( $appt, $booking ) {
        $data = [
            'appointment_id' => $appt->appointment_id,
            'service_id'     => $appt->service_id,
            'location_id'    => $appt->location_id,
            'agent_ids'      => $this->get_agent_ids( $appt ),
            'service_name'   => $appt->service->name ?? '',
            'datetime_start' => $appt->datetime_start,
            'datetime_end'   => $appt->datetime_end,
            'book_status'    => $booking->book_status,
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
     * @param BookingModel $booking
     * @return string Customer display in "Name (email)" format
     */
    private function get_customer_display( $booking ) {
        if ( $booking->customer !== null ) {
            $full_name = trim( $booking->customer->first_name . ' ' . $booking->customer->last_name );
            $email     = $booking->customer->email;

            return empty( $email ) ? $full_name : sprintf( '%s (%s)', $full_name, $email );
        }

        return __( 'A customer', 'bookster' );
    }
}
