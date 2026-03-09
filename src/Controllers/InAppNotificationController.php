<?php
namespace Bookster\Controllers;

use Bookster\Services\InAppNotificationService;
use Bookster\Services\AuthService;
use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Utils\SingletonTrait;

/**
 * In-App Notification Controller
 *
 * Handles REST API endpoints for notifications
 */
class InAppNotificationController extends BaseRestController {
    use SingletonTrait;

    /** @var InAppNotificationService */
    private $notification_service;

    /** @var AuthService */
    private $auth_service;

    protected function __construct() {
        $this->notification_service = InAppNotificationService::get_instance();
        $this->auth_service         = AuthService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        // GET /bookster/v1/notifications - List all notifications
        register_rest_route(
            self::REST_NAMESPACE,
            '/notifications',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_query_notifications' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                    'args'                => [
                        'is_read' => [
                            'type'              => 'boolean',
                            'required'          => false,
                            'sanitize_callback' => 'rest_sanitize_boolean',
                        ],
                        'type'    => [
                            'type'              => 'string',
                            'required'          => false,
                            'sanitize_callback' => 'sanitize_text_field',
                        ],
                    ],
                ],
            ]
        );

        // GET /bookster/v1/notifications/unread-count - Get unread count
        register_rest_route(
            self::REST_NAMESPACE,
            '/notifications/unread-count',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_unread_count' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                ],
            ]
        );

        // PATCH /bookster/v1/notifications/(?P<id>\d+)/read - Mark as read
        register_rest_route(
            self::REST_NAMESPACE,
            '/notifications/(?P<id>\d+)/read',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_mark_as_read' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                    'args'                => [
                        'id' => [
                            'type'     => 'integer',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );

        // PATCH /bookster/v1/notifications/read-all - Mark all as read
        register_rest_route(
            self::REST_NAMESPACE,
            '/notifications/read-all',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_mark_all_as_read' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                ],
            ]
        );

        // DELETE /bookster/v1/notifications/(?P<id>\d+) - Delete notification
        register_rest_route(
            self::REST_NAMESPACE,
            '/notifications/(?P<id>\d+)',
            [
                [
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => [ $this, 'exec_delete_notification' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                    'args'                => [
                        'id' => [
                            'type'     => 'integer',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );

        // GET /bookster/v1/agent-notifications - List agent notifications
        register_rest_route(
            self::REST_NAMESPACE,
            '/agent-notifications',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_query_agent_notifications' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                    'args'                => [
                        'is_read' => [
                            'type'              => 'boolean',
                            'required'          => false,
                            'sanitize_callback' => 'rest_sanitize_boolean',
                        ],
                        'type'    => [
                            'type'              => 'string',
                            'required'          => false,
                            'sanitize_callback' => 'sanitize_text_field',
                        ],
                    ],
                ],
            ]
        );

        // GET /bookster/v1/agent-notifications/unread-count - Get agent unread count
        register_rest_route(
            self::REST_NAMESPACE,
            '/agent-notifications/unread-count',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_agent_unread_count' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                ],
            ]
        );

        // PATCH /bookster/v1/agent-notifications/(?P<id>\d+)/read - Mark agent notification as read
        register_rest_route(
            self::REST_NAMESPACE,
            '/agent-notifications/(?P<id>\d+)/read',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_mark_agent_notification_as_read' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                    'args'                => [
                        'id' => [
                            'type'     => 'integer',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );

        // PATCH /bookster/v1/agent-notifications/read-all - Mark all agent notifications as read
        register_rest_route(
            self::REST_NAMESPACE,
            '/agent-notifications/read-all',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_mark_all_agent_notifications_as_read' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                ],
            ]
        );

        // DELETE /bookster/v1/agent-notifications/(?P<id>\d+) - Delete agent notification
        register_rest_route(
            self::REST_NAMESPACE,
            '/agent-notifications/(?P<id>\d+)',
            [
                [
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => [ $this, 'exec_delete_agent_notification' ],
                    'permission_callback' => [ RestAuth::class, 'require_login' ],
                    'args'                => [
                        'id' => [
                            'type'     => 'integer',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );
    }

    /**
     * Business logic: Query notifications
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function query_notifications( \WP_REST_Request $request ) {
        $user_id = get_current_user_id();
        $args    = $request->get_query_params();

        $notifications = $this->notification_service->query_where( $user_id, $args );
        $total         = $this->notification_service->count_where( $user_id, $args );

        return [
            'data'  => $notifications,
            'total' => $total,
        ];
    }

    /**
     * Execution wrapper for query_notifications
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_query_notifications( $request ) {
        return $this->exec_read( [ $this, 'query_notifications' ], $request );
    }

    /**
     * Business logic: Get unread count
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function get_unread_count( \WP_REST_Request $request ) {
        $user_id = get_current_user_id();
        $count   = $this->notification_service->get_unread_count( $user_id );

        return [ 'count' => $count ];
    }

    /**
     * Execution wrapper for get_unread_count
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_get_unread_count( $request ) {
        return $this->exec_read( [ $this, 'get_unread_count' ], $request );
    }

    /**
     * Business logic: Mark as read
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function mark_as_read( \WP_REST_Request $request ) {
        $user_id         = get_current_user_id();
        $notification_id = (int) $request->get_param( 'id' );

        $this->notification_service->mark_as_read( $user_id, $notification_id );

        return [ 'success' => true ];
    }

    /**
     * Execution wrapper for mark_as_read
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_mark_as_read( $request ) {
        return $this->exec_write( [ $this, 'mark_as_read' ], $request );
    }

    /**
     * Business logic: Mark all as read
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function mark_all_as_read( \WP_REST_Request $request ) {
        $user_id = get_current_user_id();
        $this->notification_service->mark_all_as_read( $user_id );
        return [ 'success' => true ];
    }

    /**
     * Execution wrapper for mark_all_as_read
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_mark_all_as_read( $request ) {
        return $this->exec_write( [ $this, 'mark_all_as_read' ], $request );
    }

    /**
     * Business logic: Delete notification
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function delete_notification( \WP_REST_Request $request ) {
        $user_id         = get_current_user_id();
        $notification_id = (int) $request->get_param( 'id' );

        $this->notification_service->delete( $user_id, $notification_id );

        return [ 'success' => true ];
    }

    /**
     * Execution wrapper for delete_notification
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_delete_notification( $request ) {
        return $this->exec_write( [ $this, 'delete_notification' ], $request );
    }

    // ========== AGENT NOTIFICATION METHODS ==========

    /**
     * Business logic: Query agent notifications
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function query_agent_notifications( \WP_REST_Request $request ) {
        $agent = $this->auth_service->get_agent_record_of_current_user();
        if ( ! $agent ) {
            return new \WP_Error( 'not_an_agent', 'Current user is not an agent', [ 'status' => 403 ] );
        }

        $args          = $request->get_query_params();
        $notifications = $this->notification_service->query_agent_notifications( $agent->agent_id, $args );
        $total         = $this->notification_service->count_agent_notifications( $agent->agent_id, $args );

        return [
            'data'  => $notifications,
            'total' => $total,
        ];
    }

    /**
     * Execution wrapper for query_agent_notifications
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_query_agent_notifications( $request ) {
        return $this->exec_read( [ $this, 'query_agent_notifications' ], $request );
    }

    /**
     * Business logic: Get agent unread count
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function get_agent_unread_count( \WP_REST_Request $request ) {
        $agent = $this->auth_service->get_agent_record_of_current_user();
        if ( ! $agent ) {
            return new \WP_Error( 'not_an_agent', 'Current user is not an agent', [ 'status' => 403 ] );
        }

        $count = $this->notification_service->get_agent_unread_count( $agent->agent_id );
        return [ 'count' => $count ];
    }

    /**
     * Execution wrapper for get_agent_unread_count
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_get_agent_unread_count( $request ) {
        return $this->exec_read( [ $this, 'get_agent_unread_count' ], $request );
    }

    /**
     * Business logic: Mark agent notification as read
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function mark_agent_notification_as_read( \WP_REST_Request $request ) {
        $agent = $this->auth_service->get_agent_record_of_current_user();
        if ( ! $agent ) {
            return new \WP_Error( 'not_an_agent', 'Current user is not an agent', [ 'status' => 403 ] );
        }

        $notification_id = (int) $request->get_param( 'id' );
        $this->notification_service->mark_agent_notification_as_read( $agent->agent_id, $notification_id );

        return [ 'success' => true ];
    }

    /**
     * Execution wrapper for mark_agent_notification_as_read
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_mark_agent_notification_as_read( $request ) {
        return $this->exec_write( [ $this, 'mark_agent_notification_as_read' ], $request );
    }

    /**
     * Business logic: Mark all agent notifications as read
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function mark_all_agent_notifications_as_read( \WP_REST_Request $request ) {
        $agent = $this->auth_service->get_agent_record_of_current_user();
        if ( ! $agent ) {
            return new \WP_Error( 'not_an_agent', 'Current user is not an agent', [ 'status' => 403 ] );
        }

        $this->notification_service->mark_all_agent_notifications_as_read( $agent->agent_id );
        return [ 'success' => true ];
    }

    /**
     * Execution wrapper for mark_all_agent_notifications_as_read
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_mark_all_agent_notifications_as_read( $request ) {
        return $this->exec_write( [ $this, 'mark_all_agent_notifications_as_read' ], $request );
    }

    /**
     * Business logic: Delete agent notification
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function delete_agent_notification( \WP_REST_Request $request ) {
        $agent = $this->auth_service->get_agent_record_of_current_user();
        if ( ! $agent ) {
            return new \WP_Error( 'not_an_agent', 'Current user is not an agent', [ 'status' => 403 ] );
        }

        $notification_id = (int) $request->get_param( 'id' );
        $this->notification_service->delete_agent_notification( $agent->agent_id, $notification_id );

        return [ 'success' => true ];
    }

    /**
     * Execution wrapper for delete_agent_notification
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_delete_agent_notification( $request ) {
        return $this->exec_write( [ $this, 'delete_agent_notification' ], $request );
    }
}
