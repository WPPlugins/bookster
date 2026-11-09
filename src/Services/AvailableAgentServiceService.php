<?php
namespace Bookster\Services;

use Bookster\Models\AvailableAgentServiceModel;
use Bookster\Models\Database\ChildRows;
use Bookster\Models\Database\QueryBuilder;
use Bookster\Features\Utils\SingletonTrait;

/**
 * AvailableAgentService Service
 *
 * @method static AvailableAgentServiceService get_instance()
 */
class AvailableAgentServiceService extends BaseService {
    use SingletonTrait;

    /**
     * Availability links for agent or service rows, set as `_available_agent_services`.
     *
     * @param array[] $rows
     * @param string  $column 'agent_id' or 'service_id'.
     * @return array[]
     */
    public function attach_to_rows( array $rows, string $column ): array {
        $in = ChildRows::in( array_column( $rows, $column ), $column );
        if ( null === $in ) {
            return $rows;
        }

        $builder = new QueryBuilder( AvailableAgentServiceModel::TABLE . '_children' );
        $builder->from( AvailableAgentServiceModel::TABLE )
            ->select( 'available_agent_service_id' )
            ->select( 'agent_id' )
            ->select( 'service_id' )
            ->select( 'available' )
            ->where( [ 'raw' => $in ] )
            ->order_by( 'available_agent_service_id' );
        $links = ChildRows::group( $builder->get(), $column );
        $this->validate_wpdb_query();

        foreach ( $rows as &$row ) {
            $row['_available_agent_services'] = $links[ (int) $row[ $column ] ] ?? [];
        }
        unset( $row );
        return $rows;
    }

    /**
     * Update/Insert avalability of multiple services and only one agent
     * Keep the avalability of (archived) services that are not in the list
     *
     * @param  int   $agent_id
     * @param  array $available_agent_services
     * @return void
     */
    public function update_by_agent( int $agent_id, array $available_agent_services = [] ) {
        global $wpdb;

        if ( empty( $available_agent_services ) ) {
            return;
        }

        $args = array_map(
            function ( $available_model ) use ( $agent_id ) {
                return [
                    $agent_id,
                    $available_model['service_id'],
                    $available_model['available'],
                ];
            },
            $available_agent_services
        );

        $query = call_user_func_array(
            [ $wpdb, 'prepare' ],
            array_merge(
                [
                    'INSERT INTO `' . $wpdb->prefix . AvailableAgentServiceModel::TABLE . '` (agent_id, service_id, available) VALUES '
                    . implode( ', ', array_fill( 0, count( $available_agent_services ), '(%d, %d, %d)' ) )
                    . ' ON DUPLICATE KEY UPDATE available = VALUES( available )',
                ],
                ...$args
            )
        );
        $this->exec_wpdb_query( $query );
        $this->invalidate_records_cache();
    }

    /**
     * Update/Insert avalability of multiple agents and only one services
     * Keep the avalability of (archived) agents that are not in the list
     *
     * @param  int   $service_id
     * @param  array $available_agent_services
     * @return void
     */
    public function update_by_service( int $service_id, array $available_agent_services = [] ) {
        global $wpdb;

        if ( empty( $available_agent_services ) ) {
            return;
        }

        $args = array_map(
            function ( $available_model ) use ( $service_id ) {
                return [
                    $service_id,
                    $available_model['agent_id'],
                    $available_model['available'],
                ];
            },
            $available_agent_services
        );

        $query = call_user_func_array(
            [ $wpdb, 'prepare' ],
            array_merge(
                [
                    'INSERT INTO `' . $wpdb->prefix . AvailableAgentServiceModel::TABLE . '` (service_id, agent_id, available) VALUES '
                    . implode( ', ', array_fill( 0, count( $available_agent_services ), '(%d, %d, %d)' ) )
                    . ' ON DUPLICATE KEY UPDATE available = VALUES( available )',
                ],
                ...$args
            )
        );
        $this->exec_wpdb_query( $query );
        $this->invalidate_records_cache();
    }
}
