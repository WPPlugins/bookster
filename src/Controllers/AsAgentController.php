<?php
namespace Bookster\Controllers;

use Bookster\Services\AgentsService;
use Bookster\Services\AppointmentsService;
use Bookster\Services\BookingsService;
use Bookster\Services\BookingEventService;
use Bookster\Services\AssignmentsService;
use Bookster\Services\AppointmentMetasService;
use Bookster\Services\TransactionsService;
use Bookster\Features\Auth\AgentPermissions;
use Bookster\Features\Auth\Caps;
use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AppointmentModel;
use Bookster\Features\Errors\ForbiddenException;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Services\AppointmentMoveService;
use Bookster\Services\BookingPlacementService;
use Bookster\Services\OrderMoveService;
use Bookster\Models\AgentModel;
use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Controllers\AsAgent\AgentProfileRoutesTrait;
use Bookster\Controllers\AsAgent\AgentAppointmentRoutesTrait;
use Bookster\Controllers\AsAgent\AgentMoveRoutesTrait;

/**
 * Agent Role Controller
 * Provide APIs for agents Role
 *
 * @method static AsAgentController get_instance()
 */
class AsAgentController extends BaseRestController {
    use SingletonTrait;
    use AgentProfileRoutesTrait;
    use AgentAppointmentRoutesTrait;
    use AgentMoveRoutesTrait;

    /** @var AgentsService */
    private $agents_service;
    /** @var AppointmentsService */
    private $appointments_service;
    /** @var BookingsService */
    private $bookings_service;
    /** @var AssignmentsService */
    private $assignments_service;
    /** @var AppointmentMetasService */
    private $appointment_metas_service;
    /** @var TransactionsService */
    private $transactions_service;
    /** @var BookingEventService */
    private $booking_event_service;
    /** @var AppointmentMoveService */
    private $appointment_move_service;
    /** @var BookingPlacementService */
    private $booking_placement_service;
    /** @var OrderMoveService */
    private $order_move_service;

    protected function __construct() {
        $this->agents_service            = AgentsService::get_instance();
        $this->appointments_service      = AppointmentsService::get_instance();
        $this->bookings_service          = BookingsService::get_instance();
        $this->booking_event_service     = BookingEventService::get_instance();
        $this->assignments_service       = AssignmentsService::get_instance();
        $this->appointment_metas_service = AppointmentMetasService::get_instance();
        $this->transactions_service      = TransactionsService::get_instance();
        $this->appointment_move_service  = AppointmentMoveService::get_instance();
        $this->booking_placement_service = BookingPlacementService::get_instance();
        $this->order_move_service        = OrderMoveService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        $agent_id_args = [
            'agent_id' => [
                'type'              => 'number',
                'required'          => true,
                'sanitize_callback' => 'absint',
            ],
        ];
        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/agent',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_agent' ],
                    'permission_callback' => '__return_true',
                    'args'                => $agent_id_args,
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
            '/as-agent/(?P<agent_id>\d+)/profile',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_profile' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_profile_cap' ],
                    'args'                => $agent_id_args,
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/schedule',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_schedule' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_settings_cap' ],
                    'args'                => $agent_id_args,
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/available',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_available' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_settings_cap' ],
                    'args'                => $agent_id_args,
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/counter',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_counter_appointments' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => $agent_id_args,
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/query',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_query_appointments' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_post_appointment' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/bulk-action',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_bulk_update_appointments' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/refs',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_ref' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge(
                        $agent_id_args,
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
            '/as-agent/(?P<agent_id>\d+)/appointments/(?P<appointment_id>\d+)',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_appointment' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge( $agent_id_args, $appointment_id_args ),
                ],
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_appointment' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge( $agent_id_args, $appointment_id_args ),
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/(?P<appointment_id>\d+)/details',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_appointment_details' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge( $agent_id_args, $appointment_id_args ),
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/(?P<appointment_id>\d+)/bookings',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_appointment_bookings' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge( $agent_id_args, $appointment_id_args ),
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/(?P<appointment_id>\d+)/bookings/book-status',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_appointment_bookings_book_status' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge( $agent_id_args, $appointment_id_args ),
                ],
            ]
        );

        $move_args = [
            'datetime_start' => [
                'type'     => 'string',
                'required' => true,
            ],
        ];
        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/(?P<appointment_id>\d+)/move',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_move_appointment' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge( $agent_id_args, $appointment_id_args, $move_args ),
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/bookings/(?P<booking_id>\d+)/move',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_move_booking' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge(
                        $agent_id_args,
                        [
                            'booking_id' => [
                                'type'              => 'number',
                                'required'          => true,
                                'sanitize_callback' => 'absint',
                            ],
                        ],
                        $move_args
                    ),
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/orders/(?P<order_id>\d+)/movable',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_movable' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge(
                        $agent_id_args,
                        [
                            'order_id' => [
                                'type'              => 'number',
                                'required'          => true,
                                'sanitize_callback' => 'absint',
                            ],
                        ]
                    ),
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/orders/(?P<order_id>\d+)/move',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_move_order' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge(
                        $agent_id_args,
                        [
                            'order_id' => [
                                'type'              => 'number',
                                'required'          => true,
                                'sanitize_callback' => 'absint',
                            ],
                        ]
                    ),
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/(?P<appointment_id>\d+)/customer-busy',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_customer_busy' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => array_merge(
                        $agent_id_args,
                        $appointment_id_args,
                        [
                            'datetime_min' => [
                                'type'     => 'string',
                                'required' => true,
                            ],
                            'datetime_max' => [
                                'type'     => 'string',
                                'required' => true,
                            ],
                        ]
                    ),
                ],
            ]
        );
    }

    // Update Appt and Bookings in a single transaction

    // Update each Bookings book_status in a single transaction

    // Only Update Appt Model

    private function require_agent_is_current_user( $agent_id ): AgentModel {
        return $this->agents_service->require_current_user_agent( (int) $agent_id );
    }

    private function require_appointment_assign_to_agent( AppointmentModel $appointment, int $agent_id ) {
        $this->deny_if( AgentPermissions::access_denial( $agent_id, (array) $appointment->agent_ids ) );
        return true;
    }

    private function require_agent_cap( string $cap ): void {
        if ( ! in_array( $cap, Caps::current_agent_appointment_caps(), true ) ) {
            $this->deny_if( AgentPermissions::MISSING_CAP );
        }
    }

    /**
     * @param string|null $denial Code from AgentPermissions.
     * @throws ForbiddenException When there is a denial.
     */
    private function deny_if( ?string $denial ): void {
        if ( null !== $denial ) {
            throw new ForbiddenException( esc_html( AgentPermissions::message( $denial ) ) );
        }
    }

    /**
     * @param mixed $book_status
     * @throws InvalidArgumentException On an unknown status.
     */
    private function require_book_status( $book_status ): void {
        if ( ! in_array( $book_status, [ BookStatusEnum::PENDING, BookStatusEnum::APPROVED, BookStatusEnum::CANCELED ], true ) ) {
            throw new InvalidArgumentException( 'Invalid book status' );
        }
    }
}
