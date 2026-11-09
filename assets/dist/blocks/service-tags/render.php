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

$tags = $data->attributes['tags'] ?? [];
if (empty($tags)) {
    return '';
}

$border = $attributes['style']['border'] ?? [];
// Preset border color (palette pick) lives in a separate attribute.
if (!empty($attributes['borderColor'])) {
    $border['color'] = 'var:preset|color|' . $attributes['borderColor'];
}
$border_styles = wp_style_engine_get_styles(['border' => $border]);
$item_style = !empty($border_styles['css'])
    ? sprintf(' style="%s"', esc_attr($border_styles['css']))
    : '';

$items = '';
foreach ($tags as $tag) {
    $items .= sprintf(
        '<li class="wp-block-bookster-service-tags__item"%s>%s</li>',
        $item_style,
        esc_html($tag)
    );
}

echo sprintf(
    '<ul %1$s>%2$s</ul>',
    get_block_wrapper_attributes(),
    $items
);

?>
