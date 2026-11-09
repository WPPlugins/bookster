<?php
/**
 * Title: Service Card
 * Slug: bookster/service-card
 * Categories: bookster, services
 * Block Types: bookster/service-collection
 * Description: A grid of service cards: image with badges, name (the booking button), tagline, price, duration and a link to the service's page.
 * Keywords: bookster, service, card, grid, booking
 * Viewport Width: 1200
 */


?>
<!-- wp:bookster/service-collection {"displayLayout":{"layout":"grid","columns":3},"align":"wide","className":"bookster-cards"} -->
<div class="wp-block-bookster-service-collection alignwide bookster-cards"><!-- wp:bookster/service-template -->
<?php require __DIR__ . '/parts/service-card-item.php'; ?>
<!-- /wp:bookster/service-template --></div>
<!-- /wp:bookster/service-collection -->
