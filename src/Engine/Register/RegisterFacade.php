<?php
namespace Bookster\Engine\Register;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Scripts\EnqueueLogic;
use Bookster\Features\Scripts\ScriptLocaleData;
use Bookster\Features\Scripts\ScriptName;

/**
 * Register Facade.
 *
 * @method static RegisterFacade get_instance()
 */
class RegisterFacade {
    use SingletonTrait;

    /** Hooks Initialization */
    protected function __construct() {
        $is_prod = EnqueueLogic::get_instance()->is_prod();

        add_action( 'init', [ $this, 'register_all_assets' ] );
        // After the add-ons' own filters, which build the same data from `entries`.
        add_filter( 'pre_load_script_translations', [ $this, 'use_mo_file_for_script_translations' ], 20, 4 );

        if ( $is_prod && class_exists( '\Bookster\Engine\Register\RegisterProd' ) ) {
            \Bookster\Engine\Register\RegisterProd::get_instance();
        } elseif ( ! $is_prod && class_exists( '\Bookster\Engine\Register\RegisterDev' ) ) {
            \Bookster\Engine\Register\RegisterDev::get_instance();
        }
    }

    public function register_all_assets() {
        wp_register_style( ScriptName::STYLE_BOOKSTER, BOOKSTER_PLUGIN_URL . 'assets/dist/bookster/style.css', [], BOOKSTER_VERSION );
        wp_register_style( ScriptName::STYLE_ADMIN_HIDDEN, BOOKSTER_PLUGIN_URL . 'assets/css/admin-hidden.css', [], BOOKSTER_VERSION );
        wp_register_style( ScriptName::STYLE_RESET_THEME, BOOKSTER_PLUGIN_URL . 'assets/css/reset-theme.css', [], BOOKSTER_VERSION );
        wp_register_style( ScriptName::STYLE_INCLUDE, BOOKSTER_PLUGIN_URL . 'assets/css/include-style.min.css', [], BOOKSTER_VERSION );

        $this->register_libs();
    }

    /**
     * Enqueue all the libraries:
     * decimal, day, hooks, utils, booking, components, icons.
     * Use manifest file to preload all chunk together.
     */
    private function register_libs() {
        $lib_handles   = [];
        $manifest_path = BOOKSTER_PLUGIN_PATH . 'assets/dist/libs/vite-meta/manifest.json';

        if ( file_exists( $manifest_path ) ) {
            $lib_modules = wp_json_file_decode( $manifest_path, [ 'associative' => true ] );

            foreach ( $lib_modules as $filename => $file_metadata ) {
                $handle = '@bookster/' . $file_metadata['file'];
                if ( isset( $file_metadata['isEntry'] ) && $file_metadata['isEntry'] === true ) {
                    $handle = '@bookster/' . $file_metadata['name'];
                }
                wp_register_script_module( $handle, BOOKSTER_PLUGIN_URL . 'assets/dist/libs/' . $file_metadata['file'], [], null );
                $lib_handles[] = [
                    'id'     => $handle,
                    'import' => 'static',
                ];
            }

            wp_register_script_module( ScriptName::ES_MODULE_LIBS, '', $lib_handles, null );

            $lazy_deps = [
                [
                    'id'     => ScriptName::ES_MODULE_LIBS,
                    'import' => 'dynamic',
                ],
                [
                    'id'     => ScriptName::BLOCK_BOOKING_BUTTON,
                    'import' => 'dynamic',
                ],
            ];
            wp_register_script_module(
                ScriptName::LAZY_LOAD_BOOKING_BUTTON,
                BOOKSTER_PLUGIN_URL . 'assets/js/lazy-load-booking-form.js',
                $lazy_deps,
                BOOKSTER_VERSION
            );
        }//end if
    }

    /**
     * Bookster Scripts is split into multiple files.
     * Thus it's not possible to use JSON file for translations.
     *
     * @param string $json_translations
     * @param string $file
     * @param string $handle
     * @param string $domain
     */
    public function use_mo_file_for_script_translations( $json_translations, $file, $handle, $domain ) {
        $all_handles = [
            ScriptName::PAGE_MANAGER,
            ScriptName::PAGE_AGENT,
            ScriptName::PAGE_SETUP_WIZARD,
            ScriptName::BLOCK_BOOKING_BUTTON,
            ScriptName::BLOCK_BOOKING_FORM,
            ScriptName::BLOCK_CUSTOMER_DASHBOARD,
        ];

        $is_core_module = 'bookster' === $domain && in_array( $handle, $all_handles, true );
        $is_addon_data  = null !== $json_translations && 0 === strpos( $domain, 'bookster-' );
        if ( ! $is_core_module && ! $is_addon_data ) {
            return $json_translations;
        }

        $messages = array_merge(
            [
                '' => [
                    'domain' => 'messages',
                ],
            ],
            ScriptLocaleData::for_domain( $domain )
        );

        return wp_json_encode(
            [
                'domain'      => 'messages',
                'locale_data' => [
                    'messages' => $messages,
                ],
            ]
        );
    }
}
