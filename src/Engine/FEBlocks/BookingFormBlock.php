<?php
namespace Bookster\Engine\FEBlocks;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Scripts\EnqueueLogic;

/**
 * Booking Form Gutenberg Block
 *
 * @method static BookingFormBlock get_instance()
 */
class BookingFormBlock {
    use SingletonTrait;

    /** @var EnqueueLogic */
    private $enqueue_logic;

    protected function __construct() {
        $this->enqueue_logic = EnqueueLogic::get_instance();

        add_action( 'init', [ $this, 'register_custom_booking_form_block' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_booking_form_scripts' ] );

        add_shortcode( 'bookster_booking_form', [ $this, 'render_booking_form_shortcode' ] );
    }

    public function register_custom_booking_form_block() {
        register_block_type(
            BOOKSTER_PLUGIN_PATH . 'assets/dist/blocks/booking-form/block.json',
            [
                'render_callback' => [ $this, 'render_booking_form_block' ],
            ]
        );
    }

    public function render_booking_form_block( $attributes, $content, $block ) {
        // Enqueue styles and localized data
        return $content;
    }

    /**
     * Render shortcode.
     *
     * @param array $shortcode_attributes
     */
    public function render_booking_form_shortcode( $shortcode_attributes ) {
        $shortcode_attributes = shortcode_atts(
            $this->get_default_attributes(),
            $this->cast_block_attributes( $shortcode_attributes ),
            'bookster_booking_form'
        );

        $content = '<div class="bookster-root shortcode-bookster-booking-form"
        style="min-height: 42rem; height: 42rem; margin-left: auto; margin-right: auto;"
        data-id="' . esc_attr( uniqid( '', true ) ) . '"
        data-attributes="' . esc_attr( wp_json_encode( $shortcode_attributes ) ) . '">
        </div>';

        return $content;
    }

    public function enqueue_booking_form_scripts() {
        global $post;

        $form_detected = false;
        // Shortcode detected in header — enqueue full module early
        if ( is_a( $post, 'WP_Post' ) ) {
            if ( has_shortcode( $post->post_content, 'bookster_booking_form' ) ) {
                $form_detected = true;
            } elseif ( has_block( 'bookster/booking-form' ) ) {
                $form_detected = true;
            }
        }

        if ( $form_detected ) {
            $this->enqueue_logic->enqueue_block_booking_form();
        }
    }

    public function get_default_attributes() {
        return [
            'include_service_ids' => null,
            'include_agent_ids'   => null,
            'button_text'         => __( 'Book Now', 'bookster' ),
        ];
    }

    /**
     * @param array $block_attributes
     */
    public function cast_block_attributes( $block_attributes = [] ) {
        if ( '' === $block_attributes ) {
            return [];
        }
        if ( isset( $block_attributes['include_service_ids'] ) ) {
            $block_attributes['include_service_ids'] = array_map( 'intval', explode( ',', $block_attributes['include_service_ids'] ) );
        }
        if ( isset( $block_attributes['include_agent_ids'] ) ) {
            $block_attributes['include_agent_ids'] = array_map( 'intval', explode( ',', $block_attributes['include_agent_ids'] ) );
        }

        return $block_attributes;
    }
}
