<?php
namespace Bookster\Engine\FEBlocks;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Engine\Enqueue\EnqueueFacade;
use Bookster\Features\Scripts\ScriptName;
use Bookster\Services\LocalizeService;

/**
 * Customer Dashboard Block
 */
class CustomerDashboardBlock {
    use SingletonTrait;

    /** @var LocalizeService */
    private $localize_service;

    /** Hooks Initialization */
    protected function __construct() {
        $this->localize_service = LocalizeService::get_instance();

        add_shortcode( 'bookster_customer_dashboard', [ $this, 'render_customer_dashboard_block' ] );
    }

    /**
     * Render block.
     *
     * @param array $block_attributes
     */
    public function render_customer_dashboard_block( $block_attributes ) {
        $block_attributes = shortcode_atts(
            $this->get_default_attributes(),
            $this->cast_block_attributes( $block_attributes ),
            'bookster_customer_dashboard'
        );

        $content = '<div class="bookster-root bookster-mainfe-customer-dashboard"
        data-id="' . esc_attr( uniqid( '', true ) ) . '"
        data-attributes="' . esc_attr( wp_json_encode( $block_attributes ) ) . '">
        </div>';

        $this->enqueue_scripts();
        return $content;
    }

    private function get_default_attributes() {
        return [
            'service_ids' => [],
            'agent_ids'   => [],
        ];
    }

    /**
     * @param array $block_attributes
     */
    private function cast_block_attributes( $block_attributes = [] ) {
        if ( '' === $block_attributes ) {
            return [];
        }
        if ( isset( $block_attributes['service_ids'] ) ) {
            $block_attributes['service_ids'] = array_map( 'intval', explode( ',', $block_attributes['service_ids'] ) );
        }
        if ( isset( $block_attributes['agent_ids'] ) ) {
            $block_attributes['agent_ids'] = array_map( 'intval', explode( ',', $block_attributes['agent_ids'] ) );
        }

        return $block_attributes;
    }

    public function enqueue_scripts() {
        EnqueueFacade::get_instance()->get_bookster_app()->enqueue_script( ScriptName::BLOCK_CUSTOMER_DASHBOARD );

        $this->localize_service->localize_public_data( ScriptName::BLOCK_CUSTOMER_DASHBOARD );
        $this->localize_service->localize_meta( ScriptName::BLOCK_CUSTOMER_DASHBOARD );
        $this->localize_service->localize_addons( ScriptName::BLOCK_CUSTOMER_DASHBOARD );
    }
}
