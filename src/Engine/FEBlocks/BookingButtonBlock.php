<?php
namespace Bookster\Engine\FEBlocks;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Scripts\EnqueueLogic;

/**
 * Booking Button Gutenberg Block
 */
class BookingButtonBlock {
    use SingletonTrait;

    /** @var EnqueueLogic */
    private $enqueue_logic;

    protected function __construct() {
        $this->enqueue_logic = EnqueueLogic::get_instance();

        add_action( 'init', [ $this, 'register_booking_button_block' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_booking_button_scripts' ] );

        add_shortcode( 'bookster_booking_button', [ $this, 'render_booking_button_shortcode' ] );
    }

    public function register_booking_button_block() {
        register_block_type(
            BOOKSTER_PLUGIN_PATH . 'assets/dist/blocks/booking-button/block.json',
            [
                'render_callback' => [ $this, 'render_booking_button_block' ],
            ]
        );
    }

    public function render_booking_button_block( $attributes, $content, $block ) {
        // Enqueue styles and localized data
        return apply_filters( 'bookster_booking_button_block_content', $content, $attributes, $block );
    }

    /**
     * @param array $shortcode_attributes
     */
    public function render_booking_button_shortcode( $shortcode_attributes ) {
        $shortcode_attributes = shortcode_atts(
            BookingFormBlock::get_instance()->get_default_attributes(),
            BookingFormBlock::get_instance()->cast_block_attributes( $shortcode_attributes ),
            'bookster_booking_button'
        );

        $content = '<div class="bookster-root shortcode-bookster-booking-button"
        data-id="' . esc_attr( uniqid( '', true ) ) . '"
        data-attributes="' . esc_attr( wp_json_encode( $shortcode_attributes ) ) . '">
        </div>';

        return $content;
    }

    public function enqueue_booking_button_scripts() {
        global $post;

        $button_detected = false;
        // Shortcode detected in header — enqueue full module early
        if ( is_a( $post, 'WP_Post' ) ) {
            if ( has_shortcode( $post->post_content, 'bookster_booking_button' ) ) {
                $button_detected = true;
            } elseif ( has_block( 'bookster/booking-button' ) ) {
                $button_detected = true;
            }
        }

        if ( $button_detected ) {
            $this->enqueue_logic->enqueue_block_booking_button();
        } else {
            $this->enqueue_logic->enqueue_block_booking_button_lazy();
        }
    }
}
