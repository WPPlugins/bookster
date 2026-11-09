<?php

namespace Bookster\Sites;

use Bookster\Features\Utils\SingletonTrait;

/**
 * Brandy Sites - Sport Niche Setup
 */
class SportNicheSetup extends \Brandy\Abstracts\AbstractNicheSetup {

    use SingletonTrait;
    use NicheNav;
    use BundledFontsTrait;

    // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod.Found
    protected function __construct() {
        // init_hooks on AbstractNicheSetup class
        parent::__construct();
    }

    public const NICHE_ID = 'bookster-sport';

    public const ROOT_PATH    = BOOKSTER_PLUGIN_PATH . 'src/Sites/sport';
    public const ROOT_URL     = BOOKSTER_PLUGIN_URL . 'src/Sites/sport';
    protected const JSON_FILE = self::ROOT_PATH . '/assets/style.json';

    protected const NICHE_NAME      = 'Bookster Sport';
    protected const NICHE_THUMBNAIL = 'https://demo.wpbookster.com/wp-content/uploads/bookster-assets/templates/sport/thumbnail.webp';
    protected const NICHE_DEMO_URL  = 'https://demo.wpbookster.com/sport';

    protected const HEADERS = [
        'main'     => 'sport_main_header',
        'checkout' => 'sport_checkout_header',
    ];

    protected const FOOTERS = [
        'main'     => 'sport_main_footer',
        'checkout' => 'sport_checkout_footer',
    ];

    protected const NICHE_TAGS = [ 'bookster' ];

    protected static function nav_items(): array {
        return [
            [ __( 'Home', 'bookster' ), '#hero' ],
            [ __( 'Booking', 'bookster' ), '#booking' ],
            [ __( 'Reviews', 'bookster' ), '#testimonial' ],
            [ __( 'Activities', 'bookster' ), '#popular-activities' ],
        ];
    }

    /**
     * @deprecated 1.4.0
     */
    public static function get_niche_data() {
        return [];
    }
}
