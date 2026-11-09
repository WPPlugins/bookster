<?php
/**
 * Title: Agent Details
 * Slug: bookster/agent-details
 * Categories: bookster, team
 * Block Types: bookster/single-agent
 * Description: One agent: a profile with photo, name, job title, booking button, social links, badges, tags, highlights, bio and gallery, then the services they offer, each with its own booking button.
 * Keywords: bookster, agent, staff, profile, details, single, services
 * Viewport Width: 1200
 */

use Bookster\Engine\Blocks\RecordPatterns;

?>
<!-- wp:bookster/single-agent {"align":"wide"} -->
<div class="wp-block-bookster-single-agent alignwide"><!-- wp:group {"metadata":{"name":"Agent details"},"style":{"spacing":{"blockGap":"var:preset|spacing|60"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:columns {"metadata":{"name":"Agent profile"},"style":{"spacing":{"blockGap":{"top":"var:preset|spacing|40","left":"var:preset|spacing|50"}}}} -->
<div class="wp-block-columns"><!-- wp:column {"width":"160px","metadata":{"name":"Agent photo"}} -->
<div class="wp-block-column" style="flex-basis:160px"><!-- wp:image {"aspectRatio":"1","scale":"cover","width":"160px","metadata":{"bindings":{"url":{"source":"bookster/agent","args":{"key":"photo"}},"alt":{"source":"bookster/agent","args":{"key":"name"}}}},"style":{"border":{"radius":"9999px"}}} -->
<figure class="wp-block-image is-resized has-custom-border"><img alt="" style="border-radius:9999px;aspect-ratio:1;object-fit:cover;width:160px"/></figure>
<!-- /wp:image --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:group {"metadata":{"name":"Agent info"},"style":{"spacing":{"blockGap":"var:preset|spacing|30"}},"layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch","flexWrap":"nowrap"}} -->
<div class="wp-block-group"><!-- wp:group {"metadata":{"name":"Agent title"},"style":{"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch","flexWrap":"nowrap"}} -->
<div class="wp-block-group"><!-- wp:heading {"level":1,"placeholder":"Agent Name","metadata":{"bindings":{"content":{"source":"bookster/agent","args":{"key":"name"}}}},"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<h1 class="wp-block-heading" style="margin-top:0;margin-bottom:0"></h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"placeholder":"Job Title","metadata":{"bindings":{"content":{"source":"bookster/agent","args":{"key":"job_title"}}}},"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}},"fontSize":"large"} -->
<p class="has-large-font-size" style="margin-top:0;margin-bottom:0"></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"metadata":{"name":"Agent badges and tags"},"style":{"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"flex","flexWrap":"wrap"}} -->
<div class="wp-block-group"><!-- wp:bookster/badges /-->

<!-- wp:bookster/tags /--></div>
<!-- /wp:group -->

<!-- wp:bookster/highlights /-->

<!-- wp:paragraph {"placeholder":"Agent Bio","metadata":{"bindings":{"content":{"source":"bookster/agent","args":{"key":"bio"}}}},"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<p style="margin-top:0;margin-bottom:0"></p>
<!-- /wp:paragraph -->

<!-- wp:group {"metadata":{"name":"Agent actions"},"style":{"spacing":{"blockGap":"var:preset|spacing|30"}},"layout":{"type":"flex","flexWrap":"wrap","verticalAlignment":"center"}} -->
<div class="wp-block-group"><?php echo RecordPatterns::booking_button( __( 'Book Now', 'bookster' ), [ 'bookster/agent', 'book_with' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in booking_button(). ?>

<!-- wp:bookster/social-links /--></div>
<!-- /wp:group -->

<!-- wp:bookster/gallery /--></div>
<!-- /wp:group --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:group {"metadata":{"name":"Agent services"},"style":{"spacing":{"blockGap":"var:preset|spacing|40"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:heading {"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<h2 class="wp-block-heading" style="margin-top:0;margin-bottom:0"><?php echo esc_html__( 'Services', 'bookster' ); ?></h2>
<!-- /wp:heading -->

<!-- wp:bookster/service-collection {"displayLayout":{"layout":"grid","columns":3},"filterType":"agent","className":"bookster-cards"} -->
<div class="wp-block-bookster-service-collection bookster-cards"><!-- wp:bookster/service-template -->
<?php require __DIR__ . '/parts/service-card-item.php'; ?>
<!-- /wp:bookster/service-template --></div>
<!-- /wp:bookster/service-collection --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></div>
<!-- /wp:bookster/single-agent -->
