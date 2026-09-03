<?php
namespace Bookster\Engine\FEBlocks;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Scripts\EnqueueLogic;

/**
 * Customer Dashboard Gutenberg Block
 */
class CustomerDashboardBlock {
    use SingletonTrait;

    /** @var EnqueueLogic */
    private $enqueue_logic;

    protected function __construct() {
        $this->enqueue_logic = EnqueueLogic::get_instance();

        add_action( 'init', [ $this, 'register_custom_button_block' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_customer_dashboard_scripts' ] );

        add_shortcode( 'bookster_customer_dashboard', [ $this, 'render_customer_dashboard_shortcode' ] );
    }

    public function register_custom_button_block() {
        register_block_type(
            BOOKSTER_PLUGIN_PATH . 'assets/dist/blocks/customer-dashboard/block.json',
            [
                'render_callback' => [ $this, 'render_customer_dashboard_block' ],
            ]
        );
    }

    public function render_customer_dashboard_block( $attributes, $content, $block ) {
        // Enqueue styles and localized data
        return $content;
    }

    /**
     * Render block.
     *
     * @param array $block_attributes
     */
    public function render_customer_dashboard_shortcode( $block_attributes ) {
        $block_attributes = shortcode_atts(
            $this->get_default_attributes(),
            $this->cast_block_attributes( $block_attributes ),
            'bookster_customer_dashboard'
        );

        $content = '<div class="bookster-root shortcode-bookster-customer-dashboard"
            style="min-height: 640px; min-width: 800px; max-width: 1152px; margin-left: auto; margin-right: auto;"
            data-id="' . esc_attr( uniqid( '', true ) ) . '"
            data-attributes="' . esc_attr( wp_json_encode( $block_attributes ) ) . '">
        </div>';

        return $content;
    }

    public function enqueue_customer_dashboard_scripts() {
        global $post;

        $dashboard_detected = false;
        // Shortcode detected in header — enqueue full module early
        if ( is_a( $post, 'WP_Post' ) ) {
            if ( has_shortcode( $post->post_content, 'bookster_customer_dashboard' ) ) {
                $dashboard_detected = true;
            } elseif ( has_block( 'bookster/customer-dashboard' ) ) {
                $dashboard_detected = true;
            }
        }

        if ( $dashboard_detected ) {
            $this->enqueue_logic->enqueue_block_customer_dashboard();
        }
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
}
