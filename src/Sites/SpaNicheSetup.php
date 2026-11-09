<?php

namespace Bookster\Sites;

use Bookster\Features\Utils\SingletonTrait;

/**
 * Brandy Sites - Spa Niche Setup
 */
class SpaNicheSetup extends \Brandy\Abstracts\AbstractNicheSetup {

    use SingletonTrait;
    use NicheNav;
    use BundledFontsTrait;

    // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod.Found
    protected function __construct() {
        // init_hooks on AbstractNicheSetup class
        parent::__construct();
    }

    public const NICHE_ID = 'bookster-spa';

    public const ROOT_PATH    = BOOKSTER_PLUGIN_PATH . 'src/Sites/spa';
    public const ROOT_URL     = BOOKSTER_PLUGIN_URL . 'src/Sites/spa';
    protected const JSON_FILE = self::ROOT_PATH . '/assets/style.json';

    protected const NICHE_NAME      = 'Bookster Spa';
    protected const NICHE_THUMBNAIL = 'https://demo.wpbookster.com/wp-content/uploads/bookster-assets/templates/spa/thumbnail.webp';
    protected const NICHE_DEMO_URL  = 'https://demo.wpbookster.com/spa';

    protected const HEADERS = [
        'main'     => 'spa_main_header',
        'checkout' => 'spa_checkout_header',
    ];

    protected const FOOTERS = [
        'main'     => 'spa_main_footer',
        'checkout' => 'spa_checkout_footer',
    ];

    protected const NICHE_TAGS = [ 'bookster' ];

    protected static function nav_items(): array {
        return [
            [ __( 'Home', 'bookster' ), '#hero' ],
            [ __( 'Our Services', 'bookster' ), '#services-list' ],
            [ __( 'Our Therapists', 'bookster' ), '#therapists' ],
            [ __( 'Journal', 'bookster' ), '#journal' ],
            [ __( 'Contact Us', 'bookster' ), '#hours-map' ],
        ];
    }

    /**
     * @deprecated 1.4.0
     */
    public static function get_niche_data() {
        return [];
    }
}
