<?php
namespace Bookster\Engine\FEBlocks;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Scripts\EnqueueLogic;
use Bookster\Features\RecordPages\RecordPage;
use Bookster\Engine\Blocks\RecordContext;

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

        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_booking_form_scripts' ] );
        add_filter( 'render_block_bookster/booking-form', [ $this, 'render_booking_form_block' ], 10, 3 );

        add_shortcode( 'bookster_booking_form', [ $this, 'render_booking_form_shortcode' ] );
    }

    /**
     * The block's markup is static, so the records from context are passed to JS as data attributes.
     *
     * @param string    $content
     * @param array     $parsed_block
     * @param \WP_Block $block
     */
    public function render_booking_form_block( $content, $parsed_block, $block ) {
        $content  = RecordContext::write_ids( $content, $block, 'wp-block-bookster-booking-form' );
        $agent_id = (int) ( $block->context['bookster/agentId'] ?? 0 );
        if ( ! $agent_id ) {
            return $content;
        }

        $tag_processor = new \WP_HTML_Tag_Processor( $content );
        if ( $tag_processor->next_tag( [ 'class_name' => 'wp-block-bookster-booking-form' ] ) ) {
            $tag_processor->set_attribute( 'data-attributes', wp_json_encode( [ 'include_agent_ids' => [ $agent_id ] ] ) );
        }
        return $tag_processor->get_updated_html();
    }

    /**
     * Render shortcode.
     *
     * @param array $shortcode_attributes
     */
    public function render_booking_form_shortcode( $shortcode_attributes ) {
        $height               = self::shortcode_height( $shortcode_attributes );
        $shortcode_attributes = shortcode_atts(
            $this->get_default_attributes(),
            $this->cast_block_attributes( $shortcode_attributes ),
            'bookster_booking_form'
        );

        $content = '<div class="bookster-root shortcode-bookster-booking-form"
        style="min-height: ' . esc_attr( $height ) . '; height: ' . esc_attr( $height ) . '; margin-left: auto; margin-right: auto;"
        data-id="' . esc_attr( uniqid( '', true ) ) . '"
        data-attributes="' . esc_attr( wp_json_encode( $shortcode_attributes ) ) . '">
        </div>';

        return $content;
    }

    /**
     * The shortcode's `height` in pixels, like the block's Height; 42rem without one or with a value that isn't a
     * positive number up to 10000. Below 600px screen width the form takes its content height instead (bookster.css).
     *
     * @param array|string $shortcode_attributes A shortcode with no attributes passes ''.
     */
    public static function shortcode_height( $shortcode_attributes ): string {
        $height = is_array( $shortcode_attributes ) ? ( $shortcode_attributes['height'] ?? '' ) : '';
        if ( ! is_numeric( $height ) || ! is_finite( (float) $height ) || (float) $height <= 0 || (float) $height > 10000 ) {
            return '42rem';
        }
        return (int) round( (float) $height ) . 'px';
    }

    public function enqueue_booking_form_scripts() {
        global $post;

        $form_detected = false;
        // Shortcode detected in header — enqueue full module early
        // Record page templates hold the form, not post_content.
        if ( RecordPage::is_record_page() ) {
            $form_detected = true;
        } elseif ( is_a( $post, 'WP_Post' ) ) {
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
