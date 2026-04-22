<?php
namespace Bookster\Sites;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\SettingsService;

/**
 * Brandy Sites - Fitness Gym Yoga Niche Setup
 */
class FitnessGymYogaNicheSetup extends \Brandy\Abstracts\AbstractNicheSetup {
    use SingletonTrait;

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
    protected const NICHE_THUMBNAIL = 'https://demo.wpbookster.com/wp-content/uploads/2026/03/fitness.png';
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

    public static function get_primary_menu() {
        $menu_items   = [];
        $menu_items[] = [
            'title'       => __( 'Home', 'bookster' ),
            'status'      => 'publish',
            'object_id'   => brandy_get_home_page_id(),
            'item_object' => 'page',
            'item_type'   => 'post_type',
        ];

        $settings_service           = SettingsService::get_instance();
        $customer_dashboard_page_id = $settings_service->get_permissions_settings()['customer_dashboard_page_id'];
        if ( null !== $customer_dashboard_page_id ) {
            $menu_items[] = [
                'title'       => __( 'Customer Dashboard', 'bookster' ),
                'status'      => 'publish',
                'object_id'   => $customer_dashboard_page_id,
                'item_object' => 'page',
                'item_type'   => 'post_type',
            ];
        } else {
            $menu_items[] = [
                'title'       => __( 'About', 'bookster' ),
                'status'      => 'publish',
                'object_id'   => brandy_get_about_us_page_id(),
                'item_object' => 'page',
                'item_type'   => 'post_type',
            ];
        }

        $menu = [
            'name'      => __( 'Primary menu', 'bookster' ),
            'locations' => [ 'primary-menu', 'header-menu-1' ],
            'items'     => $menu_items,
        ];

        return $menu;
    }

    /**
     * @deprecated 1.4.0
     */
    public static function get_niche_data() {
        return [];
    }
}
