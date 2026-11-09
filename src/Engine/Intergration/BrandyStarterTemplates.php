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
        if ( str_starts_with( (string) get_option( 'brandy_current_niche', '' ), 'bookster-' ) ) {
            add_filter( 'wp_nav_menu_objects', [ \Bookster\Sites\ClinicNicheSetup::class, 'unmark_section_links' ] );
        }
    }

    public function register_sites( $loader ) {

        $loader->register_niche( \Bookster\Sites\PetCareNicheSetup::get_instance() );
        $loader->register_niche( \Bookster\Sites\FitnessGymYogaNicheSetup::get_instance() );
        $loader->register_niche( \Bookster\Sites\ClinicNicheSetup::get_instance() );
        $loader->register_niche( \Bookster\Sites\SpaNicheSetup::get_instance() );
        $loader->register_niche( \Bookster\Sites\SportNicheSetup::get_instance() );
        $loader->register_niche( \Bookster\Sites\TutorNicheSetup::get_instance() );
    }
}
