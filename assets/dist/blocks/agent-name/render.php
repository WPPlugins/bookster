<?php

/**
 * @var WP_Block $block
 * @var array $attributes
 */

use Bookster\Services\QueryCacheService;

$cache_service = QueryCacheService::get_instance();

if (!isset($block->context['bookster/agentId'])){
    return '';
}

$query_id = $block->context['bookster/queryId'] ?? null;

$data = $cache_service->get_agent($block->context['bookster/agentId'], $query_id);
if ( ! $data ) {
    return;
}

echo sprintf(
    '<%1$s %2$s>%3$s</%1$s>',
    'h' . intval($attributes['headingLevel']),
    get_block_wrapper_attributes(), 
    esc_html( $data->attributes['first_name'] . ' ' . $data->attributes['last_name'] )
);

?>
