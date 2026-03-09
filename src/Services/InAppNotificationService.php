<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;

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

    /** @var AgentsService */
    private $agents_service;

    protected function __construct() {
        $this->agent_metas_service = AgentMetasService::get_instance();
        $this->agents_service      = AgentsService::get_instance();
    }

    /**
     * Get all notifications for a user
     *
     * @param int $user_id WordPress user ID.
     * @return array Array of notifications
     */
    public function get_all( $user_id ) {
        $notifications = get_user_meta( $user_id, self::USER_META_KEY, true );
        return is_array( $notifications ) ? $notifications : [];
    }

    /**
     * Get filtered notifications
     *
     * @param int   $user_id WordPress user ID.
     * @param array $args    Query arguments (is_read, type).
     * @return array Filtered notifications
     */
    public function query_where( $user_id, $args = [] ) {
        $all_notifications = $this->get_all( $user_id );

        // Apply filters
        $filtered = $all_notifications;

        // Filter by is_read
        if ( isset( $args['is_read'] ) ) {
            $is_read  = filter_var( $args['is_read'], FILTER_VALIDATE_BOOLEAN );
            $filtered = array_filter(
                $filtered,
                function ( $notification ) use ( $is_read ) {
                    return $notification['is_read'] === $is_read;
                }
            );
        }

        // Filter by type
        if ( isset( $args['type'] ) && ! empty( $args['type'] ) ) {
            $type     = $args['type'];
            $filtered = array_filter(
                $filtered,
                function ( $notification ) use ( $type ) {
                    return $notification['type'] === $type;
                }
            );
        }

        // Sort by created_at DESC (newest first) - already in order from array_unshift
        // But ensure consistent ordering
        usort(
            $filtered,
            function ( $a, $b ) {
                return strtotime( $b['created_at'] ) - strtotime( $a['created_at'] );
            }
        );

        // Re-index array
        return array_values( $filtered );
    }

    /**
     * Get total count with filters
     *
     * @param int   $user_id WordPress user ID.
     * @param array $args    Query arguments (is_read, type).
     * @return int Total count
     */
    public function count_where( $user_id, $args = [] ) {
        $all_notifications = $this->get_all( $user_id );

        // Apply same filters as query_where
        $filtered = $all_notifications;

        // Filter by is_read
        if ( isset( $args['is_read'] ) ) {
            $is_read  = filter_var( $args['is_read'], FILTER_VALIDATE_BOOLEAN );
            $filtered = array_filter(
                $filtered,
                function ( $notification ) use ( $is_read ) {
                    return $notification['is_read'] === $is_read;
                }
            );
        }

        // Filter by type
        if ( isset( $args['type'] ) && ! empty( $args['type'] ) ) {
            $type     = $args['type'];
            $filtered = array_filter(
                $filtered,
                function ( $notification ) use ( $type ) {
                    return $notification['type'] === $type;
                }
            );
        }

        return count( $filtered );
    }

    /**
     * Get unread notification count
     *
     * @param int $user_id WordPress user ID.
     * @return int Number of unread notifications
     */
    public function get_unread_count( $user_id ) {
        $notifications = $this->get_all( $user_id );
        return count(
            array_filter(
                $notifications,
                function ( $n ) {
                    return ! $n['is_read'];
                }
            )
        );
    }

    /**
     * Mark notification as read
     *
     * @param int $user_id         WordPress user ID.
     * @param int $notification_id Notification ID.
     * @return bool Success
     */
    public function mark_as_read( $user_id, $notification_id ) {
        $notifications = $this->get_all( $user_id );

        foreach ( $notifications as &$notification ) {
            if ( $notification['id'] === $notification_id ) {
                $notification['is_read'] = true;
                break;
            }
        }

        return update_user_meta( $user_id, self::USER_META_KEY, $notifications );
    }

    /**
     * Mark all notifications as read
     *
     * @param int $user_id WordPress user ID.
     * @return bool Success
     */
    public function mark_all_as_read( $user_id ) {
        $notifications = $this->get_all( $user_id );

        foreach ( $notifications as &$notification ) {
            $notification['is_read'] = true;
        }

        return update_user_meta( $user_id, self::USER_META_KEY, $notifications );
    }

    /**
     * Delete notification
     *
     * @param int $user_id         WordPress user ID.
     * @param int $notification_id Notification ID.
     * @return bool Success
     */
    public function delete( $user_id, $notification_id ) {
        $notifications = $this->get_all( $user_id );

        $notifications = array_filter(
            $notifications,
            function ( $n ) use ( $notification_id ) {
                return $n['id'] !== $notification_id;
            }
        );

        // Re-index array
        $notifications = array_values( $notifications );

        return update_user_meta( $user_id, self::USER_META_KEY, $notifications );
    }

    /**
     * Create notification (for testing/future use)
     *
     * @param int   $user_id WordPress user ID.
     * @param array $data    Notification data (type, title, message, data).
     * @return array Created notification
     */
    public function create( $user_id, $data ) {
        $notifications = $this->get_all( $user_id );

        $notification = [
            'id'         => $this->generate_id( $notifications ),
            'type'       => $data['type'],
            'title'      => $data['title'],
            'message'    => $data['message'],
            'data'       => $data['data'] ?? null,
            'created_at' => current_time( 'mysql' ),
            'is_read'    => false,
        ];

        // Add to beginning of array (newest first)
        array_unshift( $notifications, $notification );

        // Trim to 20 notifications (keep only the latest 20)
        if ( count( $notifications ) > 20 ) {
            $notifications = array_slice( $notifications, 0, 20 );
        }

        update_user_meta( $user_id, self::USER_META_KEY, $notifications );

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
     * Query agent notifications with filters
     *
     * @param int   $agent_id Agent ID.
     * @param array $args     Query arguments (is_read, type).
     * @return array Filtered notifications
     */
    public function query_agent_notifications( $agent_id, $args = [] ) {
        $all_notifications = $this->get_all_agent_notifications( $agent_id );

        // Apply filters (same as query_where but without targeted_role)
        $filtered = $all_notifications;

        // Filter by is_read
        if ( isset( $args['is_read'] ) ) {
            $is_read  = filter_var( $args['is_read'], FILTER_VALIDATE_BOOLEAN );
            $filtered = array_filter(
                $filtered,
                function ( $notification ) use ( $is_read ) {
                    return $notification['is_read'] === $is_read;
                }
            );
        }

        // Filter by type
        if ( isset( $args['type'] ) && ! empty( $args['type'] ) ) {
            $type     = $args['type'];
            $filtered = array_filter(
                $filtered,
                function ( $notification ) use ( $type ) {
                    return $notification['type'] === $type;
                }
            );
        }

        // Sort by created_at DESC (newest first)
        usort(
            $filtered,
            function ( $a, $b ) {
                return strtotime( $b['created_at'] ) - strtotime( $a['created_at'] );
            }
        );

        // Re-index array
        return array_values( $filtered );
    }

    /**
     * Count agent notifications with filters
     *
     * @param int   $agent_id Agent ID.
     * @param array $args     Query arguments (is_read, type).
     * @return int Total count
     */
    public function count_agent_notifications( $agent_id, $args = [] ) {
        $all_notifications = $this->get_all_agent_notifications( $agent_id );

        // Apply same filters as query_agent_notifications
        $filtered = $all_notifications;

        // Filter by is_read
        if ( isset( $args['is_read'] ) ) {
            $is_read  = filter_var( $args['is_read'], FILTER_VALIDATE_BOOLEAN );
            $filtered = array_filter(
                $filtered,
                function ( $notification ) use ( $is_read ) {
                    return $notification['is_read'] === $is_read;
                }
            );
        }

        // Filter by type
        if ( isset( $args['type'] ) && ! empty( $args['type'] ) ) {
            $type     = $args['type'];
            $filtered = array_filter(
                $filtered,
                function ( $notification ) use ( $type ) {
                    return $notification['type'] === $type;
                }
            );
        }

        return count( $filtered );
    }

    /**
     * Get agent unread notification count
     *
     * @param int $agent_id Agent ID.
     * @return int Number of unread notifications
     */
    public function get_agent_unread_count( $agent_id ) {
        $notifications = $this->get_all_agent_notifications( $agent_id );
        return count(
            array_filter(
                $notifications,
                function ( $n ) {
                    return ! $n['is_read'];
                }
            )
        );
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
            'created_at' => current_time( 'mysql' ),
            'is_read'    => false,
        ];

        // Add to beginning of array (newest first)
        array_unshift( $notifications, $notification );

        // Trim to 20 notifications (keep only the latest 20)
        if ( count( $notifications ) > 20 ) {
            $notifications = array_slice( $notifications, 0, 20 );
        }

        $this->agent_metas_service->upsert( $agent_id, self::AGENT_META_KEY, $notifications );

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
                $notification['is_read'] = true;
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
            $notification['is_read'] = true;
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
