<?php
namespace Bookster\Features\Notice;

use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Runs\RunContext;
use Bookster\Features\Runs\RunHandler;
use Bookster\Features\Runs\RunOutcome;
use Bookster\Features\Runs\RunStore;
use Bookster\Features\Runs\StepStatus;
use Bookster\Features\Runs\StepUnknown;
use Bookster\Models\BookingModel;
use Bookster\Services\NoticeService;

/**
 * Sends one notice run (`system:*`) through its channel's `deliver`. A refused send is tried again by the
 * runner; a send whose process stopped mid-way is never tried again, as it may have gone out.
 */
class NoticeRunHandler implements RunHandler {

    /** Seconds between checks of a task queue the notice waits for, and the longest wait. */
    private const AWAIT_STEP = 30;
    private const AWAIT_MAX  = 10 * MINUTE_IN_SECONDS;

    public function handle( RunContext $run ): RunOutcome {
        $run_id = (int) $run->run->run_id;
        if ( self::stopped_mid_send( $run_id ) ) {
            return RunOutcome::fail( NoticeRuns::UNKNOWN_ERROR );
        }

        $scope = (array) $run->scope();
        if ( self::awaits( $scope, (string) $run->run->created_at ) ) {
            return RunOutcome::wait( gmdate( 'Y-m-d H:i:s', time() + self::AWAIT_STEP ) );
        }
        $channel = NoticeService::channel( (string) ( $scope['channel'] ?? '' ) );
        if ( ! isset( $channel['deliver'] ) ) {
            return RunOutcome::skip( 'Its channel is no longer registered: ' . ( $scope['channel'] ?? '' ) );
        }

        $notice = (string) ( $scope['delivery']['notice'] ?? '' );
        // A resend from Notifications › Sent (a run with a parent) goes out though the notice was switched off since.
        $rule = SystemNotices::rule_of( $notice );
        if ( null === $run->run->parent_run_id && null !== $rule && isset( $channel['enabled'] ) && ! in_array( $notice, (array) call_user_func( $channel['enabled'] ), true ) ) {
            return RunOutcome::skip( 'The notice was switched off: ' . $notice );
        }
        // Channels render the booking as it is now, so a retry or resend after the booking changed would
        // tell the customer the wrong thing. A first try still goes: a booking approved seconds after it was
        // made still gets its "received" email. Reminders check this in their own deliver.
        $status = $rule['status'] ?? null;
        $again  = null !== $run->run->parent_run_id || RunStore::last_try( $run_id, NoticeRuns::SEND_STEP, 0 );
        if ( null !== $status && $again && self::status_changed( (array) ( $scope['delivery']['booking_ids'] ?? [] ), $status ) ) {
            return RunOutcome::skip( 'The booking is no longer ' . $status );
        }

        return CustomerLocale::during( (array) $scope['delivery'], fn() => self::deliver( $run, $channel, $scope ) );
    }

    /**
     * Renders the message now and sends it.
     *
     * @param RunContext $run
     * @param array      $channel NoticeService channel, with `deliver`.
     * @param array      $scope   The run's scope.
     */
    private static function deliver( RunContext $run, array $channel, array $scope ): RunOutcome {
        try {
            $message = call_user_func( $channel['deliver'], $scope['delivery'], $scope['trigger'] );
        } catch ( NotFoundException $ex ) {
            return RunOutcome::skip( $ex->getMessage() );
        }
        if ( $message->is_skipped() ) {
            return RunOutcome::skip( (string) $message->skip_reason );
        }

        try {
            $run->step(
                NoticeRuns::SEND_STEP,
                function () use ( $message ) {
                    $message->send();
                    return [ 'result' => NoticeRuns::SENT ];
                },
                [
                    'recipient' => $message->recipient,
                    'input'     => [ 'to' => $message->recipients ],
                    'once'      => true,
                ]
            );
        } catch ( StepUnknown $ex ) {
            return RunOutcome::fail( NoticeRuns::UNKNOWN_ERROR );
        }
        return RunOutcome::done();
    }

    /**
     * Whether a task queue the notice waits for still has work, up to AWAIT_MAX after the run was made.
     *
     * @param array  $scope
     * @param string $created_at UTC.
     */
    private static function awaits( array $scope, string $created_at ): bool {
        if ( empty( $scope['await'] ) || time() > strtotime( $created_at . ' UTC' ) + self::AWAIT_MAX ) {
            return false;
        }
        foreach ( (array) $scope['await'] as $option ) {
            if ( false !== get_option( (string) $option ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether none of the delivery's bookings still has the status its notice is about. Bookings that are
     * gone are left to `deliver`, which skips with its own reason.
     *
     * @param int[]  $booking_ids
     * @param string $status BookStatusEnum value.
     */
    private static function status_changed( array $booking_ids, string $status ): bool {
        global $wpdb;
        $ids = array_filter( array_map( 'intval', $booking_ids ) );
        if ( ! $ids ) {
            return false;
        }
        $table = BookingModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $statuses = $wpdb->get_col( $wpdb->prepare( "SELECT book_status FROM $table WHERE booking_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', ...$ids ) );
        return $statuses && ! in_array( $status, $statuses, true );
    }

    /**
     * Checked before `deliver`, so a booking deleted after a cut-off send still shows as unknown.
     *
     * @param int $run_id
     */
    private static function stopped_mid_send( int $run_id ): bool {
        $last = RunStore::last_try( $run_id, NoticeRuns::SEND_STEP, 0 );
        return $last && StepStatus::FAILED === $last->status && RunStore::STOPPED_ERROR === $last->error;
    }
}
