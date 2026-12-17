<?php
namespace Bookster\Controllers;

use Bookster\Models\BookingModel;
use Bookster\Features\Record\RecordTypes;
use Bookster\Services\RecordRefsService;
use Bookster\Models\Database\WhereArgs;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\CustomersService;
use Bookster\Services\AppointmentsService;
use Bookster\Services\BookingsService;
use Bookster\Services\BookingEventService;
use Bookster\Services\SettingsService;
use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Auth\CustomerOwnership;
use Bookster\Features\Errors\ForbiddenException;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Errors\SlotUnavailableException;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Features\Utils\ArrayUtils;
use Bookster\Services\BookingPlacementService;
use Bookster\Features\Slot\BookingWindow;
use Bookster\Features\Slot\PlacementRequestBuilder;
use Bookster\Services\PlacementService;
use Bookster\Services\SlotEnforcementService;
use Bookster\Services\OrderGuardService;
use Bookster\Services\OrdersService;
use Bookster\Features\Order\OrderPolicy;
use Bookster\Models\OrderModel;

/**
 * As Customer Controller
 *
 * @method static AsCustomersController get_instance()
 */
class AsCustomersController extends BaseRestController {
    use SingletonTrait;

    /** @var CustomersService */
    private $customers_service;
    /** @var AppointmentsService */
    private $appointments_service;
    /** @var BookingsService */
    private $bookings_service;
    /** @var BookingEventService */
    private $booking_event_service;
    /** @var SettingsService */
    private $settings_service;
    /** @var BookingPlacementService */
    private $booking_placement_service;

    protected function __construct() {
        $this->customers_service         = CustomersService::get_instance();
        $this->appointments_service      = AppointmentsService::get_instance();
        $this->bookings_service          = BookingsService::get_instance();
        $this->booking_event_service     = BookingEventService::get_instance();
        $this->settings_service          = SettingsService::get_instance();
        $this->booking_placement_service = BookingPlacementService::get_instance();

        $this->init_hooks();
    }

    protected function init_hooks() {
        $customer_id_args = [
            'customer_id' => [
                'type'              => 'number',
                'required'          => true,
                'sanitize_callback' => 'absint',
            ],
        ];

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-customer/(?P<customer_id>\d+)/profile',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_profile' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                    'args'                => $customer_id_args,
                ],
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_profile' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-customer/profile',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_create_profile' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-customer/(?P<customer_id>\d+)/appointments',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_get_appointments_by_customer' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                    'args'                => $customer_id_args,
                ],
            ]
        );

        $appointment_id_args = [
            'appointment_id' => [
                'type'              => 'number',
                'required'          => true,
                'sanitize_callback' => 'absint',
            ],
        ];

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-customer/(?P<customer_id>\d+)/appointments/(?P<appointment_id>\d+)/note',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_appointment_note' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                    'args'                => array_merge( $customer_id_args, $appointment_id_args ),
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-customer/(?P<customer_id>\d+)/appointments/(?P<appointment_id>\d+)/cancel',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_appointment_cancel' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                    'args'                => array_merge( $customer_id_args, $appointment_id_args ),
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-customer/(?P<customer_id>\d+)/appointments/(?P<appointment_id>\d+)/reschedule',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_appointment_reschedule' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                    'args'                => array_merge( $customer_id_args, $appointment_id_args ),
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-customer/(?P<customer_id>\d+)/refs',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_ref' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                    'args'                => array_merge(
                        $customer_id_args,
                        [
                            'code' => [
                                'type'     => 'string',
                                'required' => true,
                            ],
                        ]
                    ),
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-customer/(?P<customer_id>\d+)/appointments/(?P<appointment_id>\d+)/details',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_appointment_details' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                    'args'                => array_merge( $customer_id_args, $appointment_id_args ),
                ],
            ]
        );
    }

    public function get_profile( \WP_REST_Request $request ) {
        $customer = $this->customers_service->require_customer_is_current_user( $request->get_param( 'customer_id' ) );

        return $customer->to_array_for_customer_role();
    }

    public function patch_profile( \WP_REST_Request $request ) {
        $customer_id  = $request->get_param( 'customer_id' );
        $args         = $request->get_json_params();
        $current_user = wp_get_current_user();

        $update_args               = ArrayUtils::pick(
            $args,
            apply_filters( 'bookster_allowed_customer_profile_args', [ 'first_name', 'last_name', 'phone' ] )
        );
        $update_args['wp_user_id'] = $current_user->ID;

        $customer = $this->customers_service->require_customer_is_current_user( $customer_id );
        $customer->update( $update_args );

        return $customer->to_array_for_customer_role();
    }

    public function create_profile( \WP_REST_Request $request ) {
        $args         = $request->get_json_params();
        $current_user = wp_get_current_user();

        $update_args               = ArrayUtils::pick(
            $args,
            apply_filters( 'bookster_allowed_customer_profile_args', [ 'first_name', 'last_name', 'phone' ] )
        );
        $update_args['wp_user_id'] = $current_user->ID;

        $customer = $this->customers_service->find_one_with_info( [ 'email' => $current_user->user_email ] );

        if ( null === $customer ) {
            // Names default to the account's: a package buy makes the record without a form, and insert() with
            // auto-linking needs both as strings.
            $update_args         += [
                'first_name' => (string) $current_user->first_name,
                'last_name'  => (string) $current_user->last_name,
            ];
            $update_args['email'] = $current_user->user_email;
            $customer             = $this->customers_service->insert( $update_args );
        } else {
            // A record linked to another live user stays theirs, as on every customer route.
            if ( CustomerOwnership::DENY === $this->customers_service->ownership_of( $customer, $current_user ) ) {
                throw new ForbiddenException( "You don't have Permisson to do this !!" );
            }
            $customer->update( $update_args );
        }

        return $customer->to_array_for_customer_role();
    }

    public function get_appointments_by_customer( \WP_REST_Request $request ) {
        $customer_id = $request->get_param( 'customer_id' );
        $this->customers_service->require_customer_is_current_user( $customer_id );

        // Customers may filter only on what the dashboard sends; any other column could be probed via `total`.
        $args = WhereArgs::from_request(
            array_intersect_key(
                (array) $request->get_json_params(),
                array_flip( [ 'datetime_start', 'appt.service_id', 'limit', 'offset', 'order', 'order_by' ] )
            )
        );
        if ( isset( $args['order_by'] ) && 'datetime_start' !== $args['order_by'] ) {
            unset( $args['order_by'] );
        }
        $args         = array_merge( $args, [ 'booking.customer_id' => $customer_id ] );
        $appointments = $this->appointments_service->query_where_with_info( $args );
        $total        = $this->appointments_service->count_where_with_info( $args );

        $data = array_map(
            function( $appointment ) use ( $customer_id ) {
                return $appointment->to_array_for_customer_role( $customer_id );
            },
            $appointments
        );
        $data = OrdersService::get_instance()->with_groups( $data, [ 'customer_id' => (int) $customer_id ] );

        return [
            'data'  => $data,
            'total' => $total,
        ];
    }

    public function get_appointment_details( \WP_REST_Request $request ) {
        $customer_id    = $request->get_param( 'customer_id' );
        $appointment_id = $request->get_param( 'appointment_id' );
        $this->customers_service->require_customer_is_current_user( $customer_id );

        $booking = $this->bookings_service->get_booking_by_customer_id( $appointment_id, $customer_id );
        if ( null === $booking ) {
            throw new NotFoundException( 'Appointment Not Found', ObjectTypeEnum::APPOINTMENT, $appointment_id );
        }

        $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id, $customer_id );
        // A bundle's details list its other parts, as its list row sums them.
        $data = OrdersService::get_instance()->with_groups( [ $appointment->to_array_for_customer_role( $customer_id ) ], [ 'customer_id' => (int) $customer_id ] );

        return [
            'appointment' => $data[0],
        ];
    }

    public function exec_get_ref( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'get_ref' ], $request );
    }

    /**
     * The customer's own booking by its ref, or their first booking of their own order.
     *
     * @param \WP_REST_Request $request
     */
    public function get_ref( \WP_REST_Request $request ) {
        $customer_id = (int) $request->get_param( 'customer_id' );
        $this->customers_service->require_customer_is_current_user( $customer_id );

        $found = RecordRefsService::get_instance()->search(
            (string) $request->get_param( 'code' ),
            function ( string $type, int $id ) use ( $customer_id ) {
                if ( RecordTypes::BOOKING !== $type && RecordTypes::ORDER !== $type ) {
                    return false;
                }
                $row = RecordTypes::BOOKING === $type ? BookingModel::find( $id ) : OrderModel::find( $id );
                return null !== $row && (int) $row->customer_id === $customer_id;
            }
        );
        if ( null !== $found && RecordTypes::ORDER === $found['type'] ) {
            $bookings                = OrdersService::get_instance()->get_bookings( $found['id'] );
            $found['appointment_id'] = $bookings ? (int) $bookings[0]->appointment_id : null;
        }
        return $found;
    }

    public function patch_appointment_note( \WP_REST_Request $request ) {
        $appointment_id = $request->get_param( 'appointment_id' );
        $customer_id    = $request->get_param( 'customer_id' );
        $args           = $request->get_json_params();

        $this->customers_service->require_customer_is_current_user( $customer_id );
        $this->validate_arguments( array_keys( $args ), [ 'customer_note' ] );

        $this->bookings_service->update_by_customer_id( $appointment_id, $customer_id, $args );

        $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        do_action( 'bookster_customer_update_note', $appointment, $appointment_id, $args );
        return $appointment->to_array_for_customer_role( $customer_id );
    }

    public function patch_appointment_cancel( \WP_REST_Request $request ) {
        $appointment_id = $request->get_param( 'appointment_id' );
        $customer_id    = $request->get_param( 'customer_id' );
        $this->customers_service->require_customer_is_current_user( $customer_id );

        // Was UI-only until now (the customer dashboard hides the Cancel action when this
        // setting is off) — enforced here too, since a UI-only check is not a real check.
        $permissions_settings = $this->settings_service->get_permissions_settings();
        if ( true !== $permissions_settings['customers_allow_cancel_appointment'] ) {
            throw new ForbiddenException( __( 'Sorry. You are not allowed to cancel this appointment.', 'bookster' ) );
        }

        $old_booking = $this->bookings_service->get_booking_by_customer_id( $appointment_id, $customer_id );
        if ( $old_booking === null ) {
            throw new NotFoundException(
                "Booking Not Found: appointment_id $appointment_id, customer_id $customer_id",
                ObjectTypeEnum::BOOKING
            );
        }

        $old_appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        // if appointment passed in wp timezone then throw error
        if ( $old_appointment->upcoming_until() < wp_date( 'Y-m-d H:i:s' ) ) {
            throw new ForbiddenException( 'The appointment is in the passed.' );
        }

        $order = $old_booking->order_id ? OrderModel::find( $old_booking->order_id ) : null;
        if ( $order && OrderPolicy::SCOPE_ORDER === OrderGuardService::get_instance()->resolve( $order, OrderPolicy::ACTION_STATUS ) ) {
            OrdersService::get_instance()->set_book_status( (int) $order->order_id, BookStatusEnum::CANCELED, [ 'trigger_by' => [ 'bookster', 'customer' ] ], true );
            return $this->appointments_service->find_by_id_with_info( $appointment_id )->to_array_for_customer_role( $customer_id );
        }

        $this->bookings_service->update( $old_booking->booking_id, [ 'book_status' => BookStatusEnum::CANCELED ] );

        $new_booking     = $this->bookings_service->get_booking_by_customer_id( $appointment_id, $customer_id );
        $new_appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );

        $this->booking_event_service->fire_booking_updated( $new_booking, $old_booking, $new_appointment, [ 'trigger_by' => [ 'bookster', 'customer' ] ] );
        $this->booking_event_service->fire_appointment_updated( $new_appointment, $old_appointment, [ 'trigger_by' => [ 'bookster', 'customer' ] ] );

        return $new_appointment->to_array_for_customer_role( $customer_id );
    }

    public function patch_appointment_reschedule( \WP_REST_Request $request ) {
        $appointment_id = $request->get_param( 'appointment_id' );
        $customer_id    = $request->get_param( 'customer_id' );
        $this->customers_service->require_customer_is_current_user( $customer_id );

        $permissions_settings = $this->settings_service->get_permissions_settings();
        if ( true !== $permissions_settings['customers_allow_reschedule_appointment'] ) {
            throw new ForbiddenException( __( 'Sorry. You are not allowed to reschedule this appointment.', 'bookster' ) );
        }

        $old_booking = $this->bookings_service->get_booking_by_customer_id( $appointment_id, $customer_id );
        if ( $old_booking === null ) {
            throw new NotFoundException(
                "Booking Not Found: appointment_id $appointment_id, customer_id $customer_id",
                ObjectTypeEnum::BOOKING
            );
        }

        $old_appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        // The picker lists active agents only; staff may still move it.
        if ( $old_appointment->has_inactive_part() ) {
            throw new ForbiddenException( __( "This appointment can't be rescheduled online. Please contact us to change it.", 'bookster' ) );
        }

        $min_hours = (int) ( $permissions_settings['customers_reschedule_min_hours_before'] ?? 24 );
        $now       = PlacementRequestBuilder::now();
        if ( ! BookingWindow::reschedule_allowed( PlacementService::day_minute( $old_appointment->datetime_start ), $now, $min_hours ) ) {
            throw new ForbiddenException(
                sprintf(
                    /* translators: %d: minimum hours */
                    __( 'Cannot reschedule: appointment starts in less than %d hours.', 'bookster' ),
                    $min_hours
                )
            );
        }

        $body           = $request->get_json_params();
        $datetime_start = sanitize_text_field( $body['datetime_start'] ?? '' );
        $agent_id       = isset( $old_appointment->agent_ids[0] ) ? (int) $old_appointment->agent_ids[0] : null;

        if ( ! BookingWindow::reschedule_allowed( PlacementService::day_minute( $datetime_start ), $now, $min_hours ) ) {
            throw new InvalidArgumentException(
                sprintf(
                    /* translators: %d: minimum hours */
                    __( 'Cannot reschedule: the new time must be more than %d hours from now.', 'bookster' ),
                    $min_hours
                )
            );
        }
        $check = $this->booking_placement_service->check( (int) $old_booking->booking_id, $datetime_start, $agent_id, 'customer' );
        SlotEnforcementService::reject_customer_canceled(
            $check['conflicts'],
            'customer',
            [
                'customer_id'    => $customer_id,
                'appointment_id' => $old_appointment->appointment_id,
                'datetime_start' => $datetime_start,
            ]
        );
        if ( SlotEnforcementService::must_reject(
            [
                'result' => [ 'conflicts' => $check['conflicts'] ],
                'policy' => $check['policy'],
            ]
        ) ) {
            throw new SlotUnavailableException(
                __( 'This time is no longer available. Please pick another time.', 'bookster' ),
                $check['conflicts'][0]['code'],
                [
                    'service_id'     => $old_appointment->service_id,
                    'agent_id'       => $agent_id,
                    'customer_id'    => $customer_id,
                    'appointment_id' => $old_appointment->appointment_id,
                    'datetime_start' => $datetime_start,
                    'conflicts'      => array_column( $check['conflicts'], 'code' ),
                ]
            );
        }

        // Remaining conflicts are buffer warnings the customer policy allows, as in the booking form.
        // A booking in a shared appointment leaves it: the result may be another appointment.
        $new_appointment = $this->booking_placement_service->apply( (int) $old_booking->booking_id, $datetime_start, $agent_id, $check, [ 'bookster', 'customer' ] );

        return $new_appointment->to_array_for_customer_role( $customer_id );
    }

    public function exec_get_profile( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'get_profile' ], $request );
    }

    public function exec_patch_profile( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'patch_profile' ], $request );
    }

    public function exec_create_profile( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'create_profile' ], $request );
    }

    /**
     * Every write here acts as the customer for order policies.
     *
     * @param callable         $callback
     * @param \WP_REST_Request $request
     */
    public function exec_write( $callback, $request ) {
        return OrderGuardService::get_instance()->with_actor(
            OrderPolicy::ACTOR_CUSTOMER,
            function () use ( $callback, $request ) {
                return parent::exec_write( $callback, $request );
            }
        );
    }

    public function exec_get_appointments_by_customer( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'get_appointments_by_customer' ], $request );
    }

    public function exec_get_appointment_details( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'get_appointment_details' ], $request );
    }

    public function exec_patch_appointment_note( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'patch_appointment_note' ], $request );
    }

    public function exec_patch_appointment_cancel( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'patch_appointment_cancel' ], $request );
    }

    public function exec_patch_appointment_reschedule( \WP_REST_Request $request ) {
        return $this->exec_write( [ $this, 'patch_appointment_reschedule' ], $request );
    }
}
