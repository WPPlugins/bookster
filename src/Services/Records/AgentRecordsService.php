<?php
namespace Bookster\Services\Records;

use Bookster\Models\AgentModel;
use Bookster\Services\BaseService;
use Bookster\Services\AgentsService;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Persistent Layer for Agent Records.
 * With caching (transient, works with Redis/Memcached) and invalidation logic.
 * Use Cases: optimize rendering blocks, initialize js data.
 *
 * The transient stores every agent (active + inactive) as a fully resolved
 * `to_array()` payload — attachment URLs (avatar / gallery) are preloaded and
 * baked in once, before the transient is written, so cache reads never touch
 * the attachment tables. Active/visibility filtering is a read-time concern.
 *
 * @method static AgentRecordsService get_instance()
 */
class AgentRecordsService extends BaseService {
    use SingletonTrait;

    public const TRANSIENT_KEY = 'bookster_all_agents';

    /** @var AgentsService */
    private $agents_service;

    protected function __construct() {
        $this->agents_service = AgentsService::get_instance();
    }

    /**
     * Resolved agent arrays, from cache or freshly built.
     *
     * @return array[]
     */
    private function get_cached_rows(): array {
        $rows = get_transient( self::TRANSIENT_KEY );
        if ( false === $rows ) {
            $agents = array_map(
                [ AgentModel::class, 'init_from_data' ],
                $this->agents_service->attach_relations( $this->agents_service->create_builder_find_where_with_info( [] )->get() )
            );
            $this->validate_wpdb_query();

            $this->preload_attachments( $agents );

            $rows = array_map(
                function( $agent ) {
                    return $agent->to_array();
                },
                $agents
            );
            set_transient( self::TRANSIENT_KEY, $rows, 10 * MINUTE_IN_SECONDS );
        }

        return $rows;
    }

    /**
     * @return AgentModel[]
     */
    public function get_all_agents() {
        return array_map( [ AgentModel::class, 'init_from_data' ], $this->get_cached_rows() );
    }

    /**
     * @return AgentModel[]
     */
    public function get_active_agents() {
        return array_values(
            array_filter(
                $this->get_all_agents(),
                function( $agent ) {
                    return true === $agent->activated;
                }
            )
        );
    }

    /**
     * Look up a single agent (active or not) from the cached list.
     *
     * @param int $agent_id
     * @return AgentModel|null
     */
    public function get_agent( int $agent_id ) {
        foreach ( $this->get_all_agents() as $agent ) {
            if ( $agent->agent_id === $agent_id ) {
                return $agent;
            }
        }
        return null;
    }

    /**
     * Warm the WP post cache for every agent avatar image in one query.
     *
     * @param AgentModel[] $agents
     */
    private function preload_attachments( array $agents ) {
        $attachment_ids = [];
        foreach ( $agents as $agent ) {
            if ( ! empty( $agent->avatar_id ) ) {
                $attachment_ids[] = (int) $agent->avatar_id;
            }
            foreach ( (array) $agent->gallery_ids as $gallery_id ) {
                if ( ! empty( $gallery_id ) ) {
                    $attachment_ids[] = (int) $gallery_id;
                }
            }
        }

        if ( $attachment_ids ) {
            get_posts(
                [
                    'include'   => array_unique( $attachment_ids ),
                    'post_type' => 'attachment',
                ]
            );
        }
    }

    public static function invalidate_cache() {
        delete_transient( self::TRANSIENT_KEY );
    }
}
