<?php
namespace Bookster\Engine\Intergration;

use Bookster\Engine\Tasks\SendApptEmailsTask;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\SettingsService;
use Bookster\Models\AppointmentModel;

/**
 * Bookster Notification Hooks
 */
class EmailNotification {
    use SingletonTrait;

    /** @var SettingsService */
    private $settings_service;

    /** Hooks Initialization */
    protected function __construct() {
        $this->settings_service = SettingsService::get_instance();

        add_action( 'bookster_after_new_booking', [ $this, 'send_new_booking_email' ], 10, 3 );
    }

    /**
     * Send New Booking Email
     *
     * @param AppointmentModel      $appt
     * @param TransactionModel|null $transaction
     * @param CustomerModel         $customer
     */
    public function send_new_booking_email( $appt, $transaction, $customer ) {
        $notice_settings             = $this->settings_service->get_manager_data()['noticeSettings'];
        $new_booking_notice_settings = array_filter(
            $notice_settings['notice_templates_email']['apptnew'],
            function( $item ) {
                return $item['send'];
            }
        );

        if ( empty( $new_booking_notice_settings ) ) {
            return;
        }

        foreach ( $new_booking_notice_settings as $notice_setting ) {
            if ( ! $notice_setting['send'] ) {
                continue;
            }

            if ( 'customer' === $notice_setting['to'] ) {
                SendApptEmailsTask::get_instance()->dispatch_email(
                    $appt->appointment_id,
                    'new_appt_to_customer',
                    [ $customer->email ],
                    $notice_setting['subject']
                );

            } elseif ( 'agent' === $notice_setting['to'] ) {
                SendApptEmailsTask::get_instance()->dispatch_email(
                    $appt->appointment_id,
                    'new_appt_to_agent',
                    [ $appt->agents[0]->email ],
                    $notice_setting['subject']
                );
            }
        }//end foreach
    }
}
