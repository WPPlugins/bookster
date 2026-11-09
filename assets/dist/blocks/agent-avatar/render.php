<?php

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

$image_style = '';

if ( ! empty( $attributes['height'] ) ) {
    $image_style .= sprintf( 'height:%s;', $attributes['height'] );
}
if ( ! empty( $attributes['width'] ) ) {
    $image_style .= sprintf( 'width:%s;', $attributes['width'] );
}
if ( ! empty( $attributes['scale'] ) ) {
    $image_style .= sprintf( 'object-fit:%s;', $attributes['scale'] );
}

$image = wp_get_attachment_image($data->attributes['avatar_id'] ?? 0, 'thumbnail', false, [
    'style' => $image_style,
]);

$fallback_image = '<svg
    xmlns="http://www.w3.org/2000/svg"
    width="100%"
    height="186px"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
    className="agent-avatar-empty"
>
    <circle cx="12" cy="8" r="5" />
    <path d="M20 21a8 8 0 0 0-16 0" />
</svg>';

echo sprintf(
    '<div %1$s>
        %2$s
    </div>',
    get_block_wrapper_attributes(),
    $image ?: $fallback_image,
);