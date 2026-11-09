<?php
namespace Bookster\Engine\FEBlocks;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Scripts\EnqueueLogic;
use Bookster\Engine\Blocks\RecordContext;

/**
 * Booking Button Gutenberg Block
 */
class BookingButtonBlock {
    use SingletonTrait;

    /** @var EnqueueLogic */
    private $enqueue_logic;

    protected function __construct() {
        $this->enqueue_logic = EnqueueLogic::get_instance();

        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_booking_button_scripts' ] );

        add_shortcode( 'bookster_booking_button', [ $this, 'render_booking_button_shortcode' ] );
        add_filter( 'get_block_type_uses_context', [ $this, 'core_button_uses_record_ids' ], 10, 2 );
        add_filter( 'render_block_core/button', [ $this, 'write_manual_button_ids' ], 10, 3 );
    }

    /**
     * @param string[]       $uses_context
     * @param \WP_Block_Type $block_type
     * @return string[]
     */
    public function core_button_uses_record_ids( $uses_context, $block_type ) {
        if ( 'core/button' !== $block_type->name ) {
            return $uses_context;
        }
        return array_values( array_unique( array_merge( (array) $uses_context, [ 'bookster/serviceId', 'bookster/agentId', 'bookster/locationId' ] ) ) );
    }

    /**
     * A core Button with the `bookster-booking-button` class opens the booking form too; in a collection card it books
     * the card's record, like the Booking Button block.
     *
     * @param string    $content
     * @param array     $parsed_block
     * @param \WP_Block $block
     */
    public function write_manual_button_ids( $content, $parsed_block, $block ) {
        if ( ! $block instanceof \WP_Block || ! preg_match( '/(^|\s)bookster-booking-button(\s|$)/', (string) ( $parsed_block['attrs']['className'] ?? '' ) ) ) {
            return $content;
        }
        return RecordContext::write_ids( $content, $block, 'bookster-booking-button' );
    }

    public function render_booking_button_block( $attributes, $content, $block ) {
        $binding = $block->parsed_block['attrs']['metadata']['bindings']['text'] ?? null;
        if ( is_array( $binding ) ) {
            $saved_text = (string) ( $block->parsed_block['attrs']['text'] ?? '' );
            $label      = (string) ( $attributes['text'] ?? '' );
            // WordPress < 6.9 cannot bind this block, so its label is resolved here; a card title still needs the name.
            if ( ! function_exists( 'get_block_bindings_supported_attributes' ) ) {
                $label = self::bound_label( $binding, $block ) ?? $label;
            }
            if ( $label !== $saved_text ) {
                $content = self::write_label( $content, $label );
            }
        }
        $content = RecordContext::write_ids( $content, $block, 'wp-block-bookster-booking-button' );
        return apply_filters( 'bookster_booking_button_block_content', $content, $attributes, $block );
    }

    /**
     * @param array     $binding `{ source, args }` from the block's `metadata.bindings.text`.
     * @param \WP_Block $block
     */
    private static function bound_label( array $binding, \WP_Block $block ): ?string {
        $source = get_block_bindings_source( (string) ( $binding['source'] ?? '' ) );
        if ( ! $source ) {
            return null;
        }
        $value = $source->get_value( (array) ( $binding['args'] ?? [] ), $block, 'text' );
        return null === $value ? null : (string) $value;
    }

    /**
     * WordPress resolves a bound `text` into the attributes but only rewrites saved markup for attributes read from it,
     * which `text` is not. The label lives in the button and in `data-button-props`, which the front end renders from.
     *
     * @param string $content
     * @param string $label   HTML from the binding source. Bookster sources escape it; another plugin's may not,
     *                        and core only filters rich-text bindings it writes itself.
     */
    private static function write_label( string $content, string $label ): string {
        $label = wp_kses_post( $label );
        if ( '' === trim( $label ) ) {
            return $content;
        }
        $content = (string) preg_replace( '/(<button\b[^>]*>).*?(<\/button>)/s', '${1}' . addcslashes( $label, '\\$' ) . '${2}', $content, 1 );

        $tag_processor = new \WP_HTML_Tag_Processor( $content );
        if ( $tag_processor->next_tag( [ 'class_name' => 'wp-block-bookster-booking-button' ] ) ) {
            // Objects, not arrays: an empty `style` must stay `{}` for React.
            $props = json_decode( (string) $tag_processor->get_attribute( 'data-button-props' ) );
            if ( is_object( $props ) ) {
                $props->children = wp_specialchars_decode( $label, ENT_QUOTES );
                $tag_processor->set_attribute( 'data-button-props', wp_json_encode( $props ) );
                $content = $tag_processor->get_updated_html();
            }
        }
        return $content;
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
