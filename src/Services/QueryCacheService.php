<?php
namespace Bookster\Services;

use Bookster\Engine\Blocks\CollectionTemplate;
use Bookster\Models\AgentModel;
use Bookster\Models\ServiceModel;
use Bookster\Models\ServiceCategoryModel;
use Bookster\Services\Records\AgentRecordsService;
use Bookster\Services\Records\ServiceRecordsService;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Block-render entry point for service / agent lookups.
 * Use cached records from AgentRecordsService, ServiceRecordsService. Then apply query logic to mimic SQL query.
 *
 * @method static QueryCacheService get_instance()
 */
class QueryCacheService extends BaseService {
    use SingletonTrait;

    /** @var AgentRecordsService */
    private $agent_records_service;
    /** @var ServiceRecordsService */
    private $service_records_service;

    /** @var array<string, AgentModel[]> */
    private $cached_agents = [];
    /** @var array<string, ServiceModel[]> */
    private $cached_services = [];

    /** @var array<int, ServiceCategoryModel|null> */
    private $cached_service_categories = [];

    /** @var ServiceCategoryModel[]|null */
    private $cached_all_service_categories = null;

    protected function __construct() {
        $this->agent_records_service   = AgentRecordsService::get_instance();
        $this->service_records_service = ServiceRecordsService::get_instance();
    }

    /**
     * @param int         $agent_id
     * @param string|null $query_id
     * @return AgentModel|null
     */
    public function get_agent( int $agent_id, $query_id ) {
        if ( $query_id && isset( $this->cached_agents[ $query_id ] ) ) {
            foreach ( $this->cached_agents[ $query_id ] as $agent ) {
                if ( $agent->agent_id === $agent_id ) {
                    return $agent;
                }
            }
        }

        $agent = $this->agent_records_service->get_agent( $agent_id );
        return $agent && $agent->activated ? $agent : null;
    }

    /**
     * @param string $query_id
     * @param int    $per_page  0 = no limit.
     * @param int[]  $agent_ids  empty = no filter; hand-picked IDs in display order.
     * @param int    $service_id 0 = no filter; otherwise only the agents who offer this service.
     * @return AgentModel[]
     */
    public function get_agents( string $query_id = 'agents-0', int $per_page = 0, array $agent_ids = [], int $service_id = 0 ): array {
        // One service-filtered collection can render for several services on a page.
        $cache_key = $service_id ? "$query_id|service-$service_id" : $query_id;
        if ( isset( $this->cached_agents[ $cache_key ] ) ) {
            return $this->cached_agents[ $cache_key ];
        }

        $agents = $this->agent_records_service->get_active_agents();
        // Hand-picked agents show even when private; automatic lists show public ones only.
        if ( empty( $agent_ids ) ) {
            $agents = array_values( array_filter( $agents, [ self::class, 'is_public' ] ) );
        }
        if ( empty( $agent_ids ) && $service_id > 0 ) {
            $service = $this->get_service( $service_id, null );
            $agents  = array_values(
                array_filter(
                    $agents,
                    function( $agent ) use ( $service ) {
                        return $service && self::offered_by( $service, (int) $agent->agent_id );
                    }
                )
            );
        }
        $agents = CollectionTemplate::pick( $agents, 'agent_id', $per_page, $agent_ids );

        $this->cached_agents[ $cache_key ] = $agents;
        return $agents;
    }

    /**
     * @param int         $service_id
     * @param string|null $query_id
     * @return ServiceModel|null
     */
    public function get_service( int $service_id, $query_id ) {
        if ( $query_id ) {
            // Agent-filtered lists are cached as "$query_id|agent-N" (see get_services()).
            foreach ( $this->cached_services as $key => $services ) {
                if ( $key !== $query_id && 0 !== strpos( (string) $key, $query_id . '|' ) ) {
                    continue;
                }
                foreach ( $services as $service ) {
                    if ( $service->service_id === $service_id ) {
                        return $service;
                    }
                }
            }
        }

        $service = $this->service_records_service->get_service( $service_id );
        return $service && $service->activated ? $service : null;
    }

    /**
     * @param string $query_id
     * @param int    $per_page    0 = no limit.
     * @param int    $category_id 0 = no filter.
     * @param int[]  $service_ids empty = no filter; hand-picked IDs in display order.
     * @param int    $agent_id    0 = no filter; otherwise only the services this agent offers.
     * @return ServiceModel[]
     */
    public function get_services( string $query_id = 'services-0', int $per_page = 0, int $category_id = 0, array $service_ids = [], int $agent_id = 0 ) {
        // One agent-filtered collection can render for several agents on a page (a pattern placed twice).
        $cache_key = $agent_id ? "$query_id|agent-$agent_id" : $query_id;
        if ( isset( $this->cached_services[ $cache_key ] ) ) {
            return $this->cached_services[ $cache_key ];
        }

        $services = $this->service_records_service->get_active_services();
        // Hand-picked services show even when private; automatic lists show public ones only.
        if ( empty( $service_ids ) ) {
            $services = array_values( array_filter( $services, [ self::class, 'is_public' ] ) );
        }
        if ( empty( $service_ids ) && $category_id > 0 ) {
            $services = array_values(
                array_filter(
                    $services,
                    function( $service ) use ( $category_id ) {
                        return $service->service_category_id === $category_id;
                    }
                )
            );
        }
        if ( empty( $service_ids ) && $agent_id > 0 ) {
            $services = array_values(
                array_filter(
                    $services,
                    function( $service ) use ( $agent_id ) {
                        return self::offered_by( $service, $agent_id );
                    }
                )
            );
        }
        $services = CollectionTemplate::pick( $services, 'service_id', $per_page, $service_ids );

        $this->cached_services[ $cache_key ] = $services;
        return $services;
    }

    /**
     * Same rule as `offeredBy()` in `apps/blocks/src/common/collection/offeredBy.ts`.
     *
     * @param ServiceModel $service
     * @param int          $agent_id
     */
    public static function offered_by( $service, int $agent_id ): bool {
        foreach ( (array) $service->available_agent_services as $link ) {
            $link = (array) $link;
            if ( (int) ( $link['agent_id'] ?? 0 ) === $agent_id && ! empty( $link['available'] ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return ServiceCategoryModel[] Ordered by position.
     */
    public function get_service_categories() {
        if ( null === $this->cached_all_service_categories ) {
            $categories = ServiceCategoryModel::all();
            usort(
                $categories,
                function( $a, $b ) {
                    return $a->position <=> $b->position;
                }
            );
            $this->cached_all_service_categories = $categories;
        }

        return $this->cached_all_service_categories;
    }

    /**
     * @param int $service_category_id
     * @return ServiceCategoryModel|null
     */
    public function get_service_category( int $service_category_id ) {
        if ( array_key_exists( $service_category_id, $this->cached_service_categories ) ) {
            return $this->cached_service_categories[ $service_category_id ];
        }

        $category = ServiceCategoryModel::find( $service_category_id );
        $this->cached_service_categories[ $service_category_id ] = $category;
        return $category;
    }

    /**
     * @param object $record Service or agent model.
     * @return bool
     */
    private static function is_public( $record ): bool {
        return 'public' === $record->visibility;
    }
}
