<?php
namespace Bookster\Engine\Booking;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\BookingRequestService;
use Bookster\Services\PaymentService;
use Bookster\Services\ServicesService;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Enums\PaymentStatusEnum;

/**
 * Bookster Core Booking Logic Hooks
 */
class BookingLogic {
    use SingletonTrait;

    /** @var BookingRequestService */
    private $booking_request_service;
    /** @var ServicesService */
    private $services_service;
    /** @var PaymentService */
    private $payment_service;

    protected function __construct() {
        $this->booking_request_service = BookingRequestService::get_instance();
        $this->payment_service         = PaymentService::get_instance();
        $this->services_service        = ServicesService::get_instance();

        add_filter( 'bookster_validate_booking_input', [ $this, 'validate_payment_gateway_enabled' ], 10, 1 );
    }

    public function validate_payment_gateway_enabled( array $booking_request_input ) {
        $transaction_input = $booking_request_input['transactionInput'];
        $payment_gateway   = $transaction_input['payment_gateway'];

        if ( empty( $payment_gateway ) ) {
            throw new \Exception( 'Payment Gateway is Required' );
        }

        if ( ! $this->payment_service->is_payment_gateway_enabled( $payment_gateway ) ) {
            throw new \Exception( 'Payment Gateway is Not Enabled' );
        }

        if ( PaymentGatewayEnum::FREE === $payment_gateway ) {
            $deposit_amount = $this->booking_request_service->calculate_deposit_amount( $booking_request_input );
            if ( $deposit_amount->is_zero() ) {
                $booking_request_input['bookingInput']['payment_status'] = PaymentStatusEnum::COMPLETE;
            } else {
                throw new \Exception( 'Free Payment can only be selected when total amount is 0' );
            }
        }

        return $booking_request_input;
    }
}
