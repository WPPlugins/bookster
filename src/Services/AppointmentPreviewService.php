<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Constants\DataKey;

/**
 * Allow Guest to preview Appointment
 *
 * @method static AppointmentPreviewService get_instance()
 */
class AppointmentPreviewService extends BaseService {
    use SingletonTrait;

    /** @var SettingsService */
    protected $settings_service;
    /** @var BookingMetasService */
    protected $booking_metas_service;
    /** @var AppointmentsService */
    protected $appointments_service;

    protected function __construct() {
        $this->settings_service      = SettingsService::get_instance();
        $this->booking_metas_service = BookingMetasService::get_instance();
        $this->appointments_service  = AppointmentsService::get_instance();
    }

    /**
     * @param int    $appointment_id
     * @param int    $customer_id
     * @param string $preview_code
     * @return AppointmentModel|false
     */
    public function get_preview_appt_booking( $appointment_id, $customer_id, $preview_code ) {
        try {
            $preview_code_meta = $this->booking_metas_service->get_by_meta_key( $appointment_id, $customer_id, DataKey::BOOKING_META_PREVIEW_CODE );
            if ( null === $preview_code_meta || ! is_string( $preview_code ) || ! hash_equals( (string) $preview_code_meta->meta_value, $preview_code ) ) {
                return false;
            }

            $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        } catch ( \Exception $e ) {
            // Fail validation
            return false;
        }

        return $appointment;
    }

    /**
     * @param AppointmentModel $appointment
     * @param BookingModel     $booking
     * @return string
     */
    public function get_appt_url_for_customer( $appointment, $booking ) {
        $customer_dashboard_page_id = $this->settings_service->get_permissions_settings()['customer_dashboard_page_id'];
        if ( null === $customer_dashboard_page_id ) {
            return home_url();
        }

        $router_path = '#/appointments?apptId=' . $appointment->appointment_id;
        $appt_url    = get_permalink( $customer_dashboard_page_id ) . $router_path;
        if ( null !== $booking->customer->wp_user_id ) {
            return $appt_url;
        }

        $account_settings = $this->settings_service->get_permissions_settings()['account'];
        if ( true !== $account_settings['enable_guest_booking'] ) {
            return $appt_url;
        }

        $preview_code_meta = $this->booking_metas_service->get_by_meta_key( $appointment->appointment_id, $booking->customer_id, DataKey::BOOKING_META_PREVIEW_CODE );
        if ( null === $preview_code_meta ) {
            return $appt_url;
        }

        $preview_code         = $preview_code_meta->meta_value;
        $preview_query_params = [
            'apptId'      => $appointment->appointment_id,
            'customerId'  => $booking->customer_id,
            'previewCode' => $preview_code,
        ];

        $preview_url = add_query_arg( $preview_query_params, get_permalink( $customer_dashboard_page_id ) );
        return $preview_url . $router_path;
    }
}
