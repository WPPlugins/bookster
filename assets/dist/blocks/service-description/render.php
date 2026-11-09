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

$number_of_lines = $attributes['numberOfLines'] ?? 0;
$clamp_style = $number_of_lines > 0
    ? sprintf(
        ' style="-webkit-line-clamp:%1$d;display:-webkit-box;-webkit-box-orient:vertical;overflow:hidden"',
        $number_of_lines
    )
    : '';

echo sprintf(
    '<p %1$s%2$s>%3$s</p>',
    get_block_wrapper_attributes(),
    $clamp_style,
    esc_html(  $data->attributes['description'] )
);

?>
