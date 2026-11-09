<?php
/**
 * One card of an agent collection, shared by the Agent Card and Service Details patterns.
 *
 * @var array $agent_button_label Optional `RecordPatterns::booking_button()` label.
 */

use Bookster\Engine\Blocks\RecordPatterns;

$agent_button_label = $agent_button_label ?? [];

?>
<!-- wp:group {"metadata":{"name":"Agent card"},"style":{"dimensions":{"minHeight":"100%"},"spacing":{"blockGap":"var:preset|spacing|30"}},"layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch","flexWrap":"nowrap"}} -->
<div class="wp-block-group" style="min-height:100%"><!-- wp:group {"metadata":{"name":"Agent media"},"className":"is-style-bookster-media","layout":{"type":"default"}} -->
<div class="wp-block-group is-style-bookster-media"><!-- wp:image {"aspectRatio":"1","scale":"cover","width":"100%","metadata":{"bindings":{"url":{"source":"bookster/agent","args":{"key":"photo"}},"alt":{"source":"bookster/agent","args":{"key":"name"}}}}} -->
<figure class="wp-block-image is-resized"><img alt="" style="aspect-ratio:1;object-fit:cover;width:100%"/></figure>
<!-- /wp:image -->

<!-- wp:bookster/badges /--></div>
<!-- /wp:group -->

<!-- wp:group {"metadata":{"name":"Agent text"},"style":{"layout":{"selfStretch":"fill"},"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch","flexWrap":"nowrap"}} -->
<div class="wp-block-group"><!-- wp:heading {"level":3,"placeholder":"Agent Name","metadata":{"bindings":{"content":{"source":"bookster/agent","args":{"key":"name"}}}},"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<h3 class="wp-block-heading" style="margin-top:0;margin-bottom:0"></h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"placeholder":"Job Title","metadata":{"bindings":{"content":{"source":"bookster/agent","args":{"key":"job_title"}}}},"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<p style="margin-top:0;margin-bottom:0"></p>
<!-- /wp:paragraph -->

<!-- wp:bookster/tags {"maxItems":3} /--></div>
<!-- /wp:group -->

<!-- wp:group {"metadata":{"name":"Agent actions"},"style":{"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"flex","flexWrap":"wrap"}} -->
<div class="wp-block-group"><?php echo RecordPatterns::booking_button( __( 'Book Now', 'bookster' ), $agent_button_label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in booking_button(). ?>

<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button {"metadata":{"bindings":{"url":{"source":"bookster/agent","args":{"key":"profile_url"}}}},"className":"is-style-outline"} -->
<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button"><?php echo esc_html__( 'View profile', 'bookster' ); ?></a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
