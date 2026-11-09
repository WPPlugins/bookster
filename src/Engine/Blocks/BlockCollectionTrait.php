<?php
namespace Bookster\Engine\Blocks;

/**
 * Registers every block of a wp-scripts build from its `blocks-manifest.php`.
 * Used by core, Pro and add-ons that ship blocks.
 */
trait BlockCollectionTrait {

    protected function register_collection( string $blocks_path ) {
        $manifest = $blocks_path . '/blocks-manifest.php';

        // WP 6.8+.
        if ( function_exists( 'wp_register_block_types_from_metadata_collection' ) ) {
            wp_register_block_types_from_metadata_collection( $blocks_path, $manifest );
            return;
        }

        wp_register_block_metadata_collection( $blocks_path, $manifest );
        foreach ( array_keys( require $manifest ) as $block_type ) {
            register_block_type( $blocks_path . "/{$block_type}" );
        }
    }
}
