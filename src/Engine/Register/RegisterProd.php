<?php
namespace Bookster\Engine\Register;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Scripts\ScriptName;

/** Register in Production Mode */
class RegisterProd {
    use SingletonTrait;

    /** Hooks Initialization */
    protected function __construct() {
        add_action( 'init', [ $this, 'register_entry_scripts' ] );
    }

    public function register_entry_scripts() {
        $core_deps     = [ ScriptName::ES_MODULE_LIBS ];
        $valid_entries = [ ScriptName::PAGE_MANAGER, ScriptName::PAGE_AGENT, ScriptName::PAGE_SETUP_WIZARD, ScriptName::BLOCK_BOOKING_BUTTON, ScriptName::BLOCK_BOOKING_FORM, ScriptName::BLOCK_CUSTOMER_DASHBOARD ];
        $manifest_path = BOOKSTER_PLUGIN_PATH . 'assets/dist/bookster/vite-meta/manifest.json';

        if ( file_exists( $manifest_path ) ) {
            $bookster_entry_modules = wp_json_file_decode( $manifest_path, [ 'associative' => true ] );

            foreach ( $bookster_entry_modules as $filename => $file_metadata ) {
                if ( isset( $file_metadata['isEntry'] ) && $file_metadata['isEntry'] === true && isset( $file_metadata['name'] ) && isset( $file_metadata['file'] ) ) {
                    $handle = '@bookster/' . $file_metadata['name'];
                    if ( in_array( $handle, $valid_entries, true ) ) {
                        $deps = apply_filters( 'bookster_scripts_module_dependencies', $core_deps, $handle );
                        wp_register_script_module( $handle, BOOKSTER_PLUGIN_URL . 'assets/dist/bookster/' . $file_metadata['file'], $deps, null );
                        // wp_set_script_translations( $handle, 'bookster', BOOKSTER_PLUGIN_PATH . 'languages' );
                        if ( function_exists( 'wp_set_script_module_translations' ) ) {
                            wp_set_script_module_translations( $handle, 'bookster', BOOKSTER_PLUGIN_PATH . 'languages' );
                        }
                    }
                }
            }
        }
    }
}
