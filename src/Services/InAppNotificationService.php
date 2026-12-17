<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Auth\Roles;
use Bookster\Features\Logger;

/**
 * In-App Notification Service
 *
 * Handles notification storage and retrieval using WordPress user meta.
 * Notifications are stored as JSON-encoded array in user meta.
 */
class InAppNotificationService extends BaseService {
    use SingletonTrait;

    const USER_META_KEY  = 'bookster_notifications';
    const AGENT_META_KEY = 'bookster_agent_notifications';

    /** @var AgentMetasService */
    private $agent_metas_service;

    protected function __construct() {
        $this->agent_metas_service = AgentMetasService::get_instance();
    }

    /**
     * Get all notification data for a user
     *
     * @param int $user_id WordPress user ID.
     * @return object Object with the following properties:
     *                - notifications: array
     *                - system_meta: object
     */
    public function get_all( $user_id ) {
        $noti_data = get_user_meta( $user_id, self::USER_META_KEY, true );

        // Set default values
        $default = [
            'notifications' => [],
            'system_meta'   => [
                'wizard'  => [
                    'read_at'      => null,
                    'dismissed_at' => null,
                ],
                'license' => [
                    'read_at'      => null,
                    'dismissed_at' => null,
                ],
            ],
        ];

        return array_replace_recursive( $default, $noti_data ? $noti_data : [] );
    }

    /**
     * Dismiss a system notice (30-day snooze)
     *
     * @param int    $user_id WordPress user ID.
     * @param string $key     'wizard' or 'license'.
     * @return bool Success
     */
    public function dismiss_system_notice( $user_id, $key ) {
        if ( ! in_array( $key, [ 'wizard', 'license' ], true ) ) {
            return false;
        }

        $noti_data = $this->get_all( $user_id );

        $noti_data['system_meta'][ $key ]['dismissed_at'] = current_time( 'mysql' );

        return update_user_meta( $user_id, self::USER_META_KEY, $noti_data );
    }

    /**
     * Reset a system notice's read_at to null for every admin-dashboard user
     * (WordPress administrators + Bookster managers)
     *
     * @param string $key 'wizard' or 'license'.
     * @return void
     */
    public static function reset_system_notice_for_all_admins( $key ) {
        if ( ! in_array( $key, [ 'wizard', 'license' ], true ) ) {
            return;
        }

        $instance = self::get_instance();
        $admins   = get_users( [ 'role__in' => [ Roles::MANAGER_ROLE, 'administrator' ] ] );

        foreach ( $admins as $admin ) {
            $noti_data                                   = $instance->get_all( $admin->ID );
            $noti_data['system_meta'][ $key ]['read_at'] = null;
            update_user_meta( $admin->ID, self::USER_META_KEY, $noti_data );
        }
    }

    /**
     * Mark notification as read or unread
     *
     * @param int  $user_id         WordPress user ID.
     * @param int  $notification_id Notification ID. -1 for wizard notice; -2 for license notice.
     * @param bool $is_read        Whether to mark as read (true) or unread (false).
     * @return bool Success
     */
    public function mark_as_read_or_unread( $user_id, $notification_id, $is_read = true ) {
        $noti_data = $this->get_all( $user_id );

        if ( $notification_id === -1 ) {
            $noti_data['system_meta']['wizard']['read_at'] = $is_read ? current_time( 'mysql' ) : null;
            return update_user_meta( $user_id, self::USER_META_KEY, $noti_data );
        }
        if ( $notification_id === -2 ) {
            $noti_data['system_meta']['license']['read_at'] = $is_read ? current_time( 'mysql' ) : null;
            return update_user_meta( $user_id, self::USER_META_KEY, $noti_data );
        }

        foreach ( $noti_data['notifications'] as &$notification ) {
            if ( $notification['id'] === $notification_id ) {
                $notification['read_at'] = $is_read ? current_time( 'mysql' ) : null;
                break;
            }
        }

        return update_user_meta( $user_id, self::USER_META_KEY, $noti_data );
    }

    /**
     * Mark all notifications as read
     *
     * @param int $user_id WordPress user ID.
     * @return bool Success
     */
    public function mark_all_as_read( $user_id ) {
        $noti_data = $this->get_all( $user_id );

        $time = current_time( 'mysql' );
        foreach ( $noti_data['notifications'] as &$notification ) {
            $notification['read_at'] = $time;
        }

        $noti_data['system_meta']['wizard']['read_at']  = $time;
        $noti_data['system_meta']['license']['read_at'] = $time;

        return update_user_meta( $user_id, self::USER_META_KEY, $noti_data );
    }

    /**
     * Delete notification
     *
     * @param int $user_id         WordPress user ID.
     * @param int $noti_id Notification ID.
     * @return bool Success
     */
    public function delete( $user_id, $noti_id ) {
        $noti_data = $this->get_all( $user_id );

        $notifications = array_filter(
            $noti_data['notifications'],
            function ( $n ) use ( $noti_id ) {
                return $n['id'] !== $noti_id;
            }
        );

        // Re-index array
        $notifications = array_values( $notifications );

        $noti_data['notifications'] = $notifications;

        return update_user_meta( $user_id, self::USER_META_KEY, $noti_data );
    }

    /**
     * Create notification (for testing/future use)
     *
     * @param int   $user_id WordPress user ID.
     * @param array $data    Notification data (type, title, message, data).
     * @return array Created notification
     */
    public function create( $user_id, $data ) {
        $noti_data = $this->get_all( $user_id );

        $notification = [
            'id'         => $this->generate_id( $noti_data['notifications'] ),
            'type'       => $data['type'],
            'title'      => $data['title'],
            'message'    => $data['message'],
            'data'       => $data['data'] ?? null,
            'locale'     => determine_locale(),
            'created_at' => current_time( 'mysql' ),
            'read_at'    => null,
        ];

        // Add to beginning of array (newest first)
        array_unshift( $noti_data['notifications'], $notification );

        // Trim to 20 notifications (keep only the latest 20)
        if ( count( $noti_data['notifications'] ) > 20 ) {
            $noti_data['notifications'] = array_slice( $noti_data['notifications'], 0, 20 );
        }

        update_user_meta( $user_id, self::USER_META_KEY, $noti_data );

        // Pushes are optional: a failure is logged and never stops the in-app notification.
        try {
            PushService::get_instance()->queue_manager_push( (int) $user_id, $notification );
        } catch ( \Throwable $e ) {
            Logger::log_throwable( $e );
        }

        return $notification;
    }

    /**
     * Generate unique ID for notification
     *
     * @param array $notifications Existing notifications.
     * @return int New ID
     */
    private function generate_id( $notifications ) {
        if ( empty( $notifications ) ) {
            return 1;
        }
        $max_id = max( array_column( $notifications, 'id' ) );
        return $max_id + 1;
    }

    // ========== AGENT NOTIFICATION METHODS ==========

    /**
     * Get all agent notifications
     *
     * @param int $agent_id Agent ID.
     * @return array Array of notifications
     */
    public function get_all_agent_notifications( $agent_id ) {
        $meta = $this->agent_metas_service->get_by_meta_key( $agent_id, self::AGENT_META_KEY );
        return $meta ? $meta->meta_value : [];
    }


    /**
     * Create agent notification
     *
     * @param int   $agent_id Agent ID.
     * @param array $data     Notification data (type, title, message, data).
     * @return array Created notification
     */
    public function create_agent_notification( $agent_id, $data ) {
        $notifications = $this->get_all_agent_notifications( $agent_id );

        $notification = [
            'id'         => $this->generate_id( $notifications ),
            'type'       => $data['type'],
            'title'      => $data['title'],
            'message'    => $data['message'],
            'data'       => $data['data'] ?? null,
            'locale'     => determine_locale(),
            'created_at' => current_time( 'mysql' ),
            'read_at'    => null,
        ];

        // Add to beginning of array (newest first)
        array_unshift( $notifications, $notification );

        // Trim to 20 notifications (keep only the latest 20)
        if ( count( $notifications ) > 20 ) {
            $notifications = array_slice( $notifications, 0, 20 );
        }

        $this->agent_metas_service->upsert( $agent_id, self::AGENT_META_KEY, $notifications );

        try {
            PushService::get_instance()->queue_agent_push( (int) $agent_id, $notification );
        } catch ( \Throwable $e ) {
            Logger::log_throwable( $e );
        }

        return $notification;
    }

    /**
     * Mark agent notification as read
     *
     * @param int $agent_id        Agent ID.
     * @param int $notification_id Notification ID.
     * @return bool Success
     */
    public function mark_agent_notification_as_read( $agent_id, $notification_id ) {
        $notifications = $this->get_all_agent_notifications( $agent_id );

        foreach ( $notifications as &$notification ) {
            if ( $notification['id'] === $notification_id ) {
                $notification['read_at'] = current_time( 'mysql' );
                break;
            }
        }

        return $this->agent_metas_service->upsert( $agent_id, self::AGENT_META_KEY, $notifications );
    }

    /**
     * Mark all agent notifications as read
     *
     * @param int $agent_id Agent ID.
     * @return bool Success
     */
    public function mark_all_agent_notifications_as_read( $agent_id ) {
        $notifications = $this->get_all_agent_notifications( $agent_id );

        foreach ( $notifications as &$notification ) {
            $notification['read_at'] = current_time( 'mysql' );
        }

        return $this->agent_metas_service->upsert( $agent_id, self::AGENT_META_KEY, $notifications );
    }

    /**
     * Delete agent notification
     *
     * @param int $agent_id        Agent ID.
     * @param int $notification_id Notification ID.
     * @return bool Success
     */
    public function delete_agent_notification( $agent_id, $notification_id ) {
        $notifications = $this->get_all_agent_notifications( $agent_id );

        $notifications = array_filter(
            $notifications,
            function ( $n ) use ( $notification_id ) {
                return $n['id'] !== $notification_id;
            }
        );

        // Re-index array
        $notifications = array_values( $notifications );

        return $this->agent_metas_service->upsert( $agent_id, self::AGENT_META_KEY, $notifications );
    }
}
