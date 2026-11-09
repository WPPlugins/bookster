<?php
/**
 * Title: Agent Card
 * Slug: bookster/agent-card
 * Categories: bookster, team
 * Block Types: bookster/agent-collection
 * Description: A grid of agent cards: photo with badges, name, job title and tags, a booking button and a link to the agent's page.
 * Keywords: bookster, agent, staff, team, card, grid, booking
 * Viewport Width: 1200
 */

?>
<!-- wp:bookster/agent-collection {"displayLayout":{"layout":"grid","columns":3},"align":"wide","className":"bookster-cards"} -->
<div class="wp-block-bookster-agent-collection alignwide bookster-cards"><!-- wp:bookster/agent-template -->
<?php require __DIR__ . '/parts/agent-card-item.php'; ?>
<!-- /wp:bookster/agent-template --></div>
<!-- /wp:bookster/agent-collection -->
