<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Logger;
use Bookster\Models\AppointmentModel;
use Bookster\Models\AgentModel;
use Bookster\Models\CustomerModel;

/**
 * Emails Service
 *
 * @method static EmailsService get_instance()
 */
class EmailsService extends BaseService {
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
            $headers = [ 'Content-Type: text/html; charset=UTF-8' ];
            $status  = wp_mail( $to, $subject, $message, $headers );
            return $status;
        } catch ( \Throwable $ex ) {
            Logger::log_error( $ex );
            return false;
        }
    }

    public function get_template( $template_name ) {
        ob_start();
        $_template_file = BOOKSTER_PLUGIN_PATH . 'templates/emails' . "/{$template_name}.php";
        include $_template_file;
        return ob_get_clean();
    }

    /**
     * Load template
     *
     * @param string $template_name
     * @param array  $params
     * @return string
     */
    public function load_template( $template_name, $params = [] ) {
        ob_start();
        $template_file = BOOKSTER_PLUGIN_PATH . 'templates/emails' . "/{$template_name}.php";
        $template_file = apply_filters( 'bookster_mail_template_file', $template_file, $template_name );
        $params        = apply_filters( 'bookster_mail_template_params', $params, $template_name );

        include $template_file;
        return ob_get_clean();
    }

    /**
     * Send Appointment Email
     *
     * @param int          $appt_id
     * @param string       $template_name
     * @param array|string $recipients
     * @param string       $subject
     *
     * @return bool Whether the email were sent successfully.
     */
    public function send_appt_email( $appt_id, $template_name, $recipients, $subject ) {
        $appt = $this->appointments_service->find_by_id_with_info( $appt_id );

        $template_content = $this->get_template_content( $template_name );
        if ( ! $template_content ) {
            return false;
        }

        $template_parts_map     = $this->get_template_parts_map();
        $template_variables_map = $this->get_template_variables_map( $appt, $appt->customers[0], $appt->agents[0] );

        $message = strtr( $template_content, $template_parts_map );
        $message = strtr( $message, $template_variables_map );

        $sent = $this->send_mail( $recipients, $subject, $message );
        return $sent;
    }

    /**
     * Get Template Content
     *
     * @param string $template_name
     * @return string|null
     */
    private function get_template_content( $template_name ) {
        switch ( $template_name ) {
            case 'new_appt_to_agent':
                $notice_settings             = $this->settings_service->get_manager_data()['noticeSettings'];
                $new_appt_templates          = $notice_settings['notice_templates_email']['apptnew'];
                $new_appt_to_agent_templates = array_filter(
                    $new_appt_templates,
                    function( $item ) {
                        return 'agent' === $item['to'];
                    }
                );

                return $new_appt_to_agent_templates[0]['content'];

            case 'new_appt_to_customer':
                $notice_settings                = $this->settings_service->get_manager_data()['noticeSettings'];
                $new_appt_templates             = $notice_settings['notice_templates_email']['apptnew'];
                $new_appt_to_customer_templates = array_filter(
                    $new_appt_templates,
                    function( $item ) {
                        return 'customer' === $item['to'];
                    }
                );

                return $new_appt_to_customer_templates[0]['content'];

            default:
                // No template found
                return null;
        }//end switch
    }

    public function get_template_parts_map() {
        $notice_settings    = $this->settings_service->get_manager_data()['noticeSettings'];
        $notice_appt_detail = $notice_settings['notice_templates_part']['appt_detail'];
        $notice_footer      = $notice_settings['notice_templates_part']['footer'];

        return [
            '{appointment_detail}' => $notice_appt_detail,
            '{footer}'             => $notice_footer,
        ];
    }

    /**
     * Template Variables Map
     *
     * @param AppointmentModel $appt
     * @param CustomerModel    $customer
     * @param AgentModel       $agent
     */
    public function get_template_variables_map( $appt, $customer, $agent ) {
        return [
            '{appointment_id}'     => $appt->appointment_id,

            '{customer_firstname}' => $customer->first_name,
            '{customer_lastname}'  => $customer->last_name,
            '{agent_firstname}'    => $agent->first_name,
            '{agent_lastname}'     => $agent->last_name,

            '{service_name}'       => $appt->service->name,
            '{book_time}'          => $appt->datetime_start,
            '{total_amount}'       => $this->payment_service->format_price( $appt->total_amount ),

            '{booking_details}'    => $this->get_booking_details_variable( $appt->appointment_id ),
        ];
    }

    private function get_booking_details_variable( int $appt_id ) {
        $booking_details = $this->appointment_metas_service->get_by_meta_key( $appt_id, 'bookingDetails' );

        return $this->load_template(
            'parts/booking-details',
            [
                'booking_details' => $booking_details,
                'format_price'    => function( string $price ) {
                    return $this->payment_service->format_price( $price );
                },
            ]
        );
    }
}
