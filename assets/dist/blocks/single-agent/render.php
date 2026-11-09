<?php
/**
 * @var array    $attributes Block attributes.
 * @var string   $content    Rendered inner blocks.
 * @var WP_Block $block      Block instance.
 */

// $content already holds the saved wrapper div (save.tsx), so wrapping it again nests two.
echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
