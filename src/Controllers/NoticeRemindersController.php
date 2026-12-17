<?php
namespace Bookster\Controllers;

use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Notice\NoticeReminders;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Notifications › Reminders: reminders from the reminder add-on's channels, and their saves.
 *
 * @method static NoticeRemindersController get_instance()
 */
class NoticeRemindersController extends BaseRestController {
    use SingletonTrait;

    protected function __construct() {
        $this->init_hooks();
    }

    protected function init_hooks() {
        $permission = [ RestAuth::class, 'require_manage_shop_settings_cap' ];
        $one        = '/notice-reminders/(?P<channel>[a-z0-9_]+)/(?P<id>[A-Za-z0-9_-]+)';

        register_rest_route(
            self::REST_NAMESPACE,
            '/notice-reminders',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_reminders' ],
                    'permission_callback' => $permission,
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/notice-reminders/(?P<channel>[a-z0-9_]+)',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_create' ],
                    'permission_callback' => $permission,
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            $one,
            [
                [
                    'methods'             => 'PUT',
                    'callback'            => [ $this, 'exec_update' ],
                    'permission_callback' => $permission,
                ],
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_toggle' ],
                    'permission_callback' => $permission,
                ],
                [
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => [ $this, 'exec_delete' ],
                    'permission_callback' => $permission,
                ],
            ]
        );
    }

    public function get_reminders() {
        return NoticeReminders::state();
    }

    /** @param \WP_REST_Request $request */
    public function create( \WP_REST_Request $request ) {
        return NoticeReminders::save( (string) $request->get_param( 'channel' ), null, $request->get_json_params() );
    }

    /** @param \WP_REST_Request $request */
    public function update( \WP_REST_Request $request ) {
        return NoticeReminders::save( (string) $request->get_param( 'channel' ), (string) $request->get_param( 'id' ), $request->get_json_params() );
    }

    /**
     * Body: enabled.
     *
     * @param \WP_REST_Request $request
     */
    public function toggle( \WP_REST_Request $request ) {
        return NoticeReminders::toggle( (string) $request->get_param( 'channel' ), (string) $request->get_param( 'id' ), ( (array) $request->get_json_params() )['enabled'] ?? null );
    }

    /** @param \WP_REST_Request $request */
    public function delete( \WP_REST_Request $request ) {
        $result = NoticeReminders::delete( (string) $request->get_param( 'channel' ), (string) $request->get_param( 'id' ) );
        return is_wp_error( $result ) ? $result : [ 'deleted' => true ];
    }

    public function exec_get_reminders( $request ) {
        return $this->exec_read( [ $this, 'get_reminders' ], $request );
    }

    public function exec_create( $request ) {
        return $this->exec_write( [ $this, 'create' ], $request );
    }

    public function exec_update( $request ) {
        return $this->exec_write( [ $this, 'update' ], $request );
    }

    public function exec_toggle( $request ) {
        return $this->exec_write( [ $this, 'toggle' ], $request );
    }

    public function exec_delete( $request ) {
        return $this->exec_write( [ $this, 'delete' ], $request );
    }
}
