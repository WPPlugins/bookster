<?php
/**
 * Classic Theme Fallback — Single Service Page
 *
 * @package           Bookster
 *
 * Block themes use the block template system instead (single-bookster_service.html).
 * This file is only loaded when a classic theme provides no single-bookster_service.php.
 */

get_header();
?>
<main id="primary" class="site-main" style="box-sizing:border-box;max-width:1200px;margin-inline:auto;padding:32px 16px">
<?php
while ( have_posts() ) :
    the_post();
    echo do_blocks( '<!-- wp:pattern {"slug":"bookster/service-details"} /-->' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- block markup.
endwhile;
?>
</main>
<?php
get_footer();
