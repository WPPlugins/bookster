<?php
namespace Bookster\Engine\FEBlocks;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Engine\Enqueue\EnqueueFacade;
use Bookster\Features\Scripts\ScriptName;
use Bookster\Services\LocalizeService;

/**
 * Booking Form Block
 */
class BookingFormBlock {
    use SingletonTrait;

    /** @var LocalizeService */
    private $localize_service;

    /** Hooks Initialization */
    protected function __construct() {
        $this->localize_service = LocalizeService::get_instance();

        add_shortcode( 'bookster_booking_form', [ $this, 'render_booking_form_block' ] );
    }

    /**
     * Render block.
     *
     * @param array $block_attributes
     */
    public function render_booking_form_block( $block_attributes ) {
        $block_attributes = shortcode_atts(
            $this->get_default_attributes(),
            $this->cast_block_attributes( $block_attributes ),
            'bookster_booking_form'
        );

        $content = '<div class="bookster-root bookster-mainfe-booking-form"
        data-id="' . esc_attr( uniqid( '', true ) ) . '"
        data-attributes="' . esc_attr( wp_json_encode( $block_attributes ) ) . '">
        </div>';

        $this->enqueue_scripts();
        return $content;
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

    private function enqueue_scripts() {
        EnqueueFacade::get_instance()->get_bookster_app()->enqueue_script( ScriptName::BLOCK_BOOKING_FORM );

        $this->localize_service->localize_public_data( ScriptName::BLOCK_BOOKING_FORM );
        $this->localize_service->localize_meta( ScriptName::BLOCK_BOOKING_FORM );
        $this->localize_service->localize_addons( ScriptName::BLOCK_BOOKING_FORM );
    }
}
