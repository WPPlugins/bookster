<?php

namespace Bookster\Sites;

use Bookster\Features\Utils\SingletonTrait;

/**
 * Brandy Sites - Tutor Niche Setup
 */
class TutorNicheSetup extends \Brandy\Abstracts\AbstractNicheSetup {

    use SingletonTrait;
    use NicheNav;
    use BundledFontsTrait;

    // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod.Found
    protected function __construct() {
        // init_hooks on AbstractNicheSetup class
        parent::__construct();
    }

    public const NICHE_ID = 'bookster-tutor';

    public const ROOT_PATH    = BOOKSTER_PLUGIN_PATH . 'src/Sites/tutor';
    public const ROOT_URL     = BOOKSTER_PLUGIN_URL . 'src/Sites/tutor';
    protected const JSON_FILE = self::ROOT_PATH . '/assets/style.json';

    protected const NICHE_NAME      = 'Bookster Tutor';
    protected const NICHE_THUMBNAIL = 'https://demo.wpbookster.com/wp-content/uploads/bookster-assets/templates/tutor/thumbnail.webp';
    protected const NICHE_DEMO_URL  = 'https://demo.wpbookster.com/tutor';

    protected const HEADERS = [
        'main'     => 'tutor_main_header',
        'checkout' => 'tutor_checkout_header',
    ];

    protected const FOOTERS = [
        'main'     => 'tutor_main_footer',
        'checkout' => 'tutor_checkout_footer',
    ];

    protected const NICHE_TAGS = [ 'bookster' ];

    protected static function nav_items(): array {
        return [
            [ __( 'Home', 'bookster' ), '#hero' ],
            [ __( 'About Us', 'bookster' ), '#about-stats' ],
            [ __( 'Courses', 'bookster' ), '#our-courses' ],
            [ __( 'Programs', 'bookster' ), '#programs' ],
            [ __( 'Reviews', 'bookster' ), '#testimonial' ],
            [ __( 'Subjects', 'bookster' ), '#topic-tags' ],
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
