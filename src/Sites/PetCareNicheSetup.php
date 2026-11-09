<?php

namespace Bookster\Sites;

use Bookster\Features\Utils\SingletonTrait;

/**
 * Brandy Sites - Pet Care Niche Setup
 */
class PetCareNicheSetup extends \Brandy\Abstracts\AbstractNicheSetup {

    use SingletonTrait;
    use NicheNav;
    use BundledFontsTrait;

    // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod.Found
    protected function __construct() {
        // init_hooks on AbstractNicheSetup class
        parent::__construct();
    }

    public const NICHE_ID = 'bookster-pet';

    public const ROOT_PATH    = BOOKSTER_PLUGIN_PATH . 'src/Sites/pet-care';
    public const ROOT_URL     = BOOKSTER_PLUGIN_URL . 'src/Sites/pet-care';
    protected const JSON_FILE = self::ROOT_PATH . '/assets/style.json';

    protected const NICHE_NAME      = 'Bookster Pet Care';
    protected const NICHE_THUMBNAIL = 'https://demo.wpbookster.com/wp-content/uploads/bookster-assets/templates/pet-care/thumbnail.webp';
    protected const NICHE_DEMO_URL  = 'https://demo.wpbookster.com/pet-care';

    protected const HEADERS = [
        'main'     => 'pet_main_header',
        'checkout' => 'pet_checkout_header',
    ];

    protected const FOOTERS = [
        'main'     => 'pet_main_footer',
        'checkout' => 'pet_checkout_footer',
    ];

    protected const NICHE_TAGS = [ 'bookster' ];

    protected static function nav_items(): array {
        return [
            [ __( 'Home', 'bookster' ), '#hero' ],
            [ __( 'Services', 'bookster' ), '#services' ],
            [ __( 'Reviews', 'bookster' ), '#testimonials' ],
            [ __( 'How it Works', 'bookster' ), '#how-it-works' ],
            [ __( 'Shop', 'bookster' ), '#shop' ],
        ];
    }

    protected static function nav_has_bookings_link(): bool {
        return true;
    }

    /**
     * @deprecated 1.4.0
     */
    public static function get_niche_data() {
        return [];
    }
}
