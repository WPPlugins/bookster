<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Logger;
use Bookster\Features\Email\DTOs\TemplateOptions;
use Bookster\Features\Email\DTOs\GeneralOptions;
use Bookster\Features\Email\EmailLoader\ApptNoticeEmailLoader;
use Bookster\Features\Notice\NoticeScope;
use Bookster\Features\Notice\NoticeSample;
use Bookster\Features\Notice\SystemNotices;
use Bookster\Features\Notice\NoticeCatalog;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;

/**
 * Sending Email Service
 *
 * @method static EmailService get_instance()
 */
class EmailService extends BaseService {
    use SingletonTrait;

    /** @var AppointmentsService */
    private $appointments_service;
    /** @var SettingsService */
    private $settings_service;

    protected function __construct() {
        $this->appointments_service = AppointmentsService::get_instance();
        $this->settings_service     = SettingsService::get_instance();
    }

    public function send_mail( $to, $subject, $message, $headers = [] ) {
        try {
            if ( empty( $headers ) ) {
                $headers[] = 'Content-Type: text/html; charset=UTF-8';
            }
            $status = wp_mail( $to, $subject, $message, $headers );
            return $status;
        } catch ( \Throwable $ex ) {
            Logger::log_error( $ex );
            return false;
        }
    }

    /**
     * @param EmailLoader $mail_loader
     * @return bool
     */
    public function send_mail_loader( $mail_loader ) {
        return $this->send_mail(
            $mail_loader->get_recipients(),
            $mail_loader->get_subject(),
            $mail_loader->get_message(),
            $mail_loader->get_headers()
        );
    }

    /**
     * The loader every notice email goes through: real sends, and the Notifications page's preview and
     * Send test.
     *
     * @param AppointmentModel $appt
     * @param BookingModel     $booking
     * @param string           $notice_event     Notice id.
     * @param array|null       $template_options subject, heading, message.
     * @param string[]         $recipients
     * @param string[]         $copy_recipients
     * @param NoticeScope|null $scope            Several bookings; null for one.
     * @param array            $values           Item values beyond the bookings', such as a refund's.
     */
    public function notice_loader( $appt, $booking, string $notice_event, $template_options, array $recipients, array $copy_recipients = [], $scope = null, array $values = [] ): ApptNoticeEmailLoader {
        $email_settings = $this->settings_service->get_manager_data()['emailSettings'];
        return new ApptNoticeEmailLoader(
            $appt,
            $booking,
            GeneralOptions::from_json( $email_settings['general_options'] ),
            TemplateOptions::from_json( $template_options, $notice_event ),
            $recipients,
            $copy_recipients,
            [],
            $scope,
            $values
        );
    }

    /**
     * A notice's email to its recipients: the manager (with cc), the booking's customer, or the
     * appointment's agents.
     *
     * @param AppointmentModel $appt
     * @param BookingModel     $booking
     * @param string           $notice_event
     * @param NoticeScope|null $scope        Several bookings; null for one.
     * @param int[]|null       $agent_ids    Only these agents of the appointment; null for all.
     * @param array            $values       Item values beyond the bookings', such as a refund's.
     * @return ApptNoticeEmailLoader|null Null when it has no address or is not an email notice.
     */
    public function appt_notice_loader( $appt, $booking, string $notice_event, $scope = null, $agent_ids = null, array $values = [] ): ?ApptNoticeEmailLoader {
        $email_settings = $this->settings_service->get_manager_data()['emailSettings'];
        $copies         = [];
        switch ( NoticeCatalog::recipient_of( $notice_event ) ) {
            case SystemNotices::RECIPIENT_MANAGER:
                $recipients = [ $email_settings['manager_email']['recipient'] ];
                $copies     = $email_settings['manager_email']['cc_emails'];
                break;
            case SystemNotices::RECIPIENT_CUSTOMER:
                $recipients = [ $booking->contact_or_customer()['email'] ?? '' ];
                break;
            case SystemNotices::RECIPIENT_AGENT:
                $recipients = [];
                foreach ( $appt->agents as $agent ) {
                    if ( null === $agent_ids || in_array( (int) $agent->agent_id, $agent_ids, true ) ) {
                        $recipients[] = $agent->email;
                    }
                }
                break;
            default:
                return null;
        }
        $recipients = array_values( array_filter( $recipients ) );
        if ( empty( $recipients ) && empty( $copies ) ) {
            return null;
        }
        return $this->notice_loader( $appt, $booking, $notice_event, $email_settings['notifications'][ $notice_event ], $recipients, $copies, $scope, $values );
    }

    /**
     * @param AppointmentModel $appt
     * @param BookingModel     $booking
     * @param string           $notice_event
     * @param NoticeScope|null $scope        Several bookings; null for one.
     */
    public function send_appt_notice_manager( $appt, $booking, $notice_event, $scope = null ) {
        return $this->send_appt_notice( $appt, $booking, $notice_event, $scope );
    }

    /**
     * @param AppointmentModel $appt
     * @param BookingModel     $booking
     * @param string           $notice_event
     * @param NoticeScope|null $scope        Several bookings; null for one.
     */
    public function send_appt_notice_customer( $appt, $booking, $notice_event, $scope = null ) {
        return $this->send_appt_notice( $appt, $booking, $notice_event, $scope );
    }

    /**
     * @param AppointmentModel $appt
     * @param BookingModel     $booking
     * @param string           $notice_event
     * @param NoticeScope|null $scope        Several bookings; null for one.
     * @param int[]|null       $agent_ids    Only these agents of the appointment; null for all.
     */
    public function send_appt_notice_agent( $appt, $booking, $notice_event, $scope = null, $agent_ids = null ) {
        return $this->send_appt_notice( $appt, $booking, $notice_event, $scope, $agent_ids );
    }

    /**
     * @param AppointmentModel $appt
     * @param BookingModel     $booking
     * @param string           $notice_event
     * @param NoticeScope|null $scope
     * @param int[]|null       $agent_ids
     * @return bool False also when there was nobody to send to.
     */
    public function send_appt_notice( $appt, $booking, $notice_event, $scope = null, $agent_ids = null ) {
        $loader = $this->appt_notice_loader( $appt, $booking, $notice_event, $scope, $agent_ids );
        return null !== $loader && $this->send_mail_loader( $loader );
    }

    /**
     * Send Preview Email
     *
     * @param string $recipient
     * @param array  $template_options
     * @param array  $general_options
     */
    public function send_preview_email( $recipient, $template_options, $general_options = null ) {
        $email_settings = $this->settings_service->get_manager_data()['emailSettings'];
        if ( null === $general_options ) {
            $general_options = $email_settings['general_options'];
        }

        $sample      = new NoticeSample( false );
        $mail_loader = new ApptNoticeEmailLoader(
            $sample->appointment,
            $sample->booking,
            GeneralOptions::from_json( $general_options ),
            TemplateOptions::from_json( $template_options ),
            [ $recipient ]
        );

        return $this->send_mail_loader( $mail_loader );
    }
}
