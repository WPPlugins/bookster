<?php
/**
 * @var array $attributes The block attributes.
 * @var string $content The block default content.
 * @var WP_Block $block The block instance.
 */

use Bookster\Engine\Blocks\CollectionFilterPairs;
use Bookster\Services\QueryCacheService;

$query_id = CollectionFilterPairs::get_instance()->paired_query_id( $attributes['queryId'] ?? 'services-0' );
if ( CollectionFilterPairs::get_instance()->is_hand_picked( $query_id ) ) {
    return;
}

// "This agent's categories": the agent from a Single Agent block or the agent page; without one, every category.
$agent_id = 'agent' === ( $attributes['categoryScope'] ?? 'all' ) ? (int) ( $block->context['bookster/agentId'] ?? 0 ) : 0;

// A category with nothing for the collection to list would show an empty grid.
$listed     = array_flip(
    array_map(
        function( $service ) {
            return (int) $service->service_category_id;
        },
        QueryCacheService::get_instance()->get_services( 'service-collection-filter', 0, 0, [], $agent_id )
    )
);
$categories = array_filter(
    QueryCacheService::get_instance()->get_service_categories(),
    function( $category ) use ( $listed ) {
        return isset( $listed[ (int) $category->attributes['service_category_id'] ] );
    }
);
if ( empty( $categories ) ) {
    return;
}

$namespace = 'bookster/service-collection-filter';

// No pill is active until one is picked: the collection lists all services by default.
$selected_category_id = (int) ( $_GET[ "query-{$query_id}-category" ] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

wp_interactivity_state(
    $namespace,
    [ 'selectedCategoryId' => $selected_category_id ]
);

$items = '';
foreach ( $categories as $category ) {
    $category_id = (int) $category->attributes['service_category_id'];
    $items      .= sprintf(
        '<li %1$s><button type="button" class="bookster-service-collection-filter__item%2$s" data-wp-on--click="actions.selectCategory" data-wp-class--is-active="state.isActive" data-wp-bind--disabled="state.isLoading">%3$s</button></li>',
        wp_interactivity_data_wp_context( [ 'categoryId' => $category_id, 'queryId' => $query_id ] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        $selected_category_id === $category_id ? ' is-active' : '',
        esc_html( $category->attributes['name'] )
    );
}

echo sprintf(
    '<div %1$s data-wp-interactive="%2$s"><ul class="bookster-service-collection-filter__list" data-wp-class--is-loading="state.isLoading">%3$s</ul></div>',
    get_block_wrapper_attributes(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    esc_attr( $namespace ),
    $items // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
);
