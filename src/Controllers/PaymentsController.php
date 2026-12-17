<?php
namespace Bookster\Controllers;

use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Utils\DbTransaction;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\BookingModel;
use Bookster\Services\Payments\ManualPaymentService;
use Bookster\Services\Payments\RefundService;

/**
 * The Payment section of an order or booking, refunds, a single booking's recorded payment and Paid correction,
 * and the failed refunds list; manager only.
 *
 * Refund routes run through `exec_read`, not `exec_write`: `RefundService` opens its own DB transactions
 * around the gateway call, so no lock is held while the provider answers.
 *
 * @method static PaymentsController get_instance()
 */
class PaymentsController extends BaseRestController {
    use SingletonTrait;

    const TRIGGER_BY = [ 'bookster', 'manager' ];

    /** @var RefundService */
    private $refund_service;
    /** @var ManualPaymentService */
    private $manual_payment_service;

    protected function __construct() {
        $this->refund_service         = RefundService::get_instance();
        $this->manual_payment_service = ManualPaymentService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        $id_args = [
            'transaction_id' => [
                'type'     => 'integer',
                'required' => true,
            ],
        ];

        // ?payable_type=order|booking&payable_id=N → payments with their refunds, what is left per booking,
        // and whether the gateway refunds here. Pending refunds are re-checked first (RefundService::recheck_pending).
        register_rest_route(
            self::REST_NAMESPACE,
            '/payments',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_payments' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => [
                        'payable_type' => [
                            'type'     => 'string',
                            'enum'     => [ 'order', 'booking' ],
                            'required' => true,
                        ],
                        'payable_id'   => [
                            'type'     => 'integer',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );

        // Body: { amounts: { <booking_id>: "10.00" }, reason, notify, key }. `key` is made once per dialog,
        // so a double submit returns the first refund.
        register_rest_route(
            self::REST_NAMESPACE,
            '/payments/(?P<transaction_id>\d+)/refunds',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_refund' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => $id_args + [
                        'amounts' => [
                            'type'                 => 'object',
                            'required'             => true,
                            'minProperties'        => 1,
                            'patternProperties'    => [
                                '^[1-9][0-9]*$' => [
                                    'type'    => 'string',
                                    'pattern' => '^[0-9]+(\\.[0-9]+)?$',
                                ],
                            ],
                            'additionalProperties' => false,
                        ],
                        'reason'  => [
                            'type'    => 'string',
                            'default' => '',
                        ],
                        'notify'  => [
                            'type'    => 'boolean',
                            'default' => true,
                        ],
                        'key'     => [
                            'type'      => 'string',
                            'required'  => true,
                            'minLength' => 16,
                            'maxLength' => 64,
                        ],
                        'outside' => [
                            'type'    => 'boolean',
                            'default' => false,
                        ],
                    ],
                ],
            ]
        );

        foreach ( [
            'retry'   => 'exec_retry',
            'handled' => 'exec_mark_handled',
        ] as $action => $callback ) {
            register_rest_route(
                self::REST_NAMESPACE,
                '/refunds/(?P<transaction_id>\d+)/' . $action,
                [
                    [
                        'methods'             => \WP_REST_Server::CREATABLE,
                        'callback'            => [ $this, $callback ],
                        'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                        'args'                => $id_args,
                    ],
                ]
            );
        }

        $amount     = [
            'type'     => 'string',
            'required' => true,
            'pattern'  => '^[0-9]+(\\.[0-9]+)?$',
        ];
        $booking_id = [
            'booking_id' => [
                'type'     => 'integer',
                'required' => true,
            ],
        ];
        // A single booking only; an order's are paid on the order. Body: { amount, note, key }. `key` is made
        // once per dialog, so a double submit returns the first payment.
        register_rest_route(
            self::REST_NAMESPACE,
            '/bookings/(?P<booking_id>\d+)/payments',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_record_payment' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => $booking_id + [
                        'amount' => $amount,
                        'note'   => [
                            'type'    => 'string',
                            'default' => '',
                        ],
                        'key'    => [
                            'type'     => 'string',
                            'required' => true,
                            'pattern'  => '^[A-Za-z0-9_-]{16,64}$',
                        ],
                    ],
                ],
            ]
        );

        // Body: { paid_amount, reason }.
        register_rest_route(
            self::REST_NAMESPACE,
            '/bookings/(?P<booking_id>\d+)/paid-correction',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_correct_paid' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => $booking_id + [
                        'paid_amount' => $amount,
                        'reason'      => [
                            'type'      => 'string',
                            'required'  => true,
                            'minLength' => 1,
                        ],
                    ],
                ],
            ]
        );

        // Failed refunds not marked handled, for the Failed refunds page: `{ data, total }`.
        register_rest_route(
            self::REST_NAMESPACE,
            '/refunds/failed',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_failed' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                    'args'                => [
                        'limit'  => [
                            'type'    => 'integer',
                            'minimum' => 1,
                            'maximum' => 100,
                            'default' => 100,
                        ],
                        'offset' => [
                            'type'    => 'integer',
                            'minimum' => 0,
                            'default' => 0,
                        ],
                    ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/refunds/failed/count',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_failed_count' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                ],
            ]
        );
    }

    // With each booking's paid amount and status after any re-check, so an open editor can catch up.
    public function get_payments( \WP_REST_Request $request ) {
        $type     = (string) $request->get_param( 'payable_type' );
        $id       = (int) $request->get_param( 'payable_id' );
        $payments = $this->refund_service->payments_of( $type, $id );
        $bookings = 'order' === $type ? BookingModel::where( [ 'order_id' => $id ] ) : array_filter( [ BookingModel::find( $id ) ] );
        $states   = [];
        foreach ( $bookings as $booking ) {
            $states[ (int) $booking->booking_id ] = [
                'paid_amount'     => (string) $booking->paid_amount,
                'refunded_amount' => (string) ( $booking->refunded_amount ?? '0' ),
                'payment_status'  => (string) $booking->payment_status,
                'book_status'     => (string) $booking->book_status,
            ];
        }
        return [
            'payments'    => $payments,
            'bookings'    => (object) $states,
            'adjustments' => 'booking' === $type ? $this->manual_payment_service->adjustments_of( $id ) : [],
        ];
    }

    public function exec_get_payments( $request ) {
        return $this->exec_read( [ $this, 'get_payments' ], $request );
    }

    public function refund( \WP_REST_Request $request ) {
        $refund = $this->refund_service->refund(
            (int) $request->get_param( 'transaction_id' ),
            (array) $request->get_param( 'amounts' ),
            (string) $request->get_param( 'reason' ),
            (bool) $request->get_param( 'notify' ),
            (string) $request->get_param( 'key' ),
            [ 'trigger_by' => self::TRIGGER_BY ],
            (bool) $request->get_param( 'outside' )
        );
        return RefundService::refund_client( $refund );
    }

    public function exec_refund( $request ) {
        return $this->exec_read( [ $this, 'refund' ], $request );
    }

    public function retry( \WP_REST_Request $request ) {
        return RefundService::refund_client( $this->refund_service->retry( (int) $request->get_param( 'transaction_id' ), [ 'trigger_by' => self::TRIGGER_BY ] ) );
    }

    public function exec_retry( $request ) {
        return $this->exec_read( [ $this, 'retry' ], $request );
    }

    public function mark_handled( \WP_REST_Request $request ) {
        $this->refund_service->mark_handled( (int) $request->get_param( 'transaction_id' ) );
        return [ 'handled' => true ];
    }

    public function exec_mark_handled( $request ) {
        return $this->exec_read( [ $this, 'mark_handled' ], $request );
    }

    public function record_payment( \WP_REST_Request $request ) {
        $payment = $this->manual_payment_service->record(
            (int) $request->get_param( 'booking_id' ),
            (string) $request->get_param( 'amount' ),
            sanitize_textarea_field( (string) $request->get_param( 'note' ) ),
            (string) $request->get_param( 'key' ),
            [ 'trigger_by' => self::TRIGGER_BY ]
        );
        return $payment->to_client_array();
    }

    // exec_read around a restarting transaction: two records on one booking wait on its lock, and MariaDB
    // makes the second restart.
    public function exec_record_payment( $request ) {
        return $this->exec_read( fn( $r ) => DbTransaction::run_restarting( fn() => $this->record_payment( $r ) ), $request );
    }

    public function correct_paid( \WP_REST_Request $request ) {
        $adjustment = $this->manual_payment_service->correct(
            (int) $request->get_param( 'booking_id' ),
            (string) $request->get_param( 'paid_amount' ),
            sanitize_textarea_field( (string) $request->get_param( 'reason' ) ),
            [ 'trigger_by' => self::TRIGGER_BY ]
        );
        return [ 'adjustment' => $adjustment ? $adjustment->to_client_array() : null ];
    }

    public function exec_correct_paid( $request ) {
        return $this->exec_read( fn( $r ) => DbTransaction::run_restarting( fn() => $this->correct_paid( $r ) ), $request );
    }

    public function get_failed( \WP_REST_Request $request ) {
        $this->refund_service->recheck_unbooked();
        return $this->refund_service->failed_page( (int) $request->get_param( 'limit' ), (int) $request->get_param( 'offset' ) );
    }

    public function exec_get_failed( $request ) {
        return $this->exec_read( [ $this, 'get_failed' ], $request );
    }

    public function get_failed_count() {
        return [ 'count' => $this->refund_service->failed_count() ];
    }

    public function exec_get_failed_count( $request ) {
        return $this->exec_read( [ $this, 'get_failed_count' ], $request );
    }
}
