<?php
namespace Bookster\Engine\Booking;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\PaymentService;
use Bookster\Services\ServicesService;
use Bookster\Services\BookingService;

/**
 * Bookster Core Booking Logic Hooks
 */
class BookingLogic {
    use SingletonTrait;

    /** @var ServicesService */
    private $services_service;
    /** @var PaymentService */
    private $payment_service;
    /** @var BookingService */
    private $booking_service;

    protected function __construct() {
        $this->payment_service  = PaymentService::get_instance();
        $this->services_service = ServicesService::get_instance();
        $this->booking_service  = BookingService::get_instance();

        add_filter( 'bookster_validate_booking_input', [ $this, 'validate_payment_gateway_enabled' ], 10, 1 );
    }

    public function validate_payment_gateway_enabled( $booking_input ) {
        $transaction_input = $booking_input['transactionInput'];
        $payment_gateway   = $transaction_input['payment_gateway'];

        if ( empty( $payment_gateway ) ) {
            throw new \Exception( 'Payment Gateway is Required' );
        }

        if ( ! $this->payment_service->is_payment_gateway_enabled( $payment_gateway ) ) {
            throw new \Exception( 'Payment Gateway is Not Enabled' );
        }

        return $booking_input;
    }
}
