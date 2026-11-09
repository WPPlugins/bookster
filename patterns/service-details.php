<?php
/**
 * Title: Service Details
 * Slug: bookster/service-details
 * Categories: bookster, services
 * Block Types: bookster/single-service
 * Description: One service: image and gallery beside its name, tagline, price, duration, badges, tags, highlights and description, a booking button, then the agents who offer it when there are at least two.
 * Keywords: bookster, service, details, single, booking, agents
 * Viewport Width: 1200
 */

use Bookster\Engine\Blocks\RecordPatterns;

// Agent Collection is a Pro block; a Free site has one agent, so there is nothing to list.
$has_agent_list = \WP_Block_Type_Registry::get_instance()->is_registered( 'bookster/agent-collection' );

?>
<!-- wp:bookster/single-service {"align":"wide"} -->
<div class="wp-block-bookster-single-service alignwide"><!-- wp:group {"metadata":{"name":"Service details"},"style":{"spacing":{"blockGap":"var:preset|spacing|70"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:columns {"style":{"spacing":{"blockGap":{"top":"var:preset|spacing|40","left":"var:preset|spacing|50"}}}} -->
<div class="wp-block-columns"><!-- wp:column {"metadata":{"name":"Service media"},"style":{"spacing":{"blockGap":"var:preset|spacing|20"}}} -->
<div class="wp-block-column"><!-- wp:image {"aspectRatio":"4/3","scale":"cover","width":"100%","metadata":{"bindings":{"url":{"source":"bookster/service","args":{"key":"image"}},"alt":{"source":"bookster/service","args":{"key":"name"}}}}} -->
<figure class="wp-block-image is-resized"><img alt="" style="aspect-ratio:4/3;object-fit:cover;width:100%"/></figure>
<!-- /wp:image -->

<!-- wp:bookster/gallery /--></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:group {"metadata":{"name":"Service info"},"style":{"spacing":{"blockGap":"var:preset|spacing|30"}},"layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch","flexWrap":"nowrap"}} -->
<div class="wp-block-group"><!-- wp:group {"metadata":{"name":"Service title"},"style":{"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch","flexWrap":"nowrap"}} -->
<div class="wp-block-group"><!-- wp:heading {"level":1,"placeholder":"Service Name","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"name"}}}},"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<h1 class="wp-block-heading" style="margin-top:0;margin-bottom:0"></h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"placeholder":"Service Tagline","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"tagline"}}}},"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}},"fontSize":"large"} -->
<p class="has-large-font-size" style="margin-top:0;margin-bottom:0"></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"metadata":{"name":"Service price and duration"},"style":{"spacing":{"blockGap":"var:preset|spacing|30"}},"layout":{"type":"flex","flexWrap":"wrap","verticalAlignment":"center"}} -->
<div class="wp-block-group"><!-- wp:paragraph {"placeholder":"Service Price","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"price","format":"compare"}}}},"style":{"spacing":{"margin":{"top":"0","bottom":"0"}},"typography":{"fontWeight":"600"}},"fontSize":"large"} -->
<p class="has-large-font-size" style="margin-top:0;margin-bottom:0;font-weight:600"></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"placeholder":"Service Duration","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"duration","format":"auto"}}}},"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<p style="margin-top:0;margin-bottom:0"></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"metadata":{"name":"Service badges and tags"},"style":{"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"flex","flexWrap":"wrap"}} -->
<div class="wp-block-group"><!-- wp:bookster/badges /-->

<!-- wp:bookster/tags /--></div>
<!-- /wp:group -->

<!-- wp:bookster/highlights /-->

<!-- wp:paragraph {"placeholder":"Service Description","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"description"}}}},"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<p style="margin-top:0;margin-bottom:0"></p>
<!-- /wp:paragraph -->

<?php echo RecordPatterns::booking_button( __( 'Book Now', 'bookster' ), [ 'bookster/service', 'book' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in booking_button(). ?></div>
<!-- /wp:group --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<?php if ( $has_agent_list ) : ?>

<!-- wp:group {"metadata":{"name":"Service agents"},"className":"bookster-service-agents","style":{"spacing":{"blockGap":"var:preset|spacing|40"}},"layout":{"type":"default"}} -->
<div class="wp-block-group bookster-service-agents"><!-- wp:heading {"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<h2 class="wp-block-heading" style="margin-top:0;margin-bottom:0"><?php echo esc_html__( 'Agents', 'bookster' ); ?></h2>
<!-- /wp:heading -->

<!-- wp:bookster/agent-collection {"displayLayout":{"layout":"grid","columns":3},"filterType":"service","className":"bookster-cards"} -->
<div class="wp-block-bookster-agent-collection bookster-cards"><!-- wp:bookster/agent-template -->
    <?php
    $agent_button_label = [ 'bookster/agent', 'book_with' ];
    require __DIR__ . '/parts/agent-card-item.php';
    ?>
<!-- /wp:bookster/agent-template --></div>
<!-- /wp:bookster/agent-collection --></div>
<!-- /wp:group -->
<?php endif; ?>
</div>
<!-- /wp:group --></div>
<!-- /wp:bookster/single-service -->
