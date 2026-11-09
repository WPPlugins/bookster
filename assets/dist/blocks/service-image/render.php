<?php

/**
 * @var WP_Block $block
 * @var array $attributes
 */

use Bookster\Services\QueryCacheService;

if (!isset($block->context['bookster/serviceId'])){
    return '';
}

$cache_service = QueryCacheService::get_instance();

$query_id = $block->context['bookster/queryId'] ?? null;
$service = $cache_service->get_service($block->context['bookster/serviceId'], $query_id);
if ( ! $service ) {
    return '';
}

$border_attributes = wp_style_engine_get_styles($attributes['style'] ?? []);

$shadow_attributes = wp_apply_shadow_support($block->block_type, $attributes);

$image_styles = '';

if ( ! empty( $attributes['height'] ) ) {
    $image_styles .= sprintf( 'height:%s;', $attributes['height'] );
}
if ( ! empty( $attributes['width'] ) ) {
    $image_styles .= sprintf( 'width:%s;', $attributes['width'] );
}
if ( ! empty( $attributes['scale'] ) ) {
    $image_styles .= sprintf( 'object-fit:%s;', $attributes['scale'] );
}
if ( ! empty($border_attributes['css'] ) ){
    $image_styles .= $border_attributes['css'];
}
if ( ! empty($shadow_attributes['style'] ) ){
    $image_styles .= $shadow_attributes['style'];
}

$image = wp_get_attachment_image($service->attributes['cover_id'] ?? 0, 'medium_large', false, [
    'style' => $image_styles,
]);

$fallback_image = sprintf(
    '<img src="%s" style="%s">',
    esc_url( BOOKSTER_PLUGIN_URL . 'assets/images/empty.svg' ),
    esc_attr( $image_styles )
);

echo sprintf(
    '<div %1$s>
        %2$s
    </div>',
    get_block_wrapper_attributes(),
    $image ?: $fallback_image,
);