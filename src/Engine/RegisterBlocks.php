<?php
namespace Bookster\Engine;

use Bookster\Engine\Blocks\BlockCollectionTrait;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Scripts\EnqueueLogic;
use Bookster\Services\LocalizeService;
use Bookster\Features\Scripts\ScriptName;
use Bookster\Engine\FEBlocks\BookingButtonBlock;

/**
 * Register Blocks
 *
 * @method static RegisterBlocks get_instance()
 */
class RegisterBlocks {
    use SingletonTrait;
    use BlockCollectionTrait;

    /** @var EnqueueLogic */
    private $enqueue_logic;
    /** @var LocalizeService */
    private $localize_service;

    protected function __construct() {
        $this->enqueue_logic    = EnqueueLogic::get_instance();
        $this->localize_service = LocalizeService::get_instance();

        add_action( 'init', [ $this, 'register_blocks' ] );
        add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_block_editor_assets' ] );
    }

    public function enqueue_block_editor_assets() {
        wp_enqueue_script_module( ScriptName::ES_MODULE_LIBS );
        $this->enqueue_logic->enqueue_classic_scripts_and_localize_meta();
        $this->localize_service->localize_editor_manager_data();
    }

    public function register_blocks() {
        $blocks_path = BOOKSTER_PLUGIN_PATH . 'assets/dist/blocks';
        $this->register_collection( $blocks_path );

        // Re-register booking-button with render_callback to preserve the filter hook.
        unregister_block_type( 'bookster/booking-button' );
        register_block_type(
            $blocks_path . '/booking-button',
            [
                'render_callback' => [ BookingButtonBlock::get_instance(), 'render_booking_button_block' ],
            ]
        );
    }
}
