<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Logger;
use Bookster\Features\Booking\Details;
use Bookster\Features\Email\DTOs\TemplateOptions;
use Bookster\Features\Email\DTOs\GeneralOptions;
use Bookster\Features\Email\EmailLoader\ApptNoticeEmailLoader;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BaseDataModel;
use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Enums\PaymentStatusEnum;

/**
 * Sending Email Service
 *
 * @method static EmailService get_instance()
 */
class EmailService extends BaseService {
    use SingletonTrait;

    /** @var AppointmentsService */
    private $appointments_service;
    /** @var AppointmentMetasService */
    private $appointment_metas_service;
    /** @var SettingsService */
    private $settings_service;
    /** @var PaymentService */
    private $payment_service;

    protected function __construct() {
        $this->appointments_service      = AppointmentsService::get_instance();
        $this->appointment_metas_service = AppointmentMetasService::get_instance();
        $this->settings_service          = SettingsService::get_instance();
        $this->payment_service           = PaymentService::get_instance();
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
     * Send Appointment Notice Email
     *
     * @param int    $appt_id
     * @param string $notice_event
     *
     * @return bool
     */
    public function send_appt_notice_email( $appt_id, $notice_event ) {
        $appt            = $this->appointments_service->find_by_id_with_info( $appt_id );
        $booking_details = $this->appointment_metas_service->get_booking_details( $appt );

        $email_settings    = $this->settings_service->get_manager_data()['emailSettings'];
        $manager_cc_emails = $email_settings['manager_email']['cc_emails'];

        $recipient       = $this->get_appt_notice_recipient( $appt, $notice_event );
        $copy_recipients = 'new_booking_manager' === $notice_event ? $manager_cc_emails : [];

        if ( null === $recipient ) {
            return false;
        }

        $mail_loader = new ApptNoticeEmailLoader(
            $appt,
            $booking_details,
            GeneralOptions::from_json( $email_settings['general_options'] ),
            TemplateOptions::from_json( $email_settings['notifications'][ $notice_event ], $notice_event ),
            $recipient,
            $copy_recipients
        );

        return $this->send_mail(
            $mail_loader->get_recipients(),
            $mail_loader->get_subject(),
            $mail_loader->get_message(),
            $mail_loader->get_headers()
        );
    }

    /**
     * Get Appointment Notice Recipient
     *
     * @param AppointmentModel $appt
     * @param string           $notice_event
     *
     * @return string|null
     */
    private function get_appt_notice_recipient( $appt, $notice_event ) {
        $email_settings = $this->settings_service->get_manager_data()['emailSettings'];
        $manager_email  = $email_settings['manager_email']['recipient'];
        $customer_email = $appt->customers[0]->email;
        $agent_email    = $appt->agents[0]->email;

        switch ( $notice_event ) {
            case 'new_booking_manager':
                return $manager_email;

            case 'new_pending_booking_customer':
            case 'approved_appt_customer':
            case 'manual_resend_appt_customer':
                return $customer_email;

            case 'approved_appt_agent':
            case 'canceled_appt_agent':
            case 'manual_resend_appt_agent':
                return $agent_email;

            default:
                return null;
        }//end switch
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

        $mail_loader = new ApptNoticeEmailLoader(
            $this->get_preview_appt(),
            $this->get_preview_booking_details(),
            GeneralOptions::from_json( $general_options ),
            TemplateOptions::from_json( $template_options ),
            $recipient
        );

        return $this->send_mail(
            $mail_loader->get_recipients(),
            $mail_loader->get_subject(),
            $mail_loader->get_message(),
            $mail_loader->get_headers()
        );
    }

    private function get_preview_appt() {
        $next_week = wp_date( 'Y-m-d', strtotime( '+7 days' ) );

        $appt = new AppointmentModel(
            [
                'appointment_id' => 12345,
                'book_status'    => BookStatusEnum::APPROVED,
                'datetime_start' => $next_week . ' 10:00:00',
                'datetime_end'   => $next_week . ' 10:30:00',

                'payment_status' => PaymentStatusEnum::COMPLETE,
                'total_amount'   => 189,
                'paid_amount'    => 189,

                'service'        => wp_json_encode(
                    [
                        'name' => 'Greatest Service Ever',
                    ]
                ),
                '_agents'        => wp_json_encode(
                    [
                        [
                            'agent_id'   => -1,
                            'first_name' => 'Emma',
                            'last_name'  => 'Harper',
                        ],
                    ]
                ),
                '_customers'     => wp_json_encode(
                    [
                        [
                            'customer_id' => -1,
                            'first_name'  => 'Grace',
                            'last_name'   => 'Stone',
                        ],
                    ]
                ),
            ]
        );
        $appt = BaseDataModel::cast_attributes( $appt );

        return $appt;
    }

    private function get_preview_booking_details() {
        return Details::from_json(
            [
                'booking'    => [
                    'items'    => [
                        [
                            'id'        => 'aaa-bbb-ccc-ddd',
                            'title'     => 'Greatest Service Ever',
                            'quantity'  => 1,
                            'unitPrice' => 199,
                            'amount'    => 199,
                        ],
                    ],
                    'subtotal' => 199,
                ],
                'adjustment' => [
                    'items'    => [
                        [
                            'id'      => 'aaa-ccc-bbb-ddd',
                            'title'   => 'Discount',
                            'formula' => [ 'fixed', -20 ],
                            'amount'  => -20,
                        ],
                    ],
                    'subtotal' => 179,
                ],
                'tax'        => [
                    'items' => [
                        [
                            'id'      => 'ddd-ccc-bbb-aaa',
                            'title'   => 'VAT',
                            'formula' => [ 'fixed', 10 ],
                            'amount'  => 10,
                        ],
                    ],
                    'total' => 189,
                ],
            ]
        );
    }
}
