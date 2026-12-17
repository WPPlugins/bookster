<?php
namespace Bookster\Features\Notice;

use Bookster\Features\Runs\ActorType;
use Bookster\Features\Runs\RunKind;
use Bookster\Features\Runs\RunStore;
use Bookster\Features\Runs\RunStatus;

/**
 * How a notice delivery is recorded as a run — no WP calls, no DB access.
 *
 * One run per delivery and channel, kind `notice`, keyed `system:<notice id>`. A delivery to several
 * agents with the same bookings stays one run, as it is one message to all of them. The run's scope holds
 * what the handler needs to send later: channel, delivery, trigger and whether it is a resend.
 *
 * What the owner sees (result_of()) comes from the run's status, so no column is added:
 * completed = sent · skipped = nothing to send, reason in `error` · failed = refused on every try, or
 * unknown when `error` is UNKNOWN_ERROR or the runner's stopped-process error.
 *
 * @parity none — server-only rule.
 */
class NoticeRuns {

    /** The handler name prefix: `system:<notice id>`. */
    public const WORKFLOW_PREFIX = 'system:';

    public const SENT    = 'sent';
    public const FAILED  = 'failed';
    public const SKIPPED = 'skipped';
    public const UNKNOWN = 'unknown';
    public const PENDING = 'pending';
    /** A resend left to the runner: notices are paused, or another process took it. */
    public const QUEUED = 'queued';

    /** The step that hands the message to the channel. */
    public const SEND_STEP = 'send';

    /** Starts the `error` of a run whose process stopped mid-send: it may or may not have gone out. */
    public const UNKNOWN_ERROR = 'unknown: the process stopped while sending';

    /** How long a reminder's claim outlives its anchor time; past it the reminder is skipped anyway. */
    public const CLAIM_DAYS = 7;

    /** How late an after-reminder (a follow-up) may still go out. */
    public const AFTER_GRACE = 86400;

    /**
     * @param string $notice A SystemNotices id, a resend id (`manual_resend_appt_customer`) or a reminder id.
     */
    public static function workflow_key( string $notice ): string {
        return self::WORKFLOW_PREFIX . $notice;
    }

    /**
     * The run's columns for one delivery on one channel.
     *
     * @param array    $delivery    NoticeService delivery: notice, recipient, recipient_ids, booking_ids,
     *                              appointment_id, order_id.
     * @param string   $channel     Channel id (`email`, `sms`).
     * @param array    $trigger     TriggerService root: trigger, order_id, booking_ids, trigger_by, subject, actor.
     * @param int|null $customer_id The bookings' customer.
     * @param bool     $resend      Sent by hand from the booking: the run shows as a resend.
     * @return array Columns for `Runs::start()`.
     */
    public static function run_of( array $delivery, string $channel, array $trigger, ?int $customer_id, bool $resend = false ): array {
        [ $actor_type, $actor_id ] = ActorType::of( $trigger['actor'] ?? [] );
        return [
            'kind'          => RunKind::NOTICE,
            'workflow_key'  => self::workflow_key( $delivery['notice'] ),
            'trigger_event' => (string) ( $trigger['trigger'] ?? '' ),
            'subject_type'  => $trigger['subject']['type'] ?? null,
            'subject_id'    => isset( $trigger['subject']['id'] ) ? (int) $trigger['subject']['id'] : null,
            'actor_type'    => $actor_type,
            'actor_id'      => $actor_id,
            'customer_id'   => $customer_id,
            'scope'         => [
                'channel'  => $channel,
                'delivery' => $delivery,
                'trigger'  => array_intersect_key( $trigger, array_flip( [ 'trigger', 'order_id', 'booking_ids', 'trigger_by', 'subject', 'actor' ] ) ),
                'resend'   => $resend,
            ],
        ];
    }

    /**
     * The once-only key of a notice delivery on one channel, such as a refund's notice by its row id.
     *
     * @param string $channel Channel id.
     * @param string $claim   SystemNotices delivery `claim`: notice id and value.
     */
    public static function delivery_claim_key( string $channel, string $claim ): string {
        $key = sprintf( 'notice:%s:%s', $channel, $claim );
        return preg_match( '/^[\x20-\x7E]{1,255}$/', $key ) ? $key : 'notice:' . md5( $key );
    }

    /**
     * The once-only key of a reminder on one channel. A moved booking has a new anchor time, so a new key.
     *
     * @param string $reminder_id  The reminder setting's id.
     * @param string $channel      Channel id.
     * @param string $subject_type `booking` or `order` for customer reminders, `appointment` for agent ones.
     * @param int    $subject_id
     * @param string $anchor_utc   The time the reminder counts from (start or end), or an order's claim time
     *                             (ReminderAnchor::claim_time_of()), UTC `Y-m-d H:i:s`.
     */
    public static function reminder_claim_key( string $reminder_id, string $channel, string $subject_type, int $subject_id, string $anchor_utc ): string {
        $prefix = sprintf( 'reminder:%s:%s:%d:%s:', $channel, $subject_type, $subject_id, gmdate( 'YmdHis', (int) strtotime( $anchor_utc . ' UTC' ) ) );
        // A long or non-ASCII reminder id is hashed, so the key stays within the claim column.
        return preg_match( '/^[\x20-\x7E]{1,255}$/', $prefix . $reminder_id ) ? $prefix . $reminder_id : $prefix . md5( $reminder_id );
    }

    /**
     * Whether a reminder found late is skipped rather than sent. A before-reminder still helps until the
     * time it points to; a follow-up goes out up to AFTER_GRACE after its due time.
     *
     * @param string $direction  before | after.
     * @param string $anchor_utc The time the reminder counts from, UTC.
     * @param string $due_utc    When it was due, UTC.
     * @param int    $now        Unix time.
     */
    public static function is_past( string $direction, string $anchor_utc, string $due_utc, int $now ): bool {
        if ( 'after' === $direction ) {
            return $now > strtotime( $due_utc . ' UTC' ) + self::AFTER_GRACE;
        }
        return $now >= strtotime( $anchor_utc . ' UTC' );
    }

    /**
     * What a notice run shows as.
     *
     * @param string      $status RunStatus.
     * @param string|null $error
     */
    public static function result_of( string $status, ?string $error ): string {
        switch ( $status ) {
            case RunStatus::COMPLETED:
                return self::SENT;
            case RunStatus::SKIPPED:
            case RunStatus::CANCELLED:
                return self::SKIPPED;
            case RunStatus::FAILED:
                // A run that failed because its process kept stopping may have stopped mid-send too.
                return 0 === strpos( (string) $error, self::UNKNOWN_ERROR ) || 0 === strpos( (string) $error, RunStore::STOPPED_ERROR ) ? self::UNKNOWN : self::FAILED;
            default:
                return self::PENDING;
        }
    }
}
