<?php
/**
 * @var array $attributes The block attributes.
 * @var string $content The block default content.
 * @var WP_Block $block The block instance.
 */

use Bookster\Services\QueryCacheService;

$cache_service = QueryCacheService::get_instance();
if (!isset($block->context['bookster/serviceId'])){
    return '';
}

$query_id = $block->context['bookster/queryId'] ?? null;

$data = $cache_service->get_service($block->context['bookster/serviceId'], $query_id);
if ( ! $data ) {
    return '';
}

$duration = (int) $data->attributes['duration'];
$duration_text = \Bookster\Features\Format\FieldFormat::duration( $duration, $attributes['durationUnit'] ?? 'minutes' );

echo sprintf(
    '<p %1$s>%2$s</p>',
    get_block_wrapper_attributes(),
    esc_html( $duration_text )
);

?>
