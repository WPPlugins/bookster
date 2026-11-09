<?php
/**
 * One card of a service collection, shared by the Service Card and Agent Details patterns. The title is the card's
 * booking button, inside an h3, showing the service name.
 */

use Bookster\Engine\Blocks\RecordPatterns;

$title_button = RecordPatterns::booking_button(
    __( 'Service Name', 'bookster' ),
    [ 'bookster/service', 'name' ],
    [
        'heading_level' => 3,
        'class_name'    => 'is-style-text',
    ]
);

?>
<!-- wp:group {"metadata":{"name":"Service card"},"style":{"dimensions":{"minHeight":"100%"},"spacing":{"blockGap":"var:preset|spacing|30"}},"layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch","flexWrap":"nowrap"}} -->
<div class="wp-block-group" style="min-height:100%"><!-- wp:group {"metadata":{"name":"Service media"},"className":"is-style-bookster-media","layout":{"type":"default"}} -->
<div class="wp-block-group is-style-bookster-media"><!-- wp:image {"aspectRatio":"16/10","scale":"cover","width":"100%","metadata":{"bindings":{"url":{"source":"bookster/service","args":{"key":"image"}},"alt":{"source":"bookster/service","args":{"key":"name"}}}}} -->
<figure class="wp-block-image is-resized"><img alt="" style="aspect-ratio:16/10;object-fit:cover;width:100%"/></figure>
<!-- /wp:image -->

<!-- wp:bookster/badges /--></div>
<!-- /wp:group -->

<!-- wp:group {"metadata":{"name":"Service text"},"style":{"layout":{"selfStretch":"fill"},"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch","flexWrap":"nowrap"}} -->
<div class="wp-block-group"><?php echo $title_button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in booking_button(). ?>

<!-- wp:paragraph {"placeholder":"Service Tagline","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"tagline"}}}},"className":"is-style-bookster-clamp-2","style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<p class="is-style-bookster-clamp-2" style="margin-top:0;margin-bottom:0"></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"placeholder":"Service Price","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"price","format":"compare"}}}},"style":{"spacing":{"margin":{"top":"0","bottom":"0"}},"typography":{"fontWeight":"600"}}} -->
<p style="margin-top:0;margin-bottom:0;font-weight:600"></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"placeholder":"Service Duration","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"duration","format":"auto"}}}},"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}},"fontSize":"small"} -->
<p class="has-small-font-size" style="margin-top:0;margin-bottom:0"></p>
<!-- /wp:paragraph -->

<!-- wp:buttons {"style":{"spacing":{"margin":{"top":"auto"}}}} -->
<div class="wp-block-buttons" style="margin-top:auto"><!-- wp:button {"metadata":{"bindings":{"url":{"source":"bookster/service","args":{"key":"page_url"}}}},"className":"is-style-bookster-link","fontSize":"small"} -->
<div class="wp-block-button has-custom-font-size is-style-bookster-link has-small-font-size"><a class="wp-block-button__link wp-element-button"><?php echo esc_html__( 'View details →', 'bookster' ); ?></a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
