<?php
namespace Bookster\Engine\Blocks;

use Bookster\Services\QueryCacheService;

/**
 * The service, agent or location a block sits in, from the ids Bookster collection, template and single blocks provide.
 */
class RecordContext {

    /**
     * A collection item keeps the ids around it (an agent card on a service page has both), so its own record, named
     * by `bookster/recordKey`, comes first. Elsewhere service comes first, so a Single Service on an agent page reads
     * the service.
     *
     * @param \WP_Block $block
     * @return object|null Service, agent or location model.
     */
    public static function record( \WP_Block $block ) {
        $context  = $block->context;
        $query_id = $context['bookster/queryId'] ?? null;
        $cache    = QueryCacheService::get_instance();
        $keys     = [ 'bookster/serviceId', 'bookster/agentId', 'bookster/locationId' ];
        if ( in_array( $context['bookster/recordKey'] ?? '', $keys, true ) ) {
            $keys = array_unique( array_merge( [ $context['bookster/recordKey'] ], $keys ) );
        }

        foreach ( $keys as $key ) {
            $id = (int) ( $context[ $key ] ?? 0 );
            if ( ! $id ) {
                continue;
            }
            if ( 'bookster/serviceId' === $key ) {
                return $cache->get_service( $id, $query_id );
            }
            if ( 'bookster/agentId' === $key ) {
                return $cache->get_agent( $id, $query_id );
            }
            if ( class_exists( '\Bookster_Location\Services\QueryCacheService' ) ) {
                $location = \Bookster_Location\Services\QueryCacheService::get_instance()->get_location( $id, $query_id );
                return $location && $location->activated ? $location : null;
            }
        }
        return null;
    }

    /**
     * Every record id in the block's context, for the booking form to book: a service card on an agent page carries both.
     *
     * @param \WP_Block $block
     * @return array{service_id?: int, agent_id?: int, location_id?: int}
     */
    public static function ids( \WP_Block $block ): array {
        $ids = [];
        foreach ( [
            'service_id'  => 'bookster/serviceId',
            'agent_id'    => 'bookster/agentId',
            'location_id' => 'bookster/locationId',
        ] as $field => $key ) {
            $id = (int) ( $block->context[ $key ] ?? 0 );
            if ( $id > 0 ) {
                $ids[ $field ] = $id;
            }
        }
        return $ids;
    }

    /**
     * Writes the context's record ids onto the first tag with `$class_name` as `data-record-context`.
     *
     * @param string    $content
     * @param \WP_Block $block
     * @param string    $class_name
     */
    public static function write_ids( string $content, \WP_Block $block, string $class_name ): string {
        $ids = self::ids( $block );
        if ( empty( $ids ) ) {
            return $content;
        }
        $tag_processor = new \WP_HTML_Tag_Processor( $content );
        if ( ! $tag_processor->next_tag( [ 'class_name' => $class_name ] ) ) {
            return $content;
        }
        $tag_processor->set_attribute( 'data-record-context', wp_json_encode( $ids ) );
        return $tag_processor->get_updated_html();
    }

    /**
     * Non-empty text items of a list field (`tags`, `badges`, `highlights`).
     *
     * @param \WP_Block $block
     * @param string    $field
     * @return string[]
     */
    public static function items( \WP_Block $block, string $field ): array {
        $record = self::record( $block );
        $items  = $record ? $record->$field : [];
        return is_array( $items ) ? array_values( array_filter( array_map( 'strval', $items ), 'strlen' ) ) : [];
    }
}
