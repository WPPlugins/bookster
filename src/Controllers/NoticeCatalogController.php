<?php
namespace Bookster\Controllers;

use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Notice\NoticeEditor;
use Bookster\Features\Utils\SingletonTrait;

/**
 * The Notifications page: notices per channel, their preview, Send test and saves.
 *
 * @method static NoticeCatalogController get_instance()
 */
class NoticeCatalogController extends BaseRestController {
    use SingletonTrait;

    protected function __construct() {
        $this->init_hooks();
    }

    protected function init_hooks() {
        $permission = [ RestAuth::class, 'require_manage_shop_settings_cap' ];

        register_rest_route(
            self::REST_NAMESPACE,
            '/notice-catalog',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_catalog' ],
                    'permission_callback' => $permission,
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/notice-catalog/preview',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_preview' ],
                    'permission_callback' => $permission,
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/notice-catalog/send-test',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_send_test' ],
                    'permission_callback' => $permission,
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/notice-catalog/(?P<notice>[a-z0-9_]+)/(?P<channel>[a-z0-9_]+)',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_save' ],
                    'permission_callback' => $permission,
                ],
            ]
        );
    }

    public function get_catalog() {
        return NoticeEditor::state();
    }

    /**
     * Body: notice, channel, fields, many.
     *
     * @param \WP_REST_Request $request
     */
    public function preview( \WP_REST_Request $request ) {
        $json = (array) $request->get_json_params();
        return NoticeEditor::preview( (string) ( $json['notice'] ?? '' ), (string) ( $json['channel'] ?? '' ), $json['fields'] ?? null, true === ( $json['many'] ?? false ) );
    }

    /**
     * Body: notice, channel, fields, many, to.
     *
     * @param \WP_REST_Request $request
     */
    public function send_test( \WP_REST_Request $request ) {
        $json   = (array) $request->get_json_params();
        $result = NoticeEditor::send_test( (string) ( $json['notice'] ?? '' ), (string) ( $json['channel'] ?? '' ), $json['fields'] ?? null, true === ( $json['many'] ?? false ), (string) ( $json['to'] ?? '' ) );
        return is_wp_error( $result ) ? $result : [ 'sent' => true ];
    }

    /**
     * Body: enabled, and / or every field of the notice on the channel.
     *
     * @param \WP_REST_Request $request
     */
    public function save( \WP_REST_Request $request ) {
        $result = NoticeEditor::save( (string) $request->get_param( 'notice' ), (string) $request->get_param( 'channel' ), $request->get_json_params() );
        return is_wp_error( $result ) ? $result : NoticeEditor::state();
    }

    public function exec_get_catalog( $request ) {
        return $this->exec_read( [ $this, 'get_catalog' ], $request );
    }

    public function exec_preview( $request ) {
        return $this->exec_read( [ $this, 'preview' ], $request );
    }

    public function exec_send_test( $request ) {
        return $this->exec_read( [ $this, 'send_test' ], $request );
    }

    public function exec_save( $request ) {
        return $this->exec_write( [ $this, 'save' ], $request );
    }
}
