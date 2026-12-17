<?php
namespace Bookster\Controllers;

use Bookster\Features\Utils\AgentLock;
use Bookster\Features\Utils\DbTransaction;
use Bookster\Features\Errors\Interfaces\ResponsableException;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Logger;
use Bookster\Features\Payment\PaymentGateway;
use Bookster\Features\Payment\RefundableGateway;
use Bookster\Services\Payments\RefundService;

/**
 * Base Rest API Controller
 */
abstract class BaseRestController {

    public const REST_NAMESPACE = 'bookster/v1';

    /**
     * Execute Routes which DO NOT Write to DB
     *
     * @param  callable         $callback
     * @param  \WP_REST_Request $request
     * @return \WP_REST_Response|\WP_Error
     */
    public function exec_read( $callback, \WP_REST_Request $request ) {
        try {
            if ( is_callable( $callback ) ) {
                $response = $callback( $request );
            }
        } catch ( \Throwable $ex ) {
            Logger::log_throwable( $ex );

            if ( $ex instanceof ResponsableException ) {
                $response = $ex->get_response_error();
            } else {
                $response = new \WP_Error( 'internal_error', $ex->getMessage(), [ 'status' => 500 ] );
            }
        }

        return rest_ensure_response( $response );
    }

    /**
     * Execute Routes which DO Write to DB
     *
     * @param  callable         $callback
     * @param  \WP_REST_Request $request
     * @return \WP_REST_Response|\WP_Error
     */
    public function exec_write( $callback, $request ) {
        try {
            $response = DbTransaction::run(
                function () use ( $callback, $request ) {
                    return is_callable( $callback ) ? $callback( $request ) : null;
                }
            );
        } catch ( \Throwable $ex ) {
            Logger::log_throwable( $ex );

            if ( $ex instanceof ResponsableException ) {
                $response = $ex->get_response_error();
            } else {
                $response = new \WP_Error( 'internal_error', $ex->getMessage(), [ 'status' => 500 ] );
            }
        }

        return rest_ensure_response( $response );
    }

    /**
     * A payment gateway's webhook. Events about refunds go to RefundService outside any DB transaction (it
     * opens its own around the payment row lock); every other event goes to `$payment_event` in exec_write().
     *
     * @param PaymentGateway   $gateway       The add-on's gateway; a RefundableGateway is asked first.
     * @param \WP_REST_Request $request
     * @param callable         $payment_event ( $request ) => response data, for an event that isn't about refunds.
     * @return \WP_REST_Response|\WP_Error
     */
    public function exec_gateway_webhook( PaymentGateway $gateway, \WP_REST_Request $request, callable $payment_event ) {
        if ( $gateway instanceof RefundableGateway ) {
            $handled  = false;
            $response = $this->exec_read(
                function ( $request ) use ( $gateway, &$handled ) {
                    $event = $gateway->parse_refund_event( $request );
                    if ( null === $event ) {
                        return null;
                    }
                    $handled = true;
                    return [ 'message' => RefundService::get_instance()->consume_event( $gateway, $event ) > 0 ? 'Event processed' : 'Event ignored' ];
                },
                $request
            );
            if ( $handled || is_wp_error( $response ) ) {
                return $response;
            }
        }
        return $this->exec_write( $payment_event, $request );
    }

    /**
     * Runs exec_write() while every agent's AgentLock is held.
     *
     * @param int[]            $agent_ids
     * @param callable         $callback    ( $request, $locked_agent_ids ) => the write's result.
     * @param callable         $to_response ( $result ) => response data.
     * @param \WP_REST_Request $request
     * @param mixed            $result      The write's result once committed; null on any error.
     * @return \WP_REST_Response|\WP_Error
     */
    public function exec_locked_write( array $agent_ids, callable $callback, callable $to_response, \WP_REST_Request $request, &$result ) {
        $written = null;
        // Closures, not arrow functions: an arrow function captures $written by value.
        $response = AgentLock::run(
            $agent_ids,
            function () use ( $agent_ids, $callback, $to_response, $request, &$written ) {
                return $this->exec_write(
                    function ( $request ) use ( $agent_ids, $callback, $to_response, &$written ) {
                        $written = $callback( $request, $agent_ids );
                        return $to_response( $written );
                    },
                    $request
                );
            }
        );
        $result   = is_wp_error( $response ) ? null : $written;
        return $response;
    }

    public function validate_arguments( $args = [], $allow_args = [] ) {
        foreach ( $args as $arg ) {
            if ( ! in_array( $arg, $allow_args, true ) ) {
                throw new InvalidArgumentException( 'You do NOT have permission to edit this data!' );
            }
        }
        return true;
    }
}
