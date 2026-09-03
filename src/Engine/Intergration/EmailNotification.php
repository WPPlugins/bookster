<?php
namespace Bookster\Engine\Intergration;

use Bookster\Engine\Tasks\SendApptNoticeEmailsTask;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\SettingsService;
use Bookster\Services\BookingEventService;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Features\Enums\BookStatusEnum;

/**
 * Bookster Notification Hooks
 */
class EmailNotification {
    use SingletonTrait;

    /** @var SettingsService */
    private $settings_service;
    /** @var BookingEventService */
    private $booking_event_service;

    /** Hooks Initialization */
    protected function __construct() {
        $this->settings_service      = SettingsService::get_instance();
        $this->booking_event_service = BookingEventService::get_instance();

        add_action( 'bookster_booking_created', [ $this, 'send_email_booking_created' ], 10, 3 );
        add_action( 'bookster_booking_updated', [ $this, 'send_email_booking_updated' ], 10, 4 );
    }

    /**
     * @param BookingModel     $booking
     * @param AppointmentModel $appointment New appointment with bookings loaded.
     * @param array            $context     Event context.
     */
    public function send_email_booking_created( $booking, $appointment, $context ) {
        $trigger_by = $context['trigger_by'];
        if ( ! $this->booking_event_service->is_trigger_by_bookster_user( $trigger_by ) ) {
            return;
        }

        $book_status         = $booking->book_status;
        $is_customer_booking = $this->booking_event_service->is_trigger_by_customer( $trigger_by );

        $notifications = $this->settings_service->get_manager_data()['emailSettings']['notifications'];
        $send_task     = SendApptNoticeEmailsTask::get_instance();

        if ( $notifications['new_booking_manager']['enabled'] === true && $is_customer_booking === true ) {
            $send_task->dispatch_email(
                $appointment->appointment_id,
                $booking->booking_id,
                'new_booking_manager',
            );
        }

        if ( $notifications['new_pending_booking_customer']['enabled'] === true && BookStatusEnum::PENDING === $book_status ) {
            $send_task->dispatch_email(
                $appointment->appointment_id,
                $booking->booking_id,
                'new_pending_booking_customer',
            );
        }

        if ( $notifications['approved_appt_customer']['enabled'] === true && BookStatusEnum::APPROVED === $book_status ) {
            $send_task->dispatch_email(
                $appointment->appointment_id,
                $booking->booking_id,
                'approved_appt_customer',
            );
        }

        if ( $notifications['approved_appt_agent']['enabled'] === true && BookStatusEnum::APPROVED === $book_status ) {
            $send_task->dispatch_email(
                $appointment->appointment_id,
                $booking->booking_id,
                'approved_appt_agent',
            );
        }
    }

    /**
     * @param BookingModel     $booking
     * @param BookingModel     $old_booking
     * @param AppointmentModel $appointment New appointment with bookings loaded.
     * @param array            $context     Event context.
     */
    public function send_email_booking_updated( $booking, $old_booking, $appointment, $context ) {
        $trigger_by = $context['trigger_by'];
        if ( ! $this->booking_event_service->is_trigger_by_bookster_user( $trigger_by ) ) {
            return;
        }

        $book_status     = $booking->book_status;
        $old_book_status = $old_booking->book_status;
        if ( $book_status === $old_book_status ) {
            return;
        }

        $notifications = $this->settings_service->get_manager_data()['emailSettings']['notifications'];
        $send_task     = SendApptNoticeEmailsTask::get_instance();

        if ( BookStatusEnum::APPROVED === $book_status && $notifications['approved_appt_customer']['enabled'] === true ) {
            $send_task->dispatch_email(
                $appointment->appointment_id,
                $booking->booking_id,
                'approved_appt_customer'
            );
        }

        if ( BookStatusEnum::APPROVED === $book_status && $notifications['approved_appt_agent']['enabled'] === true ) {
            $send_task->dispatch_email(
                $appointment->appointment_id,
                $booking->booking_id,
                'approved_appt_agent'
            );
        }

        if ( BookStatusEnum::CANCELED === $book_status && $notifications['canceled_appt_customer']['enabled'] === true ) {
            $send_task->dispatch_email(
                $appointment->appointment_id,
                $booking->booking_id,
                'canceled_appt_customer'
            );
        }

        if ( BookStatusEnum::CANCELED === $book_status && $notifications['canceled_appt_agent']['enabled'] === true ) {
            $send_task->dispatch_email(
                $appointment->appointment_id,
                $booking->booking_id,
                'canceled_appt_agent'
            );
        }
    }
}
