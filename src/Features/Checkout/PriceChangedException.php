<?php
namespace Bookster\Features\Checkout;

use Bookster\Features\Enums\LogLevelEnum;
use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Features\Errors\Interfaces\LoggableException;
use Bookster\Features\Errors\Interfaces\LoggableExceptionTrait;
use Bookster\Features\Errors\Interfaces\ResponsableException;

/**
 * The amount due changed after the customer approved the payment. Nothing is charged; the form
 * shows the new amount and asks again.
 */
class PriceChangedException extends \Exception implements ResponsableException, LoggableException {
    use LoggableExceptionTrait;

    /** @var string */
    private $amount;

    /**
     * @param string $approved What the session holds.
     * @param string $amount   What is due now.
     */
    public function __construct( string $approved, string $amount ) {
        parent::__construct( __( 'The price changed. Please check the new amount and confirm again.', 'bookster' ) );
        $this->amount = $amount;

        $this->log_object_type = ObjectTypeEnum::TRANSACTION;
        $this->log_object_id   = null;
        $this->log_level       = LogLevelEnum::WARNING;
        $this->log_message     = 'Checkout rejected: the amount due changed after the payment was approved.';
        $this->log_detail      = [
            'approved' => $approved,
            'amount'   => $amount,
        ];
    }

    public function get_response_error(): \WP_Error {
        return new \WP_Error(
            'price_changed',
            $this->getMessage(),
            [
                'status' => 409,
                'amount' => $this->amount,
            ]
        );
    }
}
