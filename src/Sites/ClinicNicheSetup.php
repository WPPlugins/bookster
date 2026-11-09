<?php

namespace Bookster\Sites;

use Bookster\Features\Utils\SingletonTrait;

/**
 * Brandy Sites - Clinic Niche Setup
 */
class ClinicNicheSetup extends \Brandy\Abstracts\AbstractNicheSetup {

    use SingletonTrait;
    use NicheNav;
    use BundledFontsTrait;

    // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod.Found
    protected function __construct() {
        // init_hooks on AbstractNicheSetup class
        parent::__construct();
    }

    public const NICHE_ID = 'bookster-clinic';

    public const ROOT_PATH    = BOOKSTER_PLUGIN_PATH . 'src/Sites/clinic';
    public const ROOT_URL     = BOOKSTER_PLUGIN_URL . 'src/Sites/clinic';
    protected const JSON_FILE = self::ROOT_PATH . '/assets/style.json';

    protected const NICHE_NAME      = 'Bookster Clinic';
    protected const NICHE_THUMBNAIL = 'https://demo.wpbookster.com/wp-content/uploads/bookster-assets/templates/clinic/thumbnail.webp';
    protected const NICHE_DEMO_URL  = 'https://demo.wpbookster.com/clinic';

    protected const HEADERS = [
        'main'     => 'clinic_main_header',
        'checkout' => 'clinic_checkout_header',
    ];

    protected const FOOTERS = [
        'main'     => 'clinic_main_footer',
        'checkout' => 'clinic_checkout_footer',
    ];

    protected const NICHE_TAGS = [ 'bookster' ];

    protected static function nav_items(): array {
        return [
            [ __( 'Home', 'bookster' ), '#hero-banner' ],
            [ __( 'Treatments', 'bookster' ), '#services' ],
            [ __( 'Dental Care', 'bookster' ), '#about-us' ],
            [ __( 'Schedule a Consultation', 'bookster' ), '#booking-form' ],
            [ __( 'Results', 'bookster' ), '#testimonials' ],
        ];
    }

    /**
     * @deprecated 1.4.0
     */
    public static function get_niche_data() {
        return [];
    }
}
