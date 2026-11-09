<?php
namespace Bookster\Features\Checkout;

use Bookster\Features\Enums\LogLevelEnum;
use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Features\Errors\Interfaces\LoggableException;
use Bookster\Features\Errors\Interfaces\LoggableExceptionTrait;
use Bookster\Features\Errors\Interfaces\ResponsableException;
use Bookster\Features\Payment\PaymentResult;

/**
 * The booking failed after the customer was charged. The charge was voided or refunded, or, when
 * `refund_error()` is set, the refund failed and an admin must refund it by hand.
 */
class PaymentReversedException extends \Exception implements ResponsableException, LoggableException {
    use LoggableExceptionTrait;

    /** @var string */
    private $gateway_id;
    /** @var PaymentResult */
    private $result;
    /** @var \Throwable|null */
    private $refund_error;

    public function __construct( \Throwable $cause, string $gateway_id, PaymentResult $result, ?\Throwable $refund_error ) {
        parent::__construct( $cause->getMessage(), 0, $cause );
        $this->gateway_id   = $gateway_id;
        $this->result       = $result;
        $this->refund_error = $refund_error;

        $this->log_object_type = ObjectTypeEnum::TRANSACTION;
        $this->log_object_id   = null;
        $this->log_level       = null === $refund_error ? LogLevelEnum::WARNING : LogLevelEnum::ERROR;
        $this->log_message     = null === $refund_error
            ? 'Booking failed after the charge; the payment was voided or refunded.'
            : 'Booking failed after the charge and the refund failed; refund it by hand.';
        $this->log_detail      = [
            'gateway'      => $gateway_id,
            'reference'    => $result->reference,
            'amount'       => $result->amount,
            'status'       => $result->status,
            'error'        => $cause->getMessage(),
            'refund_error' => null === $refund_error ? null : $refund_error->getMessage(),
            'trace'        => $cause->getTrace(),
        ];
    }

    public function gateway_id(): string {
        return $this->gateway_id;
    }

    public function result(): PaymentResult {
        return $this->result;
    }

    public function refund_error(): ?\Throwable {
        return $this->refund_error;
    }

    public function get_response_error(): \WP_Error {
        $cause = $this->getPrevious();
        $error = $cause instanceof ResponsableException
            ? $cause->get_response_error()
            : new \WP_Error( 'internal_error', $this->getMessage(), [ 'status' => 500 ] );

        $data = $error->get_error_data();
        return new \WP_Error(
            $error->get_error_code(),
            $error->get_error_message(),
            array_merge( is_array( $data ) ? $data : [], [ 'payment_reversed' => null === $this->refund_error ] )
        );
    }
}
