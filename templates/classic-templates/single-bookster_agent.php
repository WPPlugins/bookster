<?php
/**
 * Classic Theme Fallback — Single Agent Booking Page
 *
 * @package           Bookster
 *
 * Block themes use the block template system instead (single-bookster_agent.html).
 * This file is only loaded when a classic theme provides no single-bookster_agent.php.
 */

get_header();
?>
<main id="primary" class="site-main" style="box-sizing:border-box;max-width:1200px;margin-inline:auto;padding:32px 16px">
<?php
while ( have_posts() ) :
    the_post();
    echo do_blocks( '<!-- wp:pattern {"slug":"bookster/agent-details"} /-->' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
endwhile;
?>
</main>
<?php
get_footer();
