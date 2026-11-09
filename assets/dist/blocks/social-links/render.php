<?php
/**
 * @var array    $attributes
 * @var WP_Block $block
 */

echo \Bookster\Engine\Blocks\RecordMediaBlocks::social_links( $attributes, $block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in social_links().
