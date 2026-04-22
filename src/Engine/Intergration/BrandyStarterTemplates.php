<?php
namespace Bookster\Engine\Intergration;

use Bookster\Features\Utils\SingletonTrait;

/**
 * Brandy Starter Templates
 */
class BrandyStarterTemplates {
    use SingletonTrait;

    protected function __construct() {
        add_action( 'after_setup_theme', [ $this, 'init' ], 9 );
    }

    public function init() {
        if ( ! defined( 'BRANDY_VERSION' ) ) {
            // TODO: do something on fallback i.e admin_notice
            return;
        }
        add_filter( 'brandy_sites_onload', [ $this, 'register_sites' ] );
    }

    public function register_sites( $loader ) {

        $loader->register_niche( \Bookster\Sites\PetCareNicheSetup::get_instance() );
        $loader->register_niche( \Bookster\Sites\FitnessGymYogaNicheSetup::get_instance() );
    }
}
