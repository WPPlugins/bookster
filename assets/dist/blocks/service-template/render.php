<?php
/**
 * @var string $content The block default content.
 * @var WP_Block $block The block instance.
 */

use Bookster\Engine\Blocks\CollectionTemplate;
use Bookster\Services\QueryCacheService;

$query_id = $block->context['bookster/queryId'] ?? 'services-0';

$per_page    = (int) ( $block->context['bookster/perPage'] ?? 9 );
$category_id = (int) ( $block->context['bookster/categoryId'] ?? 0 );
$service_ids = array_map( 'intval', $block->context['bookster/serviceIds'] ?? [] );

$url_category_id = (int) ( $_GET[ "query-{$query_id}-category" ] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( $url_category_id ) {
    $category_id = $url_category_id;
}

// "This agent's services": the agent from a Single Agent block or the agent page; without one, every service.
$agent_id = 'agent' === ( $block->context['bookster/filterType'] ?? '' ) ? (int) ( $block->context['bookster/agentId'] ?? 0 ) : 0;

$services = QueryCacheService::get_instance()->get_services( $query_id, $per_page, $category_id, $service_ids, $agent_id );

echo CollectionTemplate::render( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    $block,
    $services,
    'service_id',
    'bookster/serviceId',
    $query_id,
    [
        'id'                    => 'bookster-service-list-' . sanitize_html_class( $query_id ),
        'data-wp-interactive'   => 'bookster/service-template',
        'data-wp-router-region' => 'bookster/service-list-' . sanitize_html_class( $query_id ),
    ]
);
