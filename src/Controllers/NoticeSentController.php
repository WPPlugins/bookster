<?php
namespace Bookster\Controllers;

use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Notice\NoticeSent;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\NoticeService;

/**
 * Notifications › Sent: the notices sent, their tries, and resend.
 *
 * @method static NoticeSentController get_instance()
 */
class NoticeSentController extends BaseRestController {
    use SingletonTrait;

    protected function __construct() {
        $this->init_hooks();
    }

    protected function init_hooks() {
        $permission = [ RestAuth::class, 'require_manage_shop_settings_cap' ];
        $date       = [
            'type'              => 'string',
            'validate_callback' => fn( $value ) => is_string( $value ) && NoticeSent::is_date( $value ) ? true : new \WP_Error( 'rest_invalid_param', __( 'Use a date as YYYY-MM-DD.', 'bookster' ), [ 'status' => 400 ] ),
        ];

        register_rest_route(
            self::REST_NAMESPACE,
            '/notice-sent',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_sent' ],
                    'permission_callback' => $permission,
                    'args'                => [
                        'search' => [
                            'type'      => 'string',
                            'maxLength' => 191,
                        ],
                        'status' => [
                            'type' => 'string',
                            'enum' => NoticeSent::STATUSES,
                        ],
                        'medium' => [
                            'type' => 'string',
                            'enum' => [ NoticeSent::EMAIL, NoticeSent::SMS ],
                        ],
                        'from'   => $date,
                        'to'     => $date,
                        'limit'  => [
                            'type'    => 'integer',
                            'minimum' => 1,
                            'maximum' => NoticeSent::MAX_LIMIT,
                            'default' => NoticeSent::LIMIT,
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
            '/notice-sent/(?P<run_id>\d+)/resend',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_resend' ],
                    'permission_callback' => $permission,
                ],
            ]
        );
    }

    /** @param \WP_REST_Request $request */
    public function get_sent( \WP_REST_Request $request ) {
        return NoticeSent::list( $request->get_params() );
    }

    /** @param \WP_REST_Request $request */
    public function resend( \WP_REST_Request $request ) {
        return NoticeService::get_instance()->resend_run( (int) $request->get_param( 'run_id' ) );
    }

    public function exec_get_sent( $request ) {
        return $this->exec_read( [ $this, 'get_sent' ], $request );
    }

    /**
     * Read, not write: the send must not sit inside a transaction, as the booking resend routes do it.
     *
     * @param \WP_REST_Request $request
     */
    public function exec_resend( $request ) {
        return $this->exec_read( [ $this, 'resend' ], $request );
    }
}
