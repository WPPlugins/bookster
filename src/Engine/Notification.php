<?php
namespace Bookster\Engine;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\AgentsService;
use Bookster\Services\CustomersService;
use Bookster\Services\EmailsService;
use Bookster\Services\SettingsService;
use Bookster\Services\PaymentService;

/**
 * Bookster Notification Hooks
 */
class Notification {
    use SingletonTrait;

    /** @var AgentsService */
    private $agents_service;
    /** @var CustomersService */
    private $customers_service;
    /** @var EmailsService */
    private $emails_service;
    /** @var SettingsService */
    private $settings_service;
    /** @var PaymentService */
    private $payment_service;

    /** Hooks Initialization */
    protected function __construct() {
        $this->agents_service    = AgentsService::get_instance();
        $this->customers_service = CustomersService::get_instance();
        $this->emails_service    = EmailsService::get_instance();
        $this->settings_service  = SettingsService::get_instance();
        $this->payment_service   = PaymentService::get_instance();

        add_action( 'bookster_new_booking_event', [ $this, 'send_new_booking_email' ], 10, 4 );
    }

    public function send_new_booking_email( $appt, $transaction, $customer, $booking_details ) {
        $notice_settings = $this->settings_service->get_manager_data()['noticeSettings'];
        $apptnews        = array_filter(
            $notice_settings['notice_templates_email']['apptnew'],
            function( $item ) {
                return $item['send'];
            }
        );

        if ( empty( $apptnews ) ) {
            return;
        }

        $booking_details_template = self::get_booking_details_template( $booking_details );
        $notice_appt_detail       = $notice_settings['notice_templates_part']['appt_detail'];
        $notice_footer            = $notice_settings['notice_templates_part']['footer'];
        $template_replacements    = [
            '{appointment_detail}' => $notice_appt_detail,
            '{footer}'             => $notice_footer,
        ];

        $variable_replacements = [
            '{appointment_id}'     => $appt->appointment_id,
            '{customer_firstname}' => $customer->first_name,
            '{customer_lastname}'  => $customer->last_name,
            '{agent_firstname}'    => $appt->agents[0]->first_name,
            '{agent_lastname}'     => $appt->agents[0]->last_name,
            '{total_amount}'       => $this->payment_service->format_price( $appt->total_amount ),
            '{service_name}'       => $appt->service->name,
            '{book_time}'          => $appt->datetime_start,
            '{booking_details}'    => $booking_details_template,
        ];

        foreach ( $apptnews as $apptnew ) {
            $recipient = 'customer' === $apptnew['content'] ? $customer->email : $appt->agents[0]->email;
            $message   = strtr( $apptnew['content'], $template_replacements );
            $message   = strtr( $message, $variable_replacements );

            $this->emails_service->send_mail( $recipient, $apptnew['subject'], $message );
        }
    }

    public function send_canceled_booking_email_customer( $appt ) {
        $subject = __( 'Booking ', 'bookster' ) . '#' . $appt->appointment_id . __( ' has been canceled', 'bookster' );
        $to      = $appt->customers[0]->email;
        $message = $this->emails_service->get_template( 'canceled-booking-customer', $appt );
        $message = apply_filters( 'bookster_get_canceled_booking_email_content_customer', $message, $appt );

        $status = $this->emails_service->send_mail( $to, $subject, $message );
        return $status;
    }

    public function get_booking_details_template( $booking_details ) {
        $booking_details_template = $this->emails_service->load_template(
            'parts/booking-details',
            [
                'booking_details' => $booking_details,
                'format_price'    => function( string $price ) {
                    return $this->payment_service->format_price( $price );
                },
            ]
        );

        return $booking_details_template;
    }
}