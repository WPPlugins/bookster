<?php
namespace Bookster\Services;

use Bookster\Engine\Tasks\SendPushTask;
use Bookster\Features\Auth\Caps;
use Bookster\Features\Notification\NotificationAlertPolicy;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AgentModel;

/**
 * Turns new in-app notifications into OS pushes through the relay.
 *
 * Collects the pushes of one request and hands them to a background task at shutdown, so creating a
 * booking never waits on the relay. Settings are applied here, not on the phone: a push to a closed app
 * cannot be filtered on the device.
 *
 * A push raised during the user's quiet hours is held, then sent by {@see PushService::release_held()}.
 *
 * @method static PushService get_instance()
 */
class PushService extends BaseService {
    use SingletonTrait;

    /** The relay caps a request body at 4096 bytes; this leaves room for the JSON wrapper. */
    public const MAX_REQUEST_BYTES = 3800;
    /** The relay takes at most this many messages per request. */
    public const MAX_MESSAGES = 20;

    private const MAX_TITLE_CHARS = 200;
    private const MAX_BODY_CHARS  = 1000;
    private const MAX_TITLE_BYTES = 600;
    private const MAX_BODY_BYTES  = 2400;

    /** Runs before RegisterTasks (priority 10) writes the task queues. */
    private const SHUTDOWN_PRIORITY = 5;

    /** User meta: the pushes waiting for that user, as references into their notification list. */
    public const HELD_META_KEY = 'bookster_push_held';
    /** The app opens the notification list for this type. */
    public const HELD_SUMMARY_TYPE = 'held_summary';
    /** A push held by notifications being off or a sign-out must not arrive days later. */
    private const MAX_HOLD_SECONDS = DAY_IN_SECONDS;
    /** Seconds a writer waits for another to finish with a user's held list. */
    private const HELD_LOCK_TIMEOUT = 2;

    /** @var array[] */
    private $pending = [];

    /** @var RelayService */
    private $relay_service;
    /** @var MobileNotificationSettingsService */
    private $settings_service;
    /** @var JwtService */
    private $jwt_service;

    protected function __construct() {
        $this->relay_service    = RelayService::get_instance();
        $this->settings_service = MobileNotificationSettingsService::get_instance();
        $this->jwt_service      = JwtService::get_instance();
    }

    /**
     * @param int   $user_id      WordPress user the notification was created for.
     * @param array $notification As stored in the manager list.
     */
    public function queue_manager_push( int $user_id, array $notification ) {
        $this->queue( $user_id, NotificationAlertPolicy::SCOPE_MANAGER, $notification );
    }

    /**
     * @param int   $agent_id
     * @param array $notification As stored in the agent list.
     */
    public function queue_agent_push( int $agent_id, array $notification ) {
        if ( null === $this->relay_service->get_connected_account() ) {
            return;
        }
        $agent = AgentModel::find( $agent_id );
        // Not `empty()`: models read columns through `__get`, so `empty()` is always true.
        if ( $agent && (int) $agent->wp_user_id > 0 ) {
            $this->queue( (int) $agent->wp_user_id, NotificationAlertPolicy::SCOPE_AGENT, $notification, $agent_id );
        }
    }

    /**
     * Skips sites never connected to the relay, users no longer staff or signed out of the app, notifications from the list
     * the app does not show this user, and anything the user's settings mute. Quiet hours hold the push instead.
     *
     * @param int    $user_id
     * @param string $scope        Which list the notification was added to.
     * @param array  $notification
     * @param int    $agent_id     Whose list it is, for the agent scope.
     */
    private function queue( int $user_id, string $scope, array $notification, int $agent_id = 0 ) {
        if ( '' === (string) ( $notification['title'] ?? '' ) ) {
            return;
        }
        if ( null === $this->relay_service->get_connected_account() || ! $this->can_reach( $user_id, $scope ) ) {
            return;
        }

        $settings = $this->settings_service->get( $user_id );
        $now      = wp_date( 'H:i' );
        if ( NotificationAlertPolicy::should_alert( $notification, $settings, $scope, $now ) ) {
            $this->add_pending( self::build_message( $user_id, $notification ) );
        } elseif ( NotificationAlertPolicy::should_hold( $notification, $settings, $scope, $now ) ) {
            $this->hold( $user_id, $scope, $notification, $agent_id );
        }
    }

    /**
     * Whether the app is signed in for this user and shows them this list.
     *
     * @param  int    $user_id
     * @param  string $scope
     * @return bool
     */
    private function can_reach( int $user_id, string $scope ) {
        return self::app_scope( $user_id ) === $scope
            && $this->jwt_service->is_staff( $user_id )
            && ( new RefreshTokensService( $user_id ) )->has_live_session();
    }

    private function add_pending( array $message ) {
        if ( empty( $this->pending ) ) {
            add_action( 'shutdown', [ $this, 'dispatch_pending' ], self::SHUTDOWN_PRIORITY );
        }
        $this->pending[] = $message;
    }

    /**
     * A busy lock drops the push, as a failed send does: the in-app list still has it.
     *
     * @param int    $user_id
     * @param string $scope
     * @param array  $notification
     * @param int    $agent_id
     */
    private function hold( int $user_id, string $scope, array $notification, int $agent_id ) {
        $written = self::with_held_lock(
            $user_id,
            function () use ( $user_id, $scope, $notification, $agent_id ) {
                $held   = self::get_held( $user_id );
                $held[] = [
                    'id'         => (int) $notification['id'],
                    'created_at' => $notification['created_at'] ?? null,
                    'scope'      => $scope,
                    'agent_id'   => $agent_id,
                    'held_at'    => time(),
                ];
                return update_user_meta( $user_id, self::HELD_META_KEY, $held );
            }
        );
        if ( null !== $written ) {
            SendPushTask::get_instance()->schedule_release();
        }
    }

    /**
     * A request holding a push and the release cron both rewrite the user's whole list, so one would drop
     * what the other added. A MySQL session lock, as in {@see \Bookster\Features\Utils\AgentLock}, frees
     * itself if the process dies. Lock names are server-wide, so the name carries the site.
     *
     * @param  int      $user_id
     * @param  callable $callback Reads and writes the list.
     * @return mixed The callback's result, or null when the lock stayed busy and the callback did not run.
     */
    private static function with_held_lock( int $user_id, callable $callback ) {
        global $wpdb;
        $lock_name = 'bookster_push_held_' . substr( md5( $wpdb->dbname . $wpdb->prefix ), 0, 8 ) . '_' . $user_id;
        if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock_name, self::HELD_LOCK_TIMEOUT ) ) ) { // phpcs:ignore WordPress.DB
            return null;
        }
        try {
            // Another process wrote the list since this request may have cached it.
            wp_cache_delete( $user_id, 'user_meta' );
            return $callback();
        } finally {
            $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) ); // phpcs:ignore WordPress.DB
        }
    }

    /**
     * @param  int $user_id
     * @return array[]
     */
    private static function get_held( int $user_id ) {
        $held = get_user_meta( $user_id, self::HELD_META_KEY, true );
        return is_array( $held ) ? $held : [];
    }

    /**
     * Sends what can go out now for every user with held pushes. Run by the release task.
     *
     * @return bool Whether pushes are still held, so the task runs again.
     */
    public function release_held() {
        if ( null === $this->relay_service->get_connected_account() ) {
            return false;
        }
        $still_held = false;
        foreach ( self::held_user_ids() as $user_id ) {
            // A busy list counts as waiting.
            $waits      = self::with_held_lock( $user_id, fn() => $this->release_held_for_user( $user_id ) );
            $still_held = $still_held || false !== $waits;
        }
        return $still_held;
    }

    /** Whether a release has anything to do: pushes held on a site connected to the relay. */
    public function has_held(): bool {
        return null !== $this->relay_service->get_connected_account() && ! empty( self::held_user_ids( 1 ) );
    }

    /**
     * @param  int $limit -1 for all.
     * @return int[]
     */
    private static function held_user_ids( int $limit = -1 ): array {
        $user_ids = get_users(
            [
                'meta_key' => self::HELD_META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- held pushes are rare and short-lived.
                'fields'   => 'ID',
                'number'   => $limit,
            ]
        );
        return array_map( 'intval', $user_ids );
    }

    /**
     * Gone, read or too old is dropped. Sendable goes out. Anything else, such as still being in quiet hours or
     * notifications turned off for now, waits for the next run.
     *
     * @param  int $user_id
     * @return bool Whether some wait.
     */
    private function release_held_for_user( int $user_id ) {
        $settings = $this->settings_service->get( $user_id );
        $now      = wp_date( 'H:i' );
        $sendable = [];
        $waiting  = [];
        foreach ( self::get_held( $user_id ) as $item ) {
            $notification = $this->find_held_notification( $user_id, $item );
            if ( null === $notification || ! empty( $notification['read_at'] ) || time() - (int) $item['held_at'] > self::MAX_HOLD_SECONDS ) {
                continue;
            }
            if ( $this->can_reach( $user_id, $item['scope'] ) && NotificationAlertPolicy::should_alert( $notification, $settings, $item['scope'], $now ) ) {
                $sendable[] = $notification;
            } else {
                $waiting[] = $item;
            }
        }

        // Saved before sending: a failed send is dropped like any other push, never repeated.
        if ( empty( $waiting ) ) {
            delete_user_meta( $user_id, self::HELD_META_KEY );
        } else {
            update_user_meta( $user_id, self::HELD_META_KEY, $waiting );
        }

        if ( 1 === count( $sendable ) ) {
            $this->add_pending( self::build_message( $user_id, $sendable[0] ) );
        } elseif ( count( $sendable ) > 1 ) {
            $this->add_pending( self::build_held_summary( $user_id, count( $sendable ) ) );
        }
        return ! empty( $waiting );
    }

    /**
     * IDs can be reused after a delete, so the timestamp must match too.
     *
     * @param  int   $user_id
     * @param  array $item    One held entry.
     * @return array|null
     */
    private function find_held_notification( int $user_id, array $item ) {
        $notification_service = InAppNotificationService::get_instance();
        $notifications        = NotificationAlertPolicy::SCOPE_AGENT === $item['scope']
            ? $notification_service->get_all_agent_notifications( (int) $item['agent_id'] )
            : $notification_service->get_all( $user_id )['notifications'];

        foreach ( $notifications as $notification ) {
            if ( (int) $notification['id'] === (int) $item['id'] && ( $notification['created_at'] ?? null ) === $item['created_at'] ) {
                return $notification;
            }
        }
        return null;
    }

    /** One background task item per relay request. */
    public function dispatch_pending() {
        foreach ( self::chunk( $this->pending ) as $messages ) {
            SendPushTask::get_instance()->dispatch_messages( $messages );
        }
        $this->pending = [];
    }

    /**
     * The list the app shows this user: the same rule as the app's `useAuthScope`.
     *
     * @param  int $user_id
     * @return string
     */
    private static function app_scope( int $user_id ) {
        return user_can( $user_id, Caps::MANAGE_SHOP_RECORDS_CAP )
            ? NotificationAlertPolicy::SCOPE_MANAGER
            : NotificationAlertPolicy::SCOPE_AGENT;
    }

    /**
     * `data` carries what a tap needs to find the in-app notification again. The relay site id is added
     * when sending, see {@see RelayService::notify()}.
     *
     * @param  int   $user_id
     * @param  array $notification
     * @return array{user_id: int, title: string, body: string, data: array}
     */
    public static function build_message( int $user_id, array $notification ) {
        $data    = is_array( $notification['data'] ?? null ) ? $notification['data'] : [];
        $message = [
            'user_id' => $user_id,
            'title'   => self::fit( (string) $notification['title'], self::MAX_TITLE_CHARS, self::MAX_TITLE_BYTES ),
            'body'    => self::fit( (string) $notification['message'], self::MAX_BODY_CHARS, self::MAX_BODY_BYTES ),
            'data'    => array_merge(
                [
                    'id'             => (int) $notification['id'],
                    'type'           => (string) $notification['type'],
                    'date'           => $data['datetime_start'] ?? null,
                    'appointment_id' => isset( $data['appointment_id'] ) ? (int) $data['appointment_id'] : null,
                ],
                self::build_text_data( $data )
            ),
        ];
        if ( is_string( $notification['locale'] ?? null ) ) {
            $message['locale'] = $notification['locale'];
        }
        return $message;
    }

    /**
     * @param  array $data
     * @return array
     */
    private static function build_text_data( array $data ) {
        $text = [];
        if ( isset( $data['customer'] ) ) {
                $text['customer'] = self::fit( (string) $data['customer'], self::MAX_TITLE_CHARS, self::MAX_TITLE_BYTES );
        }

        if ( isset( $data['license_name'] ) ) {
            $text['license_name'] = self::fit( (string) $data['license_name'], self::MAX_TITLE_CHARS, self::MAX_TITLE_BYTES );
        }

        if ( isset( $data['count'] ) ) {
            $text['count'] = (int) $data['count'];
        }
        return $text;
    }

    /**
     * One alert in place of several held ones: each is still in the in-app list.
     *
     * @param  int $user_id
     * @param  int $count
     * @return array{user_id: int, title: string, body: string, data: array}
     */
    private static function build_held_summary( int $user_id, int $count ) {
        return [
            'user_id' => $user_id,
            'locale'  => determine_locale(),
            'title'   => __( 'New notifications', 'bookster' ),
            /* translators: %d: number of notifications */
            'body'    => sprintf( _n( '%d notification during your quiet hours.', '%d notifications during your quiet hours.', $count, 'bookster' ), $count ),
            'data'    => [
                'type'  => self::HELD_SUMMARY_TYPE,
                'count' => $count,
            ],
        ];
    }

    /**
     * Groups messages into relay requests within the message count and body size caps. A message too
     * large on its own (heavy JSON escaping) is dropped, so it cannot sink the others in its request.
     *
     * @param  array[] $messages
     * @return array[][]
     */
    public static function chunk( array $messages ) {
        $chunks  = [];
        $current = [];
        $bytes   = 0;
        foreach ( $messages as $message ) {
            $size = strlen( (string) wp_json_encode( $message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) + 1;
            if ( $size > self::MAX_REQUEST_BYTES ) {
                continue;
            }
            if ( ! empty( $current ) && ( count( $current ) >= self::MAX_MESSAGES || $bytes + $size > self::MAX_REQUEST_BYTES ) ) {
                $chunks[] = $current;
                $current  = [];
                $bytes    = 0;
            }
            $current[] = $message;
            $bytes    += $size;
        }
        if ( ! empty( $current ) ) {
            $chunks[] = $current;
        }
        return $chunks;
    }

    /**
     * Shortens to the character limit, then to the byte limit on a character boundary.
     *
     * @param  string $text
     * @param  int    $max_chars
     * @param  int    $max_bytes
     * @return string
     */
    private static function fit( string $text, int $max_chars, int $max_bytes ) {
        // PCRE in UTF-8 mode instead of mbstring, which WordPress does not require.
        if ( ! preg_match( '/^.{0,' . $max_chars . '}/su', $text, $matches ) ) {
            return '';
        }
        // Cut at the byte limit, then drop the bytes of a character split by the cut (at most 3).
        $text = substr( $matches[0], 0, $max_bytes );
        $i    = 0;
        while ( $i < 3 && ! preg_match( '//u', $text ) ) {
            $text = substr( $text, 0, -1 );
            ++$i;
        }
        return $text;
    }
}
