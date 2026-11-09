<?php
namespace Bookster\Features\Notification;

/**
 * Whether a new notification should raise an OS alert for a user. The in-app list always shows it.
 *
 * Mirrors `shouldAlert` in mobile/bookster/src/lib/helpers/notification.helper.ts; both pass
 * tests/fixtures/notification-alert-policy.json.
 *
 * Framework-free so it can be unit tested without WordPress.
 */
class NotificationAlertPolicy {

    public const SCOPE_MANAGER = 'manager';
    public const SCOPE_AGENT   = 'agent';

    /**
     * @param  array  $notification { type: string, data: array|null, read_at: string|null }.
     * @param  array  $settings     Complete settings, see {@see MobileNotificationSettings::normalize()}.
     * @param  string $scope        'manager' or 'agent': which list the notification belongs to.
     * @param  string $now          "HH:mm" in the site timezone.
     * @return bool
     */
    public static function should_alert( array $notification, array $settings, string $scope, string $now ) {
        return empty( $notification['read_at'] )
            && ! empty( $settings['enabled'] )
            && ! self::is_in_quiet_hours( $settings['quietHours'], $now )
            && self::passes_filters( $notification, $settings, $scope );
    }

    /**
     * Whether the only thing stopping the alert right now is quiet hours, so it should wait for them to end.
     *
     * @param  array  $notification
     * @param  array  $settings
     * @param  string $scope
     * @param  string $now
     * @return bool
     */
    public static function should_hold( array $notification, array $settings, string $scope, string $now ) {
        if ( ! self::is_in_quiet_hours( $settings['quietHours'], $now ) ) {
            return false;
        }
        $settings['quietHours']['enabled'] = false;
        return self::should_alert( $notification, $settings, $scope, $now );
    }

    /**
     * The window includes its start and excludes its end, and wraps past midnight when the end is
     * earlier than the start (22:00 → 07:00).
     *
     * @param  array  $quiet_hours { enabled: bool, start: string, end: string }.
     * @param  string $now         "HH:mm".
     * @return bool
     */
    public static function is_in_quiet_hours( array $quiet_hours, string $now ) {
        if ( empty( $quiet_hours['enabled'] ) ) {
            return false;
        }
        $start   = self::to_minutes( $quiet_hours['start'] );
        $end     = self::to_minutes( $quiet_hours['end'] );
        $current = self::to_minutes( $now );

        return $start < $end
            ? $current >= $start && $current < $end
            : $current >= $start || $current < $end;
    }

    /**
     * Location, service and agent filters. License notifications concern no record, so they always pass.
     *
     * @param  array  $notification
     * @param  array  $settings
     * @param  string $scope
     * @return bool
     */
    private static function passes_filters( array $notification, array $settings, string $scope ) {
        if ( 0 !== strpos( (string) $notification['type'], 'book_' ) ) {
            return true;
        }

        $data         = is_array( $notification['data'] ?? null ) ? $notification['data'] : [];
        $location_ids = ! empty( $data['location_id'] ) ? [ (int) $data['location_id'] ] : [];
        $service_ids  = ! empty( $data['service_id'] ) ? [ (int) $data['service_id'] ] : [];
        // Agents only ever get their own bookings, so the agent filter is a manager setting.
        $agent_ids = self::SCOPE_MANAGER === $scope && is_array( $data['agent_ids'] ?? null )
            ? array_map( 'intval', $data['agent_ids'] )
            : [];

        return self::passes_filter( $settings['locations'], $location_ids )
            && self::passes_filter( $settings['services'], $service_ids )
            && self::passes_filter( $settings['agents'], $agent_ids );
    }

    /**
     * A notification without the record (no location, or older data without IDs) is never held back.
     *
     * @param  array $filter { enabled: string, enabled_ids: int[] }.
     * @param  int[] $ids
     * @return bool
     */
    private static function passes_filter( array $filter, array $ids ) {
        if ( empty( $ids ) ) {
            return true;
        }
        if ( MobileNotificationSettings::FILTER_ENABLED === $filter['enabled'] ) {
            return true;
        }
        if ( MobileNotificationSettings::FILTER_DISABLED === $filter['enabled'] ) {
            return false;
        }
        return ! empty( array_intersect( $ids, array_map( 'intval', $filter['enabled_ids'] ) ) );
    }

    private static function to_minutes( string $time ) {
        [ $hours, $minutes ] = array_map( 'intval', explode( ':', $time ) );
        return $hours * 60 + $minutes;
    }
}
