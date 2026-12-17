<?php
namespace Bookster\Engine\Intergration;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\InAppNotificationService;
use Bookster\Services\BookingEventService;
use Bookster\Services\AgentsService;
use Bookster\Services\NoticeService;
use Bookster\Features\Logger;
use Bookster\Features\Notice\TriggerCatalog;
use Bookster\Features\Notification\InAppAlerts;
use Bookster\Features\Runs\ActorType;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Features\Auth\Roles;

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

    /** @var array[] This request's deliveries (InAppAlerts::deliveries_of()), sent once its triggers are out. */
    private $pending = [];
    /** @var array<int, array{booking: BookingModel, appointment: AppointmentModel}> By booking id. */
    private $bookings = [];

    /** Hooks Initialization */
    protected function __construct() {
        $this->notification_service  = InAppNotificationService::get_instance();
        $this->booking_event_service = BookingEventService::get_instance();

        add_action( 'bookster_trigger', [ $this, 'collect' ] );
        add_action( 'bookster_triggers_emitted', [ $this, 'send' ] );

        // Hook into license expiration events
        add_action( 'bookster_license_expiring_soon', [ $this, 'send_license_expiring_soon_notification' ], 10, 2 );
        add_action( 'bookster_license_expired', [ $this, 'send_license_expired_notification' ], 10, 2 );
    }

    /**
     * @param array $trigger See TriggerService::emit().
     */
    public function collect( array $trigger ) {
        // Webhooks and notices listen to the same root after this one.
        try {
            $this->collect_root( $trigger );
        } catch ( \Throwable $ex ) {
            Logger::log_throwable( $ex );
        }
    }

    /**
     * @param array $trigger
     */
    private function collect_root( array $trigger ) {
        $trigger['trigger'] = InAppAlerts::trigger_of( $trigger );
        $trigger_by         = (array) ( $trigger['trigger_by'] ?? [] );
        if ( $this->booking_event_service->is_trigger_by_customer( $trigger_by ) ) {
            $by = InAppAlerts::BY_CUSTOMER;
        } elseif ( $this->booking_event_service->is_trigger_by_manager( $trigger_by ) ) {
            $by = InAppAlerts::BY_MANAGER;
        } else {
            return;
        }
        if ( ! InAppAlerts::alerts_on( (string) $trigger['trigger'] ) ) {
            return;
        }

        $items = [];
        foreach ( $this->bookings_of( $trigger ) as $booking_id => $pair ) {
            $this->bookings[ $booking_id ] = $pair;
            $items[]                       = [
                'booking_id'  => $booking_id,
                'book_status' => $pair['booking']->book_status,
                'agent_ids'   => self::agent_ids_of( $pair['appointment'] ),
            ];
        }
        $actor          = $trigger['actor'] ?? [];
        $actor_user_id  = ActorType::STAFF === ( $actor['type'] ?? null ) && ! empty( $actor['id'] ) ? (int) $actor['id'] : null;
        $actor_agent_id = null === $actor_user_id ? null : $this->agent_id_of_user( $actor_user_id );
        foreach ( InAppAlerts::deliveries_of( (string) $trigger['trigger'], $by, $items, $actor_agent_id ) as $delivery ) {
            $delivery['actor_user_id'] = $actor_user_id;
            $this->pending[]           = $delivery;
        }
    }

    /**
     * Creates this request's alerts, one per person and type.
     */
    public function send() {
        $pending        = $this->pending;
        $bookings       = $this->bookings;
        $this->pending  = [];
        $this->bookings = [];

        foreach ( InAppAlerts::merge( $pending ) as $delivery ) {
            try {
                $first        = $this->earliest_of( $delivery['booking_ids'], $bookings );
                $appointments = array_unique( array_map( fn( $id ) => (int) $bookings[ $id ]['appointment']->appointment_id, $delivery['booking_ids'] ) );
                $customer     = InAppAlerts::BY_CUSTOMER === $delivery['by'] ? $this->get_customer_display( $first['booking'] ) : '';
                $text         = InAppAlerts::text_of( $delivery['type'], $delivery['by'], count( $appointments ), $customer );
                $notification = [
                    'type'    => $delivery['type'],
                    'title'   => $text['title'],
                    'message' => $text['message'],
                    'data'    => array_merge(
                        $this->build_notification_data( $first['appointment'], $first['booking'] ),
                        InAppAlerts::BY_CUSTOMER === $delivery['by'] ? [ 'customer' => $this->get_customer_name( $first['booking'] ) ] : [],
                        [ 'count' => count( $appointments ) ]
                    ),
                ];
                if ( InAppAlerts::RECIPIENT_AGENT === $delivery['recipient'] ) {
                    $this->notification_service->create_agent_notification( $delivery['recipient_id'], $notification );
                    continue;
                }
                foreach ( $this->get_manager_recipients() as $manager ) {
                    if ( (int) $manager->ID !== $delivery['actor_user_id'] ) {
                        $this->notification_service->create( $manager->ID, $notification );
                    }
                }
            } catch ( \Throwable $ex ) {
                // One failing alert must not stop the others.
                Logger::log_throwable( $ex );
            }//end try
        }//end foreach
    }

    /**
     * The alert's subject, which a tap opens: its earliest appointment.
     *
     * @param int[] $booking_ids
     * @param array $bookings    See $bookings.
     * @return array{booking: BookingModel, appointment: AppointmentModel}
     */
    private function earliest_of( array $booking_ids, array $bookings ): array {
        $first = $bookings[ $booking_ids[0] ];
        foreach ( $booking_ids as $booking_id ) {
            if ( (string) $bookings[ $booking_id ]['appointment']->datetime_start < (string) $first['appointment']->datetime_start ) {
                $first = $bookings[ $booking_id ];
            }
        }
        return $first;
    }

    /**
     * The root's bookings with their appointments; a deleted one as it was.
     *
     * @param array $trigger
     * @return array<int, array{booking: BookingModel, appointment: AppointmentModel}> By booking id, in the root's order.
     */
    private function bookings_of( array $trigger ): array {
        $pairs = [];
        if ( TriggerCatalog::BOOKING_DELETED === $trigger['trigger'] ) {
            foreach ( (array) ( $trigger['gone'] ?? [] ) as $booking_id => $gone ) {
                $pairs[ (int) $booking_id ] = $gone;
            }
            return $pairs;
        }
        [ $bookings, $appointments ] = NoticeService::get_instance()->bookings_of( $trigger['booking_ids'] );
        foreach ( $bookings as $booking ) {
            $pairs[ (int) $booking->booking_id ] = [
                'booking'     => $booking,
                'appointment' => $appointments[ (int) $booking->appointment_id ],
            ];
        }
        return $pairs;
    }

    /**
     * A loaded appointment carries its agents, not always `agent_ids`.
     *
     * @param AppointmentModel $appointment
     * @return int[]
     */
    private static function agent_ids_of( $appointment ): array {
        $ids = array_map( 'intval', (array) ( $appointment->agent_ids ?? [] ) );
        if ( ! $ids ) {
            $ids = array_map( fn( $agent ) => (int) $agent->agent_id, (array) ( $appointment->agents ?? [] ) );
        }
        return array_values( array_unique( $ids ) );
    }

    /** @var array<int, int|null> */
    private $agent_of_user = [];

    /**
     * @param int $user_id
     */
    private function agent_id_of_user( int $user_id ): ?int {
        if ( ! array_key_exists( $user_id, $this->agent_of_user ) ) {
            $agent                           = AgentsService::get_instance()->find_one_with_info( [ 'wp_user_id' => $user_id ] );
            $this->agent_of_user[ $user_id ] = null === $agent ? null : (int) $agent->agent_id;
        }
        return $this->agent_of_user[ $user_id ];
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
     * Build notification data payload
     *
     * @param AppointmentModel $appt
     * @param BookingModel     $booking
     * @return array
     */
    private function build_notification_data( $appt, $booking ) {
        $data = [
            'appointment_id' => $appt->appointment_id,
            'service_id'     => $appt->service_id,
            'location_id'    => $appt->location_id,
            'agent_ids'      => self::agent_ids_of( $appt ),
            'service_name'   => $appt->service->name ?? '',
            'datetime_start' => $appt->datetime_start,
            'datetime_end'   => $appt->datetime_end,
            'book_status'    => $booking->book_status,
            'booking_id'     => $booking->booking_id,
        ];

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
        $contact = $booking->contact_or_customer();
        if ( null !== $contact ) {
            $full_name = trim( $contact['first_name'] . ' ' . $contact['last_name'] );
            $full_name = '' === $full_name ? __( 'Guest', 'bookster' ) : $full_name;
            $email     = $contact['email'];

            return empty( $email ) ? $full_name : sprintf( '%s (%s)', $full_name, $email );
        }

        return __( 'A customer', 'bookster' );
    }

    /**
     * @param BookingModel $booking
     * @return string
     */
    private function get_customer_name( $booking ) {
        $contact = $booking->contact_or_customer();
        if ( null === $contact ) {
            return '';
        }
        $full_name = trim( $contact['first_name'] . ' ' . $contact['last_name'] );
        $email     = (string) $contact['email'];
        if ( '' === $full_name ) {
            return $email;
        }

        return '' === $email ? $full_name : sprintf( '%s (%s)', $full_name, $email );
    }
}
