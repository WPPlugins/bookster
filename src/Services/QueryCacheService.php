<?php
namespace Bookster\Services;

use Bookster\Models\AgentModel;
use Bookster\Models\ServiceModel;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Request-scoped in-memory cache for repeated service queries
 *
 * @method static QueryCacheService get_instance()
 */
class QueryCacheService extends BaseService {
    use SingletonTrait;

    /** @var AgentsService */
    private $agents_service;
    /** @var ServicesService */
    private $services_service;

    /** @var array<int, AgentModel[]> */
    private $cached_agents = [];
    /** @var array<int, ServiceModel[]> */
    private $cached_services = [];

    protected function __construct() {
        $this->agents_service   = AgentsService::get_instance();
        $this->services_service = ServicesService::get_instance();
    }

    /**
     * Get agent (by db query or cache) and cache them by query id.
     *
     * @param int         $agent_id
     * @param string|null $query_id
     * @return AgentModel
     */
    public function get_agent( int $agent_id, $query_id ): AgentModel {
        if ( $query_id && isset( $this->cached_agents[ $query_id ][ $agent_id ] ) ) {
            return $this->cached_agents[ $query_id ][ $agent_id ];
        }

        return $this->agents_service->find_by_id_with_info( $agent_id );
    }

    /**
     * Get agents and cache them by query id.
     *
     * @param string $query_id
     * @param int    $per_page    0 = no limit.
     * @param int[]  $agent_ids empty = no filter; hand-picked IDs in display.

     * @return AgentModel[]
     */
    public function get_agents( string $query_id = 'agents-0', int $per_page = 0, array $agent_ids = [] ): array {

        if ( isset( $this->cached_agents[ $query_id ] ) ) {
            return array_values( $this->cached_agents[ $query_id ] );
        }//end if

        if ( ! empty( $agent_ids ) ) {
            $args = [
                'in_args' => [
                    'agent_id' => [
                        'values'      => $agent_ids,
                        'placeholder' => '%d',
                    ],
                ],
            ];
        } else {
            $args = [];
            if ( $per_page > 0 ) {
                $args['limit'] = $per_page;
            }
        }

        $fetched = $this->agents_service->find_where_with_info( $args );
        $keyed   = [];
        foreach ( $fetched as $agent ) {
            $keyed[ $agent->agent_id ] = $agent;
        }
        $this->cached_agents[ $query_id ] = $keyed;
        return array_values( $this->cached_agents[ $query_id ] );
    }

    /**
     * Get service (by db query or cache) and cache them by query id.
     *
     * @param int         $service_id
     * @param string|null $query_id
     * @return ServiceModel
     */
    public function get_service( int $service_id, $query_id ): ServiceModel {

        if ( $query_id && isset( $this->cached_services[ $query_id ][ $service_id ] ) ) {
            return $this->cached_services[ $query_id ][ $service_id ];
        }

        return $this->services_service->find_by_id_with_info( $service_id );
    }

    /**
     * Get services and cache them by query id.
     *
     * @param string $query_id
     * @param int    $per_page    0 = no limit.
     * @param int    $category_id 0 = no filter.
     * @param int[]  $service_ids empty = no filter; hand-picked IDs in display order.
     * @return ServiceModel[]
     */
    public function get_services( string $query_id = 'services-0', int $per_page = 0, int $category_id = 0, array $service_ids = [] ) {

        if ( isset( $this->cached_services[ $query_id ] ) ) {
            return array_values( $this->cached_services[ $query_id ] );
        }//end if

        if ( ! empty( $service_ids ) ) {
            $args = [
                'in_args' => [
                    'service_id' => [
                        'values'      => $service_ids,
                        'placeholder' => '%d',
                    ],
                ],
            ];
        } else {
            $args = [];
            if ( $per_page > 0 ) {
                $args['limit'] = $per_page;
            }
            if ( $category_id > 0 ) {
                $args['service_category_id'] = $category_id;
            }
        }

        $fetched = $this->services_service->find_where_with_info( $args );
        $keyed   = [];
        foreach ( $fetched as $service ) {
            $keyed[ $service->service_id ] = $service;
        }
        $this->cached_services[ $query_id ] = $keyed;
        return array_values( $this->cached_services[ $query_id ] );
    }
}
