<?php
namespace Bookster\Controllers;

use Bookster\Features\Activity\ActivityComments;
use Bookster\Features\Activity\ActivityHistory;
use Bookster\Features\Activity\ActivityStore;
use Bookster\Features\Auth\AgentPermissions;
use Bookster\Features\Auth\Caps;
use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Errors\ForbiddenException;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Record\RecordTypes;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AppointmentModel;
use Bookster\Models\AssignmentModel;
use Bookster\Models\OrderModel;
use Bookster\Services\AgentsService;

/**
 * A record's History tab: activity and notices, and staff comments. Managers read any appointment or order;
 * an agent reads the appointments assigned to them. No customer route.
 *
 * @method static ActivityController get_instance()
 */
class ActivityController extends BaseRestController {
    use SingletonTrait;

    protected function __construct() {
        if ( ActivityStore::ready() ) {
            $this->init_hooks();
        }
    }

    protected function init_hooks() {
        $manager = [ RestAuth::class, 'require_manage_shop_records_cap' ];
        $agent   = [ RestAuth::class, 'require_manage_agent_records_cap' ];
        $page    = [
            'limit'  => [
                'type'    => 'integer',
                'minimum' => 1,
                'maximum' => ActivityHistory::MAX_LIMIT,
                'default' => ActivityHistory::LIMIT,
            ],
            'offset' => [
                'type'    => 'integer',
                'minimum' => 0,
                'default' => 0,
            ],
        ];
        $text    = [
            'text' => [
                'type'      => 'string',
                'required'  => true,
                'maxLength' => ActivityComments::MAX_LENGTH * 4,
            ],
        ];

        register_rest_route(
            self::REST_NAMESPACE,
            '/activity/(?P<type>appointment|order)/(?P<id>\d+)',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_history' ],
                    'permission_callback' => $manager,
                    'args'                => $page,
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/activity/(?P<type>appointment|order)/(?P<id>\d+)/comments',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_post_comment' ],
                    'permission_callback' => $manager,
                    'args'                => $text,
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/activity/comments/(?P<comment_id>\d+)',
            [
                [
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => [ $this, 'exec_delete_comment' ],
                    'permission_callback' => $manager,
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/(?P<appointment_id>\d+)/activity',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_agent_get_history' ],
                    'permission_callback' => $agent,
                    'args'                => $page,
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/appointments/(?P<appointment_id>\d+)/activity/comments',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_agent_post_comment' ],
                    'permission_callback' => $agent,
                    'args'                => $text,
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            '/as-agent/(?P<agent_id>\d+)/activity/comments/(?P<comment_id>\d+)',
            [
                [
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => [ $this, 'exec_agent_delete_comment' ],
                    'permission_callback' => $agent,
                ],
            ]
        );
    }

    /** @param \WP_REST_Request $request */
    public function get_history( \WP_REST_Request $request ) {
        $type = (string) $request->get_param( 'type' );
        $id   = (int) $request->get_param( 'id' );
        self::require_record( $type, $id );
        return self::history( $type, $id, $request, true, current_user_can( Caps::MANAGE_SHOP_SETTINGS_CAP ) );
    }

    /** @param \WP_REST_Request $request */
    public function post_comment( \WP_REST_Request $request ) {
        $type = (string) $request->get_param( 'type' );
        $id   = (int) $request->get_param( 'id' );
        self::require_record( $type, $id );
        return [ 'id' => ActivityComments::add( $type, $id, (string) $request->get_param( 'text' ), get_current_user_id() ) ];
    }

    /** @param \WP_REST_Request $request */
    public function delete_comment( \WP_REST_Request $request ) {
        ActivityComments::delete( (int) $request->get_param( 'comment_id' ), get_current_user_id(), true );
        return [ 'deleted' => true ];
    }

    /** @param \WP_REST_Request $request */
    public function agent_get_history( \WP_REST_Request $request ) {
        $appointment_id = self::require_agent_appointment( $request );
        return self::history( RecordTypes::APPOINTMENT, $appointment_id, $request, false, false );
    }

    /** @param \WP_REST_Request $request */
    public function agent_post_comment( \WP_REST_Request $request ) {
        $appointment_id = self::require_agent_appointment( $request );
        return [ 'id' => ActivityComments::add( RecordTypes::APPOINTMENT, $appointment_id, (string) $request->get_param( 'text' ), get_current_user_id() ) ];
    }

    /**
     * An agent deletes their own comments, on appointments assigned to them.
     *
     * @param \WP_REST_Request $request
     * @throws NotFoundException For a comment not on an appointment of theirs, so ids reveal nothing.
     */
    public function agent_delete_comment( \WP_REST_Request $request ) {
        $agent_id = (int) $request->get_param( 'agent_id' );
        AgentsService::get_instance()->require_current_user_agent( $agent_id );
        $comment_id = (int) $request->get_param( 'comment_id' );
        $comment    = ActivityComments::find( $comment_id );
        if ( RecordTypes::APPOINTMENT !== $comment['subject_type'] || null !== AgentPermissions::access_denial( $agent_id, self::agent_ids_of( (int) $comment['subject_id'] ) ) ) {
            throw new NotFoundException( 'Comment Not Found', 'comment', $comment_id );
        }
        ActivityComments::delete( $comment_id, get_current_user_id(), false, $comment );
        return [ 'deleted' => true ];
    }

    /**
     * @param string           $type
     * @param int              $id
     * @param \WP_REST_Request $request
     * @param bool             $is_manager
     * @param bool             $with_resend
     */
    private static function history( string $type, int $id, \WP_REST_Request $request, bool $is_manager, bool $with_resend ): array {
        return ActivityHistory::page( $type, $id, (int) $request->get_param( 'limit' ), (int) $request->get_param( 'offset' ), $with_resend ) + [
            'viewer' => [
                'id'        => get_current_user_id(),
                'isManager' => $is_manager,
            ],
        ];
    }

    /**
     * @param string $type
     * @param int    $id
     * @throws NotFoundException When the record is gone.
     */
    private static function require_record( string $type, int $id ): void {
        $found = RecordTypes::ORDER === $type ? OrderModel::find( $id ) : AppointmentModel::find( $id );
        if ( ! $found ) {
            throw new NotFoundException( 'Record Not Found', $type, $id );
        }
    }

    /**
     * @param \WP_REST_Request $request
     * @return int The appointment id.
     * @throws ForbiddenException For an appointment not assigned to the current user's agent.
     */
    private static function require_agent_appointment( \WP_REST_Request $request ): int {
        $agent_id       = (int) $request->get_param( 'agent_id' );
        $appointment_id = (int) $request->get_param( 'appointment_id' );
        AgentsService::get_instance()->require_current_user_agent( $agent_id );
        self::require_record( RecordTypes::APPOINTMENT, $appointment_id );
        $denial = AgentPermissions::access_denial( $agent_id, self::agent_ids_of( $appointment_id ) );
        if ( null !== $denial ) {
            throw new ForbiddenException( esc_html( AgentPermissions::message( $denial ) ) );
        }
        return $appointment_id;
    }

    /** @param int $appointment_id */
    private static function agent_ids_of( int $appointment_id ): array {
        global $wpdb;
        $table = AssignmentModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT agent_id FROM $table WHERE appointment_id = %d", $appointment_id ) ) );
    }

    public function exec_get_history( $request ) {
        return $this->exec_read( [ $this, 'get_history' ], $request );
    }

    public function exec_post_comment( $request ) {
        return $this->exec_write( [ $this, 'post_comment' ], $request );
    }

    public function exec_delete_comment( $request ) {
        return $this->exec_write( [ $this, 'delete_comment' ], $request );
    }

    public function exec_agent_get_history( $request ) {
        return $this->exec_read( [ $this, 'agent_get_history' ], $request );
    }

    public function exec_agent_post_comment( $request ) {
        return $this->exec_write( [ $this, 'agent_post_comment' ], $request );
    }

    public function exec_agent_delete_comment( $request ) {
        return $this->exec_write( [ $this, 'agent_delete_comment' ], $request );
    }
}
