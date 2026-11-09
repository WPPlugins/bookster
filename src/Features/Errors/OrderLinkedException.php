<?php
namespace Bookster\Features\Errors;

use Bookster\Features\Enums\LogLevelEnum;
use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Features\Errors\Interfaces\LoggableException;
use Bookster\Features\Errors\Interfaces\LoggableExceptionTrait;
use Bookster\Features\Errors\Interfaces\ResponsableException;

/**
 * Thrown when a write to one booking of an order is controlled by the order's policy.
 * Logged by `Logger::log_throwable()` after the ROLLBACK, so the reject row survives.
 */
class OrderLinkedException extends \Exception implements ResponsableException, LoggableException {
    use LoggableExceptionTrait;

    /** @var int */
    private $order_id;
    /** @var string */
    private $scope;

    /**
     * @param int    $order_id
     * @param string $action  OrderPolicy action.
     * @param string $actor   OrderPolicy actor.
     * @param string $scope   Resolved scope: `order` (act on the order instead) or `blocked`.
     * @param array  $context booking_id, appointment_id, policy.
     */
    public function __construct( int $order_id, string $action, string $actor, string $scope, array $context = [] ) {
        $message = 'order' === $scope
            /* translators: %d: order id */
            ? sprintf( __( 'This booking is part of Order #%d. Apply this change to the whole order.', 'bookster' ), $order_id )
            /* translators: %d: order id */
            : sprintf( __( 'This booking is part of Order #%d and cannot be changed this way.', 'bookster' ), $order_id );
        parent::__construct( $message );

        $this->order_id        = $order_id;
        $this->scope           = $scope;
        $this->log_object_type = ObjectTypeEnum::ORDER;
        $this->log_object_id   = $order_id;
        $this->log_level       = LogLevelEnum::WARNING;
        $this->log_message     = "Order policy rejected a booking {$action} by {$actor}: {$scope}";
        $this->log_detail      = array_merge(
            [
                'action' => $action,
                'actor'  => $actor,
                'scope'  => $scope,
            ],
            $context
        );
    }

    public function get_response_error(): \WP_Error {
        return new \WP_Error(
            'order_linked',
            $this->getMessage(),
            [
                'status'   => 409,
                'order_id' => $this->order_id,
                'scope'    => $this->scope,
            ]
        );
    }
}
