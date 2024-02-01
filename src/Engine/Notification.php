<?php
namespace Bookster\Engine;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\AgentsService;
use Bookster\Services\CustomersService;
use Bookster\Services\EmailsService;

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

    /** Hooks Initialization */
    protected function __construct() {
        $this->agents_service    = AgentsService::get_instance();
        $this->customers_service = CustomersService::get_instance();
        $this->emails_service    = EmailsService::get_instance();

        add_action( 'bookster_new_booking_event', [ $this, 'send_new_booking_email_customer' ], 10, 3 );
    }

    public function send_new_booking_email_customer( $appt, $transaction, $customer ) {
        $message = $this->emails_service->load_template(
            'new-booking-customer',
            [
                'appt'        => $appt,
                'transaction' => $transaction,
                'customer'    => $customer,
            ]
        );

        $subject = __( 'Your booking has been received', 'bookster' );
        $to      = $customer->email;
        $status  = $this->emails_service->send_mail( $to, $subject, $message );
        return $status;
    }

    public function send_new_booking_email_agent( $appt ) {
        $subject = __( 'New Booking', 'bookster' );
        $to      = $appt->agents[0]->email;
        $message = $this->emails_service->get_template( 'new-booking-agent' );
        $message = apply_filters( 'bookster_get_new_booking_email_content_agent', $message, $appt );

        $status = $this->emails_service->send_mail( $to, $subject, $message );
        return $status;
    }

    public function send_canceled_booking_email_customer( $appt ) {
        $subject = __( 'Booking ', 'bookster' ) . '#' . $appt->appointment_id . __( ' has been canceled', 'bookster' );
        $to      = $appt->customers[0]->email;
        $message = $this->emails_service->get_template( 'canceled-booking-customer', $appt );
        $message = apply_filters( 'bookster_get_canceled_booking_email_content_customer', $message, $appt );

        $status = $this->emails_service->send_mail( $to, $subject, $message );
        return $status;
    }
}
