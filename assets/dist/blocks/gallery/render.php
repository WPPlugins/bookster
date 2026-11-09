<?php
/**
 * @var array    $attributes
 * @var WP_Block $block
 */

echo \Bookster\Engine\Blocks\RecordMediaBlocks::gallery( $attributes, $block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in gallery().
