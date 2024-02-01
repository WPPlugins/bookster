<?php
namespace Bookster\Engine\FEBlocks;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Engine\Enqueue\EnqueueFacade;
use Bookster\Features\Scripts\ScriptName;
use Bookster\Services\LocalizeService;

/**
 * Booking Button Block
 */
class BookingButtonBlock {
    use SingletonTrait;

    /** @var LocalizeService */
    private $localize_service;

    /** Hooks Initialization */
    protected function __construct() {
        $this->localize_service = LocalizeService::get_instance();

        add_shortcode( 'bookster_booking_button', [ $this, 'render_booking_button_block' ] );
    }

    /**
     * Render block.
     *
     * @param array $block_attributes
     */
    public function render_booking_button_block( $block_attributes ) {
        $block_attributes = shortcode_atts(
            BookingFormBlock::get_instance()->get_default_attributes(),
            BookingFormBlock::get_instance()->cast_block_attributes( $block_attributes ),
            'bookster_booking_button'
        );

        $content = '<div class="bookster-root bookster-mainfe-booking-button"
        data-id="' . esc_attr( uniqid( '', true ) ) . '"
        data-attributes="' . esc_attr( wp_json_encode( $block_attributes ) ) . '">
        </div>';

        $this->enqueue_scripts();
        return $content;
    }

    private function enqueue_scripts() {
        EnqueueFacade::get_instance()->get_bookster_app()->enqueue_script( ScriptName::BLOCK_BOOKING_BUTTON );

        $this->localize_service->localize_public_data( ScriptName::BLOCK_BOOKING_BUTTON );
        $this->localize_service->localize_meta( ScriptName::BLOCK_BOOKING_BUTTON );
        $this->localize_service->localize_addons( ScriptName::BLOCK_BOOKING_BUTTON );
    }
}
