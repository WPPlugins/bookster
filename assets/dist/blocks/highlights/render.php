<?php
/**
 * @var array    $attributes
 * @var WP_Block $block
 */

echo \Bookster\Engine\Blocks\RecordListBlock::render( $attributes, $block, 'highlights', 'list' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render().
