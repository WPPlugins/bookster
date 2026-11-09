<?php
namespace Bookster\Sites;

use Bookster\Features\Utils\SingletonTrait;

/**
 * Brandy Sites - Fitness Gym Yoga Niche Setup
 */
class FitnessGymYogaNicheSetup extends \Brandy\Abstracts\AbstractNicheSetup {
    use SingletonTrait;
    use NicheNav;
    use BundledFontsTrait;

    // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod.Found
    protected function __construct() {
        // init_hooks on AbstractNicheSetup class
        parent::__construct();
    }

    public const NICHE_ID = 'bookster-fitness-gym-yoga';

    public const ROOT_PATH    = BOOKSTER_PLUGIN_PATH . 'src/Sites/fitness-gym-yoga';
    public const ROOT_URL     = BOOKSTER_PLUGIN_URL . 'src/Sites/fitness-gym-yoga';
    protected const JSON_FILE = self::ROOT_PATH . '/assets/style.json';

    protected const NICHE_NAME      = 'Bookster Fitness Gym Yoga';
    protected const NICHE_THUMBNAIL = 'https://demo.wpbookster.com/wp-content/uploads/bookster-assets/templates/fitness-gym-yoga/thumbnail.webp';
    protected const NICHE_DEMO_URL  = 'https://demo.wpbookster.com/fitness/';

    protected const HEADERS = [
        'main'     => 'fitness_gym_yoga_main_header',
        'checkout' => 'fitness_gym_yoga_checkout_header',
    ];

    protected const FOOTERS = [
        'main'     => 'fitness_gym_yoga_main_footer',
        'checkout' => 'fitness_gym_yoga_checkout_footer',
    ];

    protected const NICHE_TAGS = [ 'bookster' ];

    protected static function nav_items(): array {
        return [
            [ __( 'Home', 'bookster' ), '#hero' ],
            [ __( 'Trainers', 'bookster' ), '#trainers' ],
            [ __( 'Locations', 'bookster' ), '#locations' ],
            [ __( 'Classes', 'bookster' ), '#booking' ],
            [ __( 'Blog', 'bookster' ), '#blog' ],
        ];
    }

    /**
     * @deprecated 1.4.0
     */
    public static function get_niche_data() {
        return [];
    }
}
