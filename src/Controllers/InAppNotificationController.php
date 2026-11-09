<?php
namespace Bookster\Controllers;

use Bookster\Services\InAppNotificationService;
use Bookster\Services\AuthService;
use Bookster\Features\Auth\RestAuth;
use Bookster\Services\MobileNotificationSettingsService;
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

    /** @var MobileNotificationSettingsService */
    private $mobile_settings_service;

    protected function __construct() {
        $this->notification_service    = InAppNotificationService::get_instance();
        $this->auth_service            = AuthService::get_instance();
        $this->mobile_settings_service = MobileNotificationSettingsService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        // GET /bookster/v1/notifications - Get notification data for current user
        register_rest_route(
            self::REST_NAMESPACE,
            '/notifications',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_noti_data' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                ],
            ]
        );

        // PATCH /bookster/v1/notifications/system/(wizard|license)/dismiss - Dismiss a system notice
        register_rest_route(
            self::REST_NAMESPACE,
            '/notifications/system/(?P<key>wizard|license)/dismiss',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_dismiss_system_notice' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => [
                        'key' => [
                            'type'     => 'string',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );

        // PATCH /bookster/v1/notifications/(?P<id>-?\d+)/read - Mark as read
        register_rest_route(
            self::REST_NAMESPACE,
            '/notifications/(?P<id>-?\d+)/read',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_mark_as_read' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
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
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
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
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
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
                    'callback'            => [ $this, 'exec_get_agent_notifications' ],
                    'permission_callback' => [ RestAuth::class, 'require_staff' ],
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

        // PATCH /bookster/v1/agent-notifications/(?P<id>\d+)/read - Mark agent notification as read
        register_rest_route(
            self::REST_NAMESPACE,
            '/agent-notifications/(?P<id>\d+)/read',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_mark_agent_notification_as_read' ],
                    'permission_callback' => [ RestAuth::class, 'require_staff' ],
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
                    'permission_callback' => [ RestAuth::class, 'require_staff' ],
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
                    'permission_callback' => [ RestAuth::class, 'require_staff' ],
                    'args'                => [
                        'id' => [
                            'type'     => 'integer',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );
        // GET|PUT /bookster/v1/mobile/notification-settings - Current user's mobile notification settings
        register_rest_route(
            self::REST_NAMESPACE,
            '/mobile/notification-settings',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_mobile_settings' ],
                    'permission_callback' => [ RestAuth::class, 'require_staff' ],
                ],
                [
                    'methods'             => 'PUT',
                    'callback'            => [ $this, 'exec_put_mobile_settings' ],
                    'permission_callback' => [ RestAuth::class, 'require_staff' ],
                ],
            ]
        );
    }

    /**
     * Get notification data for the current user
     *
     * @param \WP_REST_Request $request
     * @return object Object with the following properties:
     *                - notifications: array
     *                - system_meta: object
     */
    public function get_noti_data( \WP_REST_Request $request ) {
        $user_id   = get_current_user_id();
        $noti_data = $this->notification_service->get_all( $user_id );

        return $noti_data;
    }

    /**
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_get_noti_data( $request ) {
        return $this->exec_read( [ $this, 'get_noti_data' ], $request );
    }

    /**
     * Dismiss a system notice (30-day snooze)
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function dismiss_system_notice( \WP_REST_Request $request ) {
        $user_id = get_current_user_id();
        $key     = $request->get_param( 'key' );

        $this->notification_service->dismiss_system_notice( $user_id, $key );

        return [ 'success' => true ];
    }

    /**
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_dismiss_system_notice( $request ) {
        return $this->exec_write( [ $this, 'dismiss_system_notice' ], $request );
    }

    /**
     * Mark as read
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function mark_as_read( \WP_REST_Request $request ) {
        $user_id         = get_current_user_id();
        $notification_id = (int) $request->get_param( 'id' );

        $this->notification_service->mark_as_read_or_unread( $user_id, $notification_id );

        return [ 'success' => true ];
    }

    /**
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_mark_as_read( $request ) {
        return $this->exec_write( [ $this, 'mark_as_read' ], $request );
    }

    /**
     * Mark all notifications as read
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
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_mark_all_as_read( $request ) {
        return $this->exec_write( [ $this, 'mark_all_as_read' ], $request );
    }

    /**
     * Delete notification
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
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_delete_notification( $request ) {
        return $this->exec_write( [ $this, 'delete_notification' ], $request );
    }

    // ========== AGENT NOTIFICATION METHODS ==========

    /**
     * Get Agent's notifications
     *
     * @param \WP_REST_Request $request
     * @return array
     */
    public function get_agent_notifications( \WP_REST_Request $request ) {
        $agent = $this->auth_service->get_agent_record_of_current_user();
        if ( ! $agent ) {
            return new \WP_Error( 'not_an_agent', 'Current user is not an agent', [ 'status' => 403 ] );
        }

        $notifications = $this->notification_service->get_all_agent_notifications( $agent->agent_id );

        return [
            'data' => $notifications,
        ];
    }

    /**
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_get_agent_notifications( $request ) {
        return $this->exec_read( [ $this, 'get_agent_notifications' ], $request );
    }

    /**
     * Mark agent notification as read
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
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_mark_agent_notification_as_read( $request ) {
        return $this->exec_write( [ $this, 'mark_agent_notification_as_read' ], $request );
    }

    /**
     * Mark all agent notifications as read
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
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_mark_all_agent_notifications_as_read( $request ) {
        return $this->exec_write( [ $this, 'mark_all_agent_notifications_as_read' ], $request );
    }

    /**
     * Delete agent notification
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
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_delete_agent_notification( $request ) {
        return $this->exec_write( [ $this, 'delete_agent_notification' ], $request );
    }

    // ========== MOBILE NOTIFICATION SETTINGS ==========

    /**
     * @return array
     */
    public function get_mobile_settings() {
        return $this->mobile_settings_service->get( get_current_user_id() );
    }

    /**
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_get_mobile_settings( $request ) {
        return $this->exec_read( [ $this, 'get_mobile_settings' ], $request );
    }

    /**
     * @param \WP_REST_Request $request
     * @return array Saved settings.
     */
    public function put_mobile_settings( \WP_REST_Request $request ) {
        return $this->mobile_settings_service->update( get_current_user_id(), $request->get_json_params() );
    }

    /**
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function exec_put_mobile_settings( $request ) {
        return $this->exec_write( [ $this, 'put_mobile_settings' ], $request );
    }
}
