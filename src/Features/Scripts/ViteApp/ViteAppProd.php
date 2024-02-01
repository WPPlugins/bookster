<?php
namespace Bookster\Features\Scripts\ViteApp;

/** Vite App in Production */
class ViteAppProd extends ViteApp {
    /** @var array json content */
    protected $manifest = [];
    /** @var array script name as key, bool as value */
    protected $enqueued_entries = [];

    public function register_scripts( array $script_names ) {
        $css_files = [];

        foreach ( $script_names as $script_name ) {
            /** @var ViteEntry */
            $entry = $this->entries[ $script_name ];

            $entry_options = $this->get_module_options( $entry->src );
            wp_register_script( $script_name, $this->base_url . $entry_options['file'], $entry->deps, BOOKSTER_VERSION, false );

            if ( isset( $entry_options['css'] ) ) {
                foreach ( $entry_options['css'] as $file ) {
                    $css_files[ $file ] = true;
                }
            }
            if ( isset( $entry_options['imports'] ) ) {
                foreach ( $entry_options['imports'] as $import_key ) {
                    $import_module_opt = $this->get_module_options( $import_key );

                    if ( isset( $import_module_opt['css'] ) ) {
                        foreach ( $import_module_opt['css'] as $file ) {
                            $css_files[ $file ] = true;
                        }
                    }
                }
            }
        }//end foreach

        foreach ( $css_files as $css_file => $bool ) {
            wp_register_style( 'bookster/style/' . $css_file, $this->base_url . $css_file, [], BOOKSTER_VERSION );
        }
    }

    public function enqueue_script( string $script_name ) {
        if ( isset( $this->enqueued_entries[ $script_name ] ) ) {
            return;
        }

        /** @var ViteEntry */
        $entry     = $this->entries[ $script_name ];
        $css_files = [];

        $entry_options = $this->get_module_options( $entry->src );
        wp_enqueue_script( $script_name, $this->base_url . $entry_options['file'], $entry->deps, BOOKSTER_VERSION, false );

        if ( isset( $entry_options['css'] ) ) {
            foreach ( $entry_options['css'] as $file ) {
                $css_files[ $file ] = true;
            }
        }
        if ( isset( $entry_options['imports'] ) ) {
            foreach ( $entry_options['imports'] as $import_key ) {
                $import_module_opt = $this->get_module_options( $import_key );

                if ( isset( $import_module_opt['css'] ) ) {
                    foreach ( $import_module_opt['css'] as $file ) {
                        $css_files[ $file ] = true;
                    }
                }
            }
        }

        foreach ( $css_files as $css_file => $bool ) {
            wp_enqueue_style( 'bookster/style/' . $css_file, $this->base_url . $css_file, [], BOOKSTER_VERSION );
        }

        $this->enqueued_entries[ $script_name ] = true;
    }

    protected function get_module_options( string $entry_src ) {
        $manifest = $this->get_manifest();
        return $manifest[ $entry_src ];
    }

    protected function get_manifest() {
        $this->load_manifest();
        return $this->manifest;
    }

    protected function load_manifest() {
        if ( ! empty( $this->manifest ) ) {
            return;
        }

        global $wp_filesystem;
        require_once ABSPATH . '/wp-admin/includes/file.php';
        WP_Filesystem();

        $content        = $wp_filesystem->get_contents( $this->base_path . 'manifest.json' );
        $this->manifest = json_decode( $content, true );
    }
}
