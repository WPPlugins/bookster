<?php
namespace Bookster\Controllers;

use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\RelayService;

/**
 * Relay endpoints for the mobile app.
 *
 * @method static RelayController get_instance()
 */
class RelayController extends BaseRestController {
    use SingletonTrait;

    /** @var RelayService */
    private $relay_service;

    protected function __construct() {
        $this->relay_service = RelayService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        // GET /bookster/v1/mobile/relay-ticket - Short-lived ticket the app presents to the relay
        register_rest_route(
            self::REST_NAMESPACE,
            '/mobile/relay-ticket',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_relay_ticket' ],
                    'permission_callback' => [ RestAuth::class, 'require_staff' ],
                    'args'                => [
                        'reregister' => [
                            'type'    => 'boolean',
                            'default' => false,
                        ],
                    ],
                ],
            ]
        );
    }

    public function get_relay_ticket( \WP_REST_Request $request ) {
        $ticket = $this->relay_service->issue_ticket(
            get_current_user_id(),
            (bool) $request->get_param( 'reregister' )
        );

        $response = new \WP_REST_Response( $ticket );
        // A ticket is a per-user credential. WordPress adds no-cache only for cookie logins, not Bearer.
        $response->header( 'Cache-Control', 'no-store, private' );
        return $response;
    }

    // No DB transaction: registration makes an HTTP call, and the option writes stand alone.
    public function exec_get_relay_ticket( $request ) {
        return $this->exec_read( [ $this, 'get_relay_ticket' ], $request );
    }
}
