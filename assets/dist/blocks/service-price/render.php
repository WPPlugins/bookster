<?php
/**
 * @var array $attributes The block attributes.
 * @var string $content The block default content.
 * @var WP_Block $block The block instance.
 */
use Bookster\Services\PaymentService;
use Bookster\Services\QueryCacheService;

$cache_service = QueryCacheService::get_instance();
$payment_service  = PaymentService::get_instance();
if (!isset($block->context['bookster/serviceId'])){
    return '';
}

$query_id = $block->context['bookster/queryId'] ?? null;

$data = $cache_service->get_service($block->context['bookster/serviceId'], $query_id);
if ( ! $data ) {
    return '';
}

echo sprintf(
    '<div %1$s>
        <span class="bookster-price-amount">
            <span class="bookster-price-currency-symbol">%2$s</span>
        </span>
	</div>',
    get_block_wrapper_attributes(), 
    esc_html(  $payment_service->format_price($data->attributes['price']))
);

?>
