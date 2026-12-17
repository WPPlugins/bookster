<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Logger;
use Bookster\Features\Notice\CustomerLocale;
use Bookster\Features\Notice\NoticeScope;
use Bookster\Features\Notice\SystemNotices;
use Bookster\Features\Notice\TriggerCatalog;
use Bookster\Features\Notice\NoticeRuns;
use Bookster\Features\Notice\NoticeRunHandler;
use Bookster\Features\Notice\NoticeSent;
use Bookster\Features\Notice\ReminderAnchor;
use Bookster\Features\Record\RecordTypes;
use Bookster\Features\Runs\Runs;
use Bookster\Features\Runs\RunClaims;
use Bookster\Features\Runs\RunKind;
use Bookster\Features\Runs\RunStore;
use Bookster\Features\Runs\RunWorker;
use Bookster\Engine\ActDeact;
use Bookster\Engine\Tasks\SendApptNoticeEmailsTask;
use Bookster\Features\Auth\Caps;
use Bookster\Features\Order\BookingDates;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Order\OrderKinds;
use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Features\Notice\Data\Items\RefundItem;
use Bookster\Models\OrderModel;
use Bookster\Models\TransactionModel;

/**
 * Sends the built-in notices of each trigger through every registered channel, once per recipient.
 *
 * A channel registers through `bookster_notice_channels`: id => [ 'enabled' => callable(): string[]
 * (notice ids switched on), and 'deliver' => callable( array $delivery, array $trigger ): NoticeMessage,
 * or, from an add-on built before 3.5, only 'send' => callable( array $delivery, array $trigger ) ].
 * A delivery is SystemNotices::deliveries_of() plus appointment_id (of its earliest booking) and order_id.
 * Only the listed recipients get it: an agent delivery may cover some of an appointment's agents.
 *
 * A channel with `deliver` gets one notice run per delivery (NoticeRuns), sent by the runner, which calls
 * `deliver` when the run is due so the message reads current data. A NotFoundException from `deliver`
 * skips the run. A channel with only `send` sends as before, with no run, so nothing goes out twice.
 * While the run tables aren't ready, `deliver` sends at once with no record.
 *
 * @method static NoticeService get_instance()
 */
class NoticeService extends BaseService {
    use SingletonTrait;

    /** @var BookingEventService */
    private $booking_event_service;
    /** @var BookingsService */
    private $bookings_service;
    /** @var AppointmentsService */
    private $appointments_service;

    /** @var array bookings_of() results of the trigger being sent. */
    private $loaded = [];

    /** @var bool A trigger is being sent, so bookings_of() may share its results. */
    private $in_trigger = false;

    /** The first build whose upgrade creates the run tables: later updates keep using them meanwhile. */
    private const RUNS_SINCE = '3.5.0-dev1';

    /** @var true[] Agent move notices sent in this request, by channel, notice, appointment and agents. */
    private $moved_for_agents = [];

    protected function __construct() {
        $this->booking_event_service = BookingEventService::get_instance();
        $this->bookings_service      = BookingsService::get_instance();
        $this->appointments_service  = AppointmentsService::get_instance();

        // Bookings are loaded once per trigger and shared with its other listeners.
        add_action( 'bookster_trigger', [ $this, 'start_trigger' ], 0 );
        add_action( 'bookster_trigger', [ $this, 'send' ] );
        add_action( 'bookster_trigger', [ $this, 'end_trigger' ], PHP_INT_MAX );
        add_filter( 'bookster_run_handlers', [ $this, 'register_run_handler' ] );
        add_action( 'admin_notices', [ $this, 'render_outdated_channels' ] );
    }

    public function start_trigger() {
        $this->loaded     = [];
        $this->in_trigger = true;
    }

    public function end_trigger() {
        $this->loaded     = [];
        $this->in_trigger = false;
    }

    /**
     * Task args of a delivery, for add-ons built before 3.5 that still queue their own sends. One booking queues what a single-booking notice always did, plus the agents
     * it is for.
     *
     * @param array $delivery See the class doc.
     */
    public static function task_args( array $delivery ): array {
        $args = [
            'appt_id'      => $delivery['appointment_id'],
            'booking_id'   => $delivery['booking_ids'][0],
            'notice_event' => $delivery['notice'],
        ];
        if ( count( $delivery['booking_ids'] ) > 1 ) {
            $args['booking_ids'] = $delivery['booking_ids'];
            $args['order_id']    = $delivery['order_id'];
        }
        if ( SystemNotices::RECIPIENT_AGENT === $delivery['recipient'] ) {
            $args['recipient_ids'] = $delivery['recipient_ids'];
        }
        return $args;
    }

    /**
     * The scope a task's args describe; null for one booking.
     *
     * @param array $args             From task_args(), or a reminder's booking_ids + order_id.
     * @param bool  $with_order_total False for agents.
     */
    public function scope_of_args( array $args, bool $with_order_total ): ?NoticeScope {
        return isset( $args['booking_ids'] ) ? $this->scope_of( $args['booking_ids'], $args['order_id'] ?? null, $with_order_total ) : null;
    }

    /**
     * Every booking of an order with its appointment, earliest first.
     *
     * @param int $order_id
     * @return array{0: BookingModel[], 1: AppointmentModel[]}
     */
    public function order_bookings( int $order_id ): array {
        $ids = array_map(
            function ( $booking ) {
                return (int) $booking->booking_id;
            },
            OrdersService::get_instance()->get_bookings( $order_id )
        );
        return empty( $ids ) ? [ [], [] ] : $this->bookings_of( $ids );
    }

    /**
     * @param array $trigger TriggerService root: trigger, order_id, booking_ids, trigger_by.
     */
    public function send( array $trigger ) {
        $trigger_by = $trigger['trigger_by'];
        if ( ! $this->booking_event_service->is_trigger_by_bookster_user( $trigger_by ) || ! SystemNotices::has_notices_for( $trigger['trigger'] ) ) {
            return;
        }
        $channels = apply_filters( 'bookster_notice_channels', [] );
        if ( empty( $channels ) ) {
            return;
        }
        // A trigger about a record with no bookings, such as a package purchase, goes to its root customer.
        $bookings     = [];
        $appointments = [];
        if ( ! empty( $trigger['booking_ids'] ) ) {
            try {
                [ $bookings, $appointments ] = $this->bookings_of( $trigger['booking_ids'] );
            } catch ( \Throwable $ex ) {
                Logger::log_throwable( $ex );
                return;
            }
            if ( empty( $bookings ) ) {
                return;
            }
        }

        $items          = array_map(
            function ( BookingModel $booking ) use ( $appointments ) {
                return [
                    'booking_id'  => (int) $booking->booking_id,
                    'book_status' => $booking->book_status,
                    'customer_id' => null === $booking->customer_id ? null : (int) $booking->customer_id,
                    'agent_ids'   => $appointments[ (int) $booking->appointment_id ]->agent_ids,
                ];
            },
            $bookings
        );
        $appointment_of = array_column( array_map( fn( $b ) => [ (int) $b->booking_id, (int) $b->appointment_id ], $bookings ), 1, 0 );
        $by_customer    = $this->booking_event_service->is_trigger_by_customer( $trigger_by );

        $customer_id = empty( $items ) ? ( isset( $trigger['customer_id'] ) ? (int) $trigger['customer_id'] : null ) : $items[0]['customer_id'];

        foreach ( $channels as $channel_id => $channel ) {
            // One failing channel must not stop the others.
            try {
                $deliveries = SystemNotices::deliveries_of( $trigger['trigger'], $items, $by_customer, call_user_func( $channel['enabled'] ), $trigger );
                foreach ( $deliveries as $delivery ) {
                    if ( ! SystemNotices::sends_on( $delivery['notice'], (string) $channel_id ) ) {
                        continue;
                    }
                    $delivery['appointment_id'] = empty( $delivery['booking_ids'] ) ? null : $appointment_of[ $delivery['booking_ids'][0] ];
                    $delivery['order_id']       = $trigger['order_id'];
                    if ( null !== $delivery['appointment_id'] && $this->is_repeat_move_for_agents( (string) $channel_id, $trigger['trigger'], $delivery, (string) $appointments[ $delivery['appointment_id'] ]->datetime_start ) ) {
                        continue;
                    }
                    $this->dispatch( (string) $channel_id, $channel, $delivery, $trigger, $customer_id );
                }
            } catch ( \Throwable $ex ) {
                Logger::log_throwable( $ex );
            }
        }
    }

    /**
     * A group appointment's move records a booking.moved per booking; its agents get one notice of it.
     *
     * @param string $channel_id
     * @param string $trigger
     * @param array  $delivery
     * @param string $start      The appointment's new start: a later move to another time is news.
     */
    private function is_repeat_move_for_agents( string $channel_id, string $trigger, array $delivery, string $start ): bool {
        if ( TriggerCatalog::BOOKING_MOVED !== $trigger || SystemNotices::RECIPIENT_AGENT !== $delivery['recipient'] ) {
            return false;
        }
        $key = implode( ':', [ $channel_id, $delivery['notice'], $delivery['appointment_id'], $start, implode( ',', $delivery['recipient_ids'] ) ] );
        if ( isset( $this->moved_for_agents[ $key ] ) ) {
            return true;
        }
        $this->moved_for_agents[ $key ] = true;
        return false;
    }

    /**
     * One delivery on one channel: a notice run the runner sends, or today's direct send for a channel
     * with only `send`.
     *
     * @param string   $channel_id
     * @param array    $channel     See the class doc.
     * @param array    $delivery    See the class doc.
     * @param array    $trigger     TriggerService root.
     * @param int|null $customer_id The bookings' customer.
     * @param bool     $resend      Sent by hand from the booking.
     * @return int|null The run's id; null when no run was made.
     */
    public function dispatch( string $channel_id, array $channel, array $delivery, array $trigger, ?int $customer_id, bool $resend = false ): ?int {
        if ( ! isset( $channel['deliver'] ) ) {
            if ( isset( $channel['send'] ) ) {
                CustomerLocale::during( $delivery, fn() => call_user_func( $channel['send'], $delivery, $trigger ) );
            }
            return null;
        }
        if ( ! self::runs_ready() ) {
            try {
                CustomerLocale::during(
                    $delivery,
                    function () use ( $channel, $delivery, $trigger ) {
                        $message = call_user_func( $channel['deliver'], $delivery, $trigger );
                        if ( ! $message->is_skipped() ) {
                            $message->send();
                        }
                    }
                );
            } catch ( \Throwable $ex ) {
                Logger::log_throwable( $ex );
            }
            return null;
        }
        $run   = NoticeRuns::run_of( $delivery, $channel_id, $trigger, $customer_id, $resend );
        $await = $this->awaited_queues();
        if ( $await ) {
            $run['scope']['await'] = $await;
        }
        $claim_key = isset( $delivery['claim'] ) && ! $resend ? NoticeRuns::delivery_claim_key( $channel_id, (string) $delivery['claim'] ) : null;
        if ( null === $claim_key ) {
            return Runs::start( $run );
        }
        $claimed = RunClaims::take(
            $claim_key,
            [
                'workflow_key' => $run['workflow_key'],
                'subject_type' => $run['subject_type'],
                'subject_id'   => $run['subject_id'],
            ]
        );
        if ( ! $claimed ) {
            return null;
        }
        try {
            return Runs::start( $run );
        } catch ( \Throwable $ex ) {
            RunClaims::release( $claim_key );
            throw $ex;
        }
    }

    /**
     * Sends a notice by hand, now: a new run marked as a resend, with no claim, so it goes out even after
     * the same notice or reminder did. A refused send stays on the runner to try again.
     *
     * @param string $channel_id
     * @param array  $delivery   See the class doc.
     * @return string NoticeRuns result: sent, pending (refused, tried again later), skipped, failed, or queued
     *                (notices are paused, or another process is sending it).
     */
    public function resend( string $channel_id, array $delivery ): string {
        $channel = self::channel( $channel_id );
        if ( ! isset( $channel['deliver'] ) ) {
            return NoticeRuns::SKIPPED;
        }
        $trigger = [
            'trigger' => 'resend',
            'subject' => [
                'type' => 'booking',
                'id'   => (int) $delivery['booking_ids'][0],
            ],
            'actor'   => TriggerService::actor_of( [ 'trigger_by' => [ 'bookster', 'manager' ] ] ),
        ];
        if ( ! self::runs_ready() ) {
            try {
                return CustomerLocale::during(
                    $delivery,
                    function () use ( $channel, $delivery, $trigger ) {
                        $message = call_user_func( $channel['deliver'], $delivery, $trigger );
                        return $message->is_skipped() ? NoticeRuns::SKIPPED : ( $message->send() ? NoticeRuns::SENT : NoticeRuns::FAILED );
                    }
                );
            } catch ( \Throwable $ex ) {
                Logger::log_throwable( $ex );
                return NoticeRuns::FAILED;
            }
        }
        // Run here, so no process needs waking for it.
        $run_id = RunStore::create( NoticeRuns::run_of( $delivery, $channel_id, $trigger, $delivery['customer_id'] ?? null, true ) );
        if ( ! RunWorker::get_instance()->run_now( $run_id ) ) {
            return NoticeRuns::QUEUED;
        }
        $run = RunStore::get( $run_id );
        return NoticeRuns::result_of( (string) $run->status, $run->error );
    }

    /**
     * Resends a failed or unknown notice run from Notifications › Sent: a new run with the same delivery,
     * marked as a resend and pointing back at it. Each run is resent at most once.
     *
     * @param int $run_id
     * @return array|\WP_Error The new run's NoticeSent row.
     */
    public function resend_run( int $run_id ) {
        $run = self::runs_ready() ? RunStore::get( $run_id ) : null;
        if ( ! $run || RunKind::NOTICE !== $run->kind ) {
            return new \WP_Error( 'bookster_not_found', __( 'This notice was not found.', 'bookster' ), [ 'status' => 404 ] );
        }
        $scope    = (array) json_decode( (string) $run->scope, true );
        $channel  = self::channel( (string) ( $scope['channel'] ?? '' ) );
        $delivery = $scope['delivery'] ?? null;
        $status   = NoticeRuns::result_of( (string) $run->status, $run->error );
        if ( ! NoticeSent::can_resend( $status ) ) {
            return new \WP_Error( 'bookster_resend_refused', __( 'Only a notice that failed, or may not have gone out, can be resent.', 'bookster' ), [ 'status' => 409 ] );
        }
        if ( ! isset( $channel['deliver'] ) || ! is_array( $delivery ) || ( empty( $delivery['booking_ids'] ) && empty( $delivery['data'] ) ) ) {
            return new \WP_Error( 'bookster_resend_refused', __( 'Its channel is no longer active, so it can\'t be resent.', 'bookster' ), [ 'status' => 409 ] );
        }
        if ( ! NoticeSent::claim_resend( $run_id ) ) {
            return new \WP_Error( 'bookster_resend_refused', __( 'This notice was resent already.', 'bookster' ), [ 'status' => 409 ] );
        }
        $trigger = [
            'trigger' => 'resend',
            'subject' => [
                'type' => $run->subject_type,
                'id'   => null === $run->subject_id ? null : (int) $run->subject_id,
            ],
            'actor'   => TriggerService::actor_of( [ 'trigger_by' => [ 'bookster', 'manager' ] ] ),
        ];
        try {
            $new_id = RunStore::create(
                NoticeRuns::run_of( $delivery, (string) $scope['channel'], $trigger, null === $run->customer_id ? null : (int) $run->customer_id, true ) + [
                    'parent_run_id' => $run_id,
                    'root_run_id'   => null === $run->root_run_id ? $run_id : (int) $run->root_run_id,
                ]
            );
        } catch ( \Throwable $ex ) {
            RunClaims::release( NoticeSent::resend_claim_key( $run_id ) );
            throw $ex;
        }
        RunWorker::get_instance()->run_now( $new_id );
        return NoticeSent::get( $new_id );
    }

    /**
     * Starts a reminder's run once: the claim on reminder, channel, subject and anchor time makes a scan
     * that finds it again start none, and a moved booking, with a new anchor, a new one.
     *
     * @param string      $channel_id   A `bookster_reminder_channels` id.
     * @param array       $channel      Its entry, with `deliver`.
     * @param array       $delivery     See the class doc; `notice` is the reminder id.
     * @param string      $reminder_id
     * @param string      $subject_type `booking` or `order` for a customer reminder, `appointment` for an agent one.
     * @param int         $subject_id
     * @param string      $anchor_utc   The time the reminder counts from, UTC.
     * @param string      $due_utc      When it fell due, UTC.
     * @param string      $direction    before | after.
     * @param string|null $claim_utc    The time the claim counts from when it isn't $anchor_utc: an order's
     *                                  (ReminderAnchor::claim_time_of()), UTC.
     * @return int|null The run's id; null when it is past, already claimed, or the run tables aren't ready.
     */
    public function start_reminder( string $channel_id, array $channel, array $delivery, string $reminder_id, string $subject_type, int $subject_id, string $anchor_utc, string $due_utc, string $direction, ?string $claim_utc = null ): ?int {
        if ( ! self::runs_ready() || ! isset( $channel['deliver'] ) || NoticeRuns::is_past( $direction, $anchor_utc, $due_utc, time() ) ) {
            return null;
        }
        $workflow_key = NoticeRuns::workflow_key( $reminder_id );
        $claim_key    = NoticeRuns::reminder_claim_key( $reminder_id, $channel_id, $subject_type, $subject_id, $claim_utc ?? $anchor_utc );
        $claimed      = RunClaims::take(
            $claim_key,
            [
                'workflow_key' => substr( $workflow_key, 0, 100 ),
                'subject_type' => $subject_type,
                'subject_id'   => $subject_id,
                'expires_at'   => gmdate( 'Y-m-d H:i:s', max( (int) strtotime( $anchor_utc . ' UTC' ), (int) strtotime( $due_utc . ' UTC' ) ) + NoticeRuns::CLAIM_DAYS * DAY_IN_SECONDS ),
            ]
        );
        if ( ! $claimed ) {
            return null;
        }
        $trigger = [
            'trigger' => ReminderAnchor::trigger_of( RecordTypes::ORDER === $subject_type ? ReminderAnchor::GROUP_ORDER : ReminderAnchor::GROUP_BOOKING ),
            'subject' => [
                'type' => $subject_type,
                'id'   => $subject_id,
            ],
        ];
        try {
            return Runs::start( NoticeRuns::run_of( $delivery, $channel_id, $trigger, $delivery['customer_id'] ?? null ) );
        } catch ( \Throwable $ex ) {
            // A claim with no run would keep the reminder from ever going out.
            RunClaims::release( $claim_key );
            throw $ex;
        }
    }

    /**
     * A notice or reminder channel by id.
     *
     * @param string $channel_id
     */
    public static function channel( string $channel_id ): ?array {
        $channels = apply_filters( 'bookster_notice_channels', [] ) + apply_filters( 'bookster_reminder_channels', [] );
        return $channels[ $channel_id ] ?? null;
    }

    /**
     * Whether this version's tables, the run tables among them, are in place. An auto-update creates them
     * only on the next admin or WP-CLI request; front-end bookings before that still get their notices.
     */
    public static function runs_ready(): bool {
        return version_compare( (string) get_option( ActDeact::CORE_DB_VERSION, '0.0.0' ), self::RUNS_SINCE, '>=' );
    }

    /**
     * What a channel's `deliver` renders from, read now: the delivery's first booking, its current
     * appointment, the scope of several bookings, and the agents an agent delivery is for.
     *
     * @param array $delivery See the class doc.
     * @return array{0: AppointmentModel, 1: BookingModel, 2: NoticeScope|null, 3: int[]|null, 4: array} The last
     *         is item values beyond the bookings', by item id, such as the refund's.
     * @throws \Bookster\Features\Errors\NotFoundException When the booking, its appointment or the refund is gone.
     */
    public function context_of( array $delivery ): array {
        $is_agent = SystemNotices::RECIPIENT_AGENT === $delivery['recipient'];
        $booking  = $this->bookings_service->get_booking( (int) $delivery['booking_ids'][0] );
        $appt     = $this->appointments_service->find_by_id_with_info( (int) $booking->appointment_id );
        $scope    = $this->scope_of( $delivery['booking_ids'], $delivery['order_id'] ?? null, ! $is_agent );
        return [ $appt, $booking, $scope, $is_agent ? $delivery['recipient_ids'] : null, self::values_of_data( (array) ( $delivery['data'] ?? [] ) ) ];
    }

    /**
     * @param array $data A delivery's `data`.
     * @return array Item values by item id.
     * @throws \Bookster\Features\Errors\NotFoundException When the record is gone.
     */
    public static function values_of_data( array $data ): array {
        $values = [];
        if ( isset( $data['refund_id'] ) ) {
            $refund = TransactionModel::find( (int) $data['refund_id'] );
            if ( ! $refund ) {
                throw new \Bookster\Features\Errors\NotFoundException( 'Refund Not Found', ObjectTypeEnum::TRANSACTION, (int) $data['refund_id'] );
            }
            $values['refund'] = RefundItem::values_of( $refund );
        }
        /**
         * Item values an add-on notice reads from its delivery's `data` (the root keys its rule names), such
         * as a package purchase. Throw NotFoundException when the record is gone: the run is skipped.
         *
         * @param array $values Item values by item id.
         * @param array $data
         */
        return (array) apply_filters( 'bookster_notice_data_values', $values, $data );
    }

    /**
     * Task queues of this request a notice waits for, such as Google's sync that creates the Meet link
     * the email shows (`bookster_await_for_tasks`, as notice email tasks waited before 3.5).
     *
     * @return string[] Queue option names; each is deleted once its tasks ran.
     */
    private function awaited_queues(): array {
        $tasks = AsyncTaskService::get_instance();
        $queue = $tasks->get_current_request_dispatch_queue();
        $await = [];
        foreach ( (array) apply_filters( 'bookster_await_for_tasks', [], SendApptNoticeEmailsTask::TASK_NAME ) as $task_name ) {
            if ( isset( $queue[ $task_name ] ) ) {
                $await[] = $tasks->get_queue_option_name( $task_name, $tasks->get_current_request_queue_id() );
            }
        }
        return $await;
    }

    /**
     * Channels from an add-on built before 3.5: only `send`, so their notices go out with no record or retry.
     *
     * @return string[] Channel id => name.
     */
    public function outdated_channels(): array {
        $outdated = [];
        foreach ( apply_filters( 'bookster_notice_channels', [] ) as $channel_id => $channel ) {
            if ( ! isset( $channel['deliver'] ) && isset( $channel['send'] ) ) {
                $outdated[ $channel_id ] = (string) ( $channel['editor']['label'] ?? strtoupper( (string) $channel_id ) );
            }
        }
        // A reminder add-on built before 3.5 keeps its own scan, with no claims.
        if ( defined( 'BOOKSTER_REMINDER_VERSION' ) && ! class_exists( '\Bookster_Reminder\Engine\ReminderChannels' ) ) {
            $outdated['reminders'] = __( 'reminder', 'bookster' );
        }
        return $outdated;
    }

    public function render_outdated_channels() {
        if ( ! current_user_can( Caps::MANAGE_SHOP_SETTINGS_CAP ) ) {
            return;
        }
        $outdated = $this->outdated_channels();
        if ( empty( $outdated ) ) {
            return;
        }
        $message = sprintf(
            /* translators: %s: notice channels, such as SMS */
            __( 'Bookster: your %s notices are sent by an older addon, with no record of what was sent and no retry. Update your Bookster addons.', 'bookster' ),
            implode( ', ', $outdated )
        );
        printf( '<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>', esc_html( $message ), esc_url( admin_url( 'plugins.php' ) ), esc_html__( 'Plugins', 'bookster' ) );
    }

    /**
     * @param array $handlers
     */
    public function register_run_handler( $handlers ) {
        $handlers[ NoticeRuns::WORKFLOW_PREFIX . '*' ] = NoticeRunHandler::class;
        return $handlers;
    }

    /**
     * The scope of a notice about several bookings; null for one booking, which renders as it always has.
     *
     * @param int[]    $booking_ids
     * @param int|null $order_id
     * @param bool     $with_order_total False for agents, who see only their own bookings.
     */
    public function scope_of( array $booking_ids, ?int $order_id, bool $with_order_total ): ?NoticeScope {
        if ( count( $booking_ids ) < 2 ) {
            return null;
        }
        [ $bookings, $appointments ] = $this->bookings_of( $booking_ids );
        if ( count( $bookings ) < 2 ) {
            return null;
        }

        $starts = array_map(
            function ( BookingModel $booking ) use ( $appointments ) {
                return $appointments[ (int) $booking->appointment_id ]->datetime_start;
            },
            $bookings
        );
        $first  = $appointments[ (int) $bookings[0]->appointment_id ];
        $dates  = BookingDates::dates_of( $starts, $first->is_all_day() );
        $order  = null !== $order_id && $with_order_total ? OrdersService::get_instance()->get_details( $order_id ) : null;

        return new NoticeScope( $bookings, $appointments, $dates, $order, $order_id, $this->label_of( $dates['kind'], $order_id ), $this->visit_of( $order_id, $bookings, $appointments ) );
    }

    /**
     * A timed order of a kind attended as one visit (a bundle): its first appointment still on, ending when
     * the last one still on ends, so the notice reads one time span. Null otherwise: a series lists its
     * dates, a stay its days.
     *
     * @param int|null           $order_id
     * @param BookingModel[]     $bookings     Earliest first.
     * @param AppointmentModel[] $appointments By id.
     */
    private function visit_of( ?int $order_id, array $bookings, array $appointments ): ?AppointmentModel {
        if ( null === $order_id ) {
            return null;
        }
        $on    = array_values( array_filter( $bookings, fn( BookingModel $booking ) => BookStatusEnum::CANCELED !== $booking->book_status ) );
        $appts = array_map( fn( BookingModel $booking ) => $appointments[ (int) $booking->appointment_id ], empty( $on ) ? $bookings : $on );
        if ( $appts[0]->is_all_day() ) {
            return null;
        }
        $order = OrderModel::find( $order_id );
        if ( ! $order || ! in_array( (string) $order->kind, OrderKinds::grouped(), true ) ) {
            return null;
        }
        $last = $appts[0];
        foreach ( $appts as $appt ) {
            if ( $appt->datetime_end > $last->datetime_end ) {
                $last = $appt;
            }
        }
        $visit               = clone $appts[0];
        $visit->datetime_end = $last->datetime_end;
        $visit->abs_min_end  = $last->abs_min_end;
        return $visit;
    }

    /**
     * What the customer bought, in their words. Add-ons that create orders name their own kinds.
     *
     * @param string   $kind     BookingDates kind.
     * @param int|null $order_id
     */
    private function label_of( string $kind, ?int $order_id ): string {
        $label = BookingDates::STAY === $kind ? __( 'Your stay', 'bookster' ) : __( 'Your bookings', 'bookster' );
        return (string) apply_filters( 'bookster_order_label', $label, $kind, $order_id );
    }

    /**
     * Bookings with their appointments, earliest first. Bookings deleted since the trigger are left out.
     *
     * @param int[] $booking_ids
     * @return array{0: BookingModel[], 1: AppointmentModel[]}
     */
    public function bookings_of( array $booking_ids ): array {
        if ( ! $this->in_trigger ) {
            return $this->load( $booking_ids );
        }
        $key = implode( ',', $booking_ids );
        if ( ! isset( $this->loaded[ $key ] ) ) {
            $this->loaded[ $key ] = $this->load( $booking_ids );
        }
        return $this->loaded[ $key ];
    }

    /**
     * @param int[] $booking_ids
     * @return array{0: BookingModel[], 1: AppointmentModel[]}
     */
    private function load( array $booking_ids ): array {
        $bookings = [];
        foreach ( $booking_ids as $booking_id ) {
            try {
                $bookings[] = $this->bookings_service->get_booking( (int) $booking_id );
            } catch ( \Bookster\Features\Errors\NotFoundException $ex ) {
                continue;
            }
        }
        if ( empty( $bookings ) ) {
            return [ [], [] ];
        }

        $appointments = [];
        $ids          = array_values( array_unique( array_map( fn( $b ) => (int) $b->appointment_id, $bookings ) ) );
        foreach ( $this->appointments_service->find_by_ids_with_info( $ids ) as $appointment ) {
            $appointments[ (int) $appointment->appointment_id ] = $appointment;
        }
        $bookings = array_values(
            array_filter(
                $bookings,
                function ( BookingModel $booking ) use ( $appointments ) {
                    return isset( $appointments[ (int) $booking->appointment_id ] );
                }
            )
        );
        usort(
            $bookings,
            function ( BookingModel $a, BookingModel $b ) use ( $appointments ) {
                return [ $appointments[ (int) $a->appointment_id ]->datetime_start, (int) $a->booking_id ]
                    <=> [ $appointments[ (int) $b->appointment_id ]->datetime_start, (int) $b->booking_id ];
            }
        );
        return [ $bookings, $appointments ];
    }
}
