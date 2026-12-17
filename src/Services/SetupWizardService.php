<?php
namespace Bookster\Services;

use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Logger;
use Bookster\Features\License\LicenseHelper;
use Bookster\Features\Transfer\IdMap;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AgentModel;
use Bookster\Models\ServiceModel;

/**
 * Setup Wizard Service
 *
 * @method static SetupWizardService get_instance()
 */
class SetupWizardService extends BaseService {

    /** The only settings a template may set: its booking form look. */
    const TEMPLATE_OPTIONS = [ 'bookster_template_settings' ];

    /** Menus the landing page import created and menu items it added, so a retry removes only those. */
    const SAMPLE_MENUS_OPTION = 'bookster_wizard_sample_menus';
    use SingletonTrait;

    /** @var ServicesService */
    private $services_service;
    /** @var SettingsService */
    private $settings_service;
    /** @var AddonsService */
    private $addons_service;


    protected function __construct() {
        $this->services_service = ServicesService::get_instance();
        $this->settings_service = SettingsService::get_instance();
        $this->addons_service   = AddonsService::get_instance();
    }

    /**
     * Get starter directory path for a template
     *
     * @param string $template_id Template ID (e.g., 'pet-care', 'fitness-gym-yoga').
     * @return string Full path to starter directory
     */
    private function get_starter_path( $template_id ) {
        if ( null === $this->get_niche_class_for_template( $template_id ) ) {
            throw new InvalidArgumentException( 'Unknown template.' );
        }
        return BOOKSTER_PLUGIN_PATH . 'src/Sites/' . $template_id . '/';
    }

    /**
     * The template's `site.json`, a Bookster export file (`SiteTransferService::FORMAT`).
     *
     * @param string $template_id
     * @return array|null The file, or null when it is missing or not an export file.
     */
    private function load_site( $template_id ) {
        $file_path = $this->get_starter_path( $template_id ) . 'site.json';
        if ( ! file_exists( $file_path ) ) {
            Logger::log_error( "Template file not found: {$file_path}" );
            return null;
        }

        $data = json_decode( (string) file_get_contents( $file_path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        if ( ! is_array( $data ) || SiteTransferService::FORMAT !== ( $data['format'] ?? null ) || ! is_array( $data['sections'] ?? null ) ) {
            Logger::log_error( "Template file is not a Bookster export: {$file_path}" );
            return null;
        }
        return $data;
    }

    /**
     * Result of one wizard import step. Every step endpoint returns this shape.
     *
     * A step that throws instead rolls back its transaction (see BaseRestController::exec_write),
     * so retrying it is safe.
     *
     * @param string                                   $status   done | failed | skipped.
     * @param string                                   $message  Shown next to the step; why it failed or was skipped.
     * @param int                                      $count    Records created.
     * @param array<array{item:string,message:string}> $errors   Records not imported.
     * @param array<array{item:string,message:string}> $warnings Records imported with changes.
     */
    public static function step( string $status, string $message = '', int $count = 0, array $errors = [], array $warnings = [] ): array {
        return [
            'status'   => $status,
            'message'  => $message,
            'count'    => $count,
            'errors'   => $errors,
            'warnings' => $warnings,
        ];
    }

    /**
     * Import one section of the template's file, as demo data, with the IdMap the run's earlier steps filled, so
     * agents, locations, extras and settings link to the services this run created. A template without the section
     * is skipped; a failing import throws, and its transaction rolls back without touching the kept map.
     *
     * @param string $template_id Template ID (e.g., 'pet-care').
     * @param string $key         Section key (`SiteTransferService::SECTION_KEYS`).
     * @param string $run_id      Sent by the wizard for every step of one import; empty keeps no map.
     */
    private function import_step( string $template_id, string $key, string $run_id ): array {
        $site = $this->load_site( $template_id );
        if ( null === $site || ! is_array( $site['sections'][ $key ] ?? null ) ) {
            return self::step( 'skipped', __( 'This template has nothing to import here.', 'bookster' ) );
        }

        $map_key = '' === $run_id ? '' : 'bookster_wizard_run_' . md5( $run_id );
        $map     = IdMap::from_array( '' === $map_key ? null : get_transient( $map_key ) );

        list( $result, $blocker ) = SiteTransferService::get_instance()->import_section( $key, $site['sections'][ $key ], $map, true );
        if ( SiteTransferService::BLOCKER_PLAN === $blocker ) {
            return self::step( 'skipped', __( 'Template agents need a Pro license.', 'bookster' ) );
        }
        if ( null !== $blocker ) {
            return self::step( 'skipped', __( 'The addon for this step is not active.', 'bookster' ) );
        }

        if ( '' !== $map_key ) {
            set_transient( $map_key, $map->to_array(), DAY_IN_SECONDS );
        }
        $result = $result->to_array();
        return self::step( 'done', '', $result['imported'], $result['errors'], $result['warnings'] );
    }

    /**
     * @param string $template_id Template ID (e.g., 'pet-care').
     * @param string $run_id      See import_step().
     */
    public function import_agents( $template_id, string $run_id = '' ): array {
        return $this->import_step( $template_id, 'agents', $run_id );
    }

    /**
     * @param string $template_id Template ID (e.g., 'pet-care').
     * @param string $run_id      See import_step().
     */
    public function import_services( $template_id, string $run_id = '' ): array {
        return $this->import_step( $template_id, 'services', $run_id );
    }

    /**
     * @param string $template_id Template ID (e.g., 'pet-care').
     * @param string $run_id      See import_step().
     */
    public function import_extras( $template_id, string $run_id = '' ): array {
        // An earlier template's extras would show on this template's services, also when it ships none.
        CleanService::get_instance()->clean_imported_extras();
        return $this->import_step( $template_id, 'extras', $run_id );
    }

    /**
     * @param string $template_id Template ID (e.g., 'pet-care').
     * @param string $run_id      See import_step().
     */
    public function import_locations( $template_id, string $run_id = '' ): array {
        return $this->import_step( $template_id, 'locations', $run_id );
    }

    /**
     * @param string $template_id Template ID (e.g., 'pet-care').
     * @param string $run_id      See import_step().
     */
    public function import_coupons( $template_id, string $run_id = '' ): array {
        return $this->import_step( $template_id, 'coupons', $run_id );
    }

    /**
     * @param string $template_id Template ID (e.g., 'pet-care').
     * @param string $run_id      See import_step().
     */
    public function import_custom_fields( $template_id, string $run_id = '' ): array {
        return $this->import_step( $template_id, 'customFields', $run_id );
    }

    /**
     * The template's booking form look, stored even while its add-on is inactive so it applies once the add-on is
     * activated. Only TEMPLATE_OPTIONS: a template's settings must never replace the merchant's own general,
     * payment or permission settings.
     *
     * @param string $template_id Template ID (e.g., 'pet-care').
     */
    public function import_options( $template_id ): array {
        $this->reset_step_labels();

        $site     = $this->load_site( $template_id );
        $settings = is_array( $site['sections']['settings'] ?? null ) ? $site['sections']['settings'] : [];
        $settings = array_intersect_key( $settings, array_flip( self::TEMPLATE_OPTIONS ) );
        if ( empty( $settings ) ) {
            return self::step( 'skipped', __( 'This template has nothing to import here.', 'bookster' ) );
        }

        foreach ( $settings as $option_name => $option_value ) {
            if ( 'bookster_template_settings' === $option_name ) {
                $option_value = self::with_ring_css_for_old_addon( self::without_theme_preset_for_old_addon( $option_value ) );
            }
            update_option( $option_name, $option_value );
        }
        return self::step( 'done', '', count( $settings ) );
    }

    /**
     * Templates link their brand to a theme color (`theme:<slug>`), which a Booking Template add-on older than
     * that feature reads as blue. For one, the brand is pinned to the linked color's hex on the default preset.
     *
     * @param array $template_settings The template's `bookster_template_settings`.
     * @return array
     */
    public static function without_theme_preset_for_old_addon( $template_settings ) {
        $color  = $template_settings['settingsColor'] ?? [];
        $linked = is_string( $color['presetName'] ?? null ) && str_starts_with( $color['presetName'], 'theme:' );
        $old    = class_exists( 'Bookster_Template\Features\ColorHelper' )
            && ! defined( 'Bookster_Template\Features\ColorHelper::THEME_PRESET_PREFIX' );
        if ( ! $linked || ! $old || empty( $color['themeColor']['hex'] ) ) {
            return $template_settings;
        }

        $template_settings['settingsColor']['presetName']                = 'blue';
        $template_settings['settingsColor']['bindingPalette']['primary'] = [ 'value', $color['themeColor']['hex'] ];
        unset( $template_settings['settingsColor']['themeColor'] );
        return $template_settings;
    }

    /**
     * A Booking Template add-on older than the selected-ring color draws the ring in the active color. A template
     * that picks its own ring, as a fixed hex, gets it back for one through Custom CSS.
     *
     * @param array $template_settings The template's `bookster_template_settings`.
     * @return array
     */
    public static function with_ring_css_for_old_addon( $template_settings ) {
        $color = $template_settings['settingsColor'] ?? [];
        $ring  = $color['templateColors']['selectedRing'] ?? null;
        if ( ! is_array( $ring ) || ! class_exists( 'Bookster_Template\Features\ColorHelper' )
            || method_exists( 'Bookster_Template\Features\ColorHelper', 'readable_colors' )
            || $ring === ( $color['templateColors']['primaryActive'] ?? null ) ) {
            return $template_settings;
        }

        if ( 'binding' === ( $ring[0] ?? null ) ) {
            $ring = $color['bindingPalette'][ $ring[1] ?? '' ] ?? null;
        }
        $hex = is_array( $ring ) && 'value' === ( $ring[0] ?? null ) ? (string) ( $ring[1] ?? '' ) : '';
        if ( ! preg_match( '/^#[0-9a-f]{6}$/i', $hex ) ) {
            return $template_settings;
        }

        $css                                        = (string) ( $template_settings['advanced']['customCss'] ?? '' );
        $template_settings['advanced']['customCss'] = ltrim( $css . "\n[data-selected=true] { outline-color: {$hex} !important; }" );
        return $template_settings;
    }

    /**
     * Back to the default booking form step titles and descriptions: an earlier template's would
     * stay, as no template sets its own. The rest of the merchant's customize settings stay.
     */
    private function reset_step_labels(): void {
        $customize = get_option( SettingsService::CORE_SETTINGS_CUSTOMIZE_OPTION, [] );
        if ( ! is_array( $customize ) || ! isset( $customize['content']['steps'] ) ) {
            return;
        }
        unset( $customize['content']['steps'] );
        update_option( SettingsService::CORE_SETTINGS_CUSTOMIZE_OPTION, $customize );
    }

    /**
     * Install and activate add-ons as one wizard step. Already active add-ons count as done.
     *
     * @param string[] $addon_slugs
     */
    public function install_addons_step( array $addon_slugs ): array {
        if ( empty( $addon_slugs ) ) {
            return self::step( 'skipped' );
        }

        $result = $this->install_and_activate_addons( $addon_slugs );
        if ( empty( $result['failed'] ) ) {
            return self::step( 'done', '', count( $result['installed'] ) );
        }

        $errors = array_map(
            function ( $slug ) {
                return [
                    'item'    => $slug,
                    'message' => __( 'Could not be installed or activated.', 'bookster' ),
                ];
            },
            $result['failed']
        );
        return self::step(
            'failed',
            /* translators: %s: comma-separated add-on slugs */
            sprintf( __( 'Could not install %s.', 'bookster' ), implode( ', ', $result['failed'] ) ),
            count( $result['installed'] ),
            $errors
        );
    }

    /**
     * Ensure the site has at least one service and one agent, so the booking form works
     * whatever the user picked or skipped. Placeholders match the wizard's manual forms.
     *
     * @return int Placeholder records created.
     */
    public function ensure_minimum_records(): int {
        $created = 0;

        if ( 0 === (int) ServiceModel::count() ) {
            $categories_service = ServicesCategoriesService::get_instance();
            $categories         = $categories_service->find_where( [ 'limit' => 1 ] );
            $category           = $categories[0] ?? $categories_service->insert(
                [
                    'name'        => __( 'General', 'bookster' ),
                    'description' => __( 'A default category for services', 'bookster' ),
                ]
            );

            $this->services_service->insert(
                [
                    'service_category_id'     => $category->service_category_id,
                    'name'                    => __( 'Consultation', 'bookster' ),
                    'description'             => __( 'A default service for consultation', 'bookster' ),
                    'price'                   => '50.00',
                    'duration'                => 60,
                    'buffer_before'           => 0,
                    'buffer_after'            => 0,
                    'cover_id'                => null,
                    'gallery_ids'             => null,
                    'visibility'              => 'public',
                    'activated'               => true,
                    'weekly_schedule_enabled' => false,
                    'weekly_schedule'         => null,
                ]
            );
            ++$created;
        }//end if

        if ( 0 === (int) AgentModel::count() ) {
            $user = wp_get_current_user();
            AgentsService::get_instance()->insert(
                [
                    'first_name'              => $user->first_name ? $user->first_name : 'Jane',
                    'last_name'               => $user->last_name ? $user->last_name : 'Doe',
                    'email'                   => $user->user_email ? $user->user_email : 'jane.doe@bookster.com',
                    'phone'                   => '',
                    'priority'                => 0,
                    'visibility'              => 'public',
                    'activated'               => true,
                    'weekly_schedule_enabled' => false,
                    'dayoff_schedule_enabled' => false,
                ]
            );
            ++$created;
        }

        return $created;
    }

    /**
     * Install and activate addons
     *
     * @param string[] $addon_slugs Array of addon slugs.
     * @return array {
     *     @type string[] $installed Array of successfully installed addon slugs
     *     @type string[] $failed    Array of failed addon slugs
     * }
     */
    public function install_and_activate_addons( $addon_slugs ) {
        $installed = [];
        $failed    = [];

        foreach ( $addon_slugs as $addon_slug ) {
            try {
                // Check if already installed
                $plugin_name = $addon_slug . '/' . $addon_slug . '.php';
                if ( ! function_exists( 'is_plugin_active' ) ) {
                    require_once ABSPATH . '/wp-admin/includes/plugin.php';
                }

                if ( ! file_exists( WP_PLUGIN_DIR . '/' . $plugin_name ) ) {
                    // Check if this is an EDD addon (premium)
                    $item_id = LicenseHelper::get_edd_item_id_from_slug( $addon_slug );
                    if ( isset( $item_id ) ) {
                        // Install EDD addon with license verification
                        $result = $this->addons_service->process_edd_plugin_installer( $item_id );
                    } else {
                        // Install free addon from WordPress.org
                        $result = $this->addons_service->process_plugin_installer( $addon_slug );
                    }

                    if ( true !== $result ) {
                        $failed[] = $addon_slug;
                        continue;
                    }
                }

                // Activate the addon
                if ( ! is_plugin_active( $plugin_name ) ) {
                    $activate_result = activate_plugin( $plugin_name );
                    if ( is_wp_error( $activate_result ) ) {
                        $failed[] = $addon_slug;
                        continue;
                    }
                }

                $installed[] = $addon_slug;
            } catch ( \Exception $e ) {
                Logger::log_throwable( $e );
                $failed[] = $addon_slug;
            }//end try
        }//end foreach

        return [
            'installed' => $installed,
            'failed'    => $failed,
        ];
    }

    /**
     * Brandy niche setup class for a template. The classes extend Brandy's own classes, so they
     * may only be loaded once Brandy is active.
     *
     * @param string $template_id Template slug (e.g., 'pet-care').
     * @return string|null Class name, or null when the template has no landing page.
     */
    private function get_niche_class_for_template( $template_id ) {
        $map = [
            'pet-care'         => \Bookster\Sites\PetCareNicheSetup::class,
            'fitness-gym-yoga' => \Bookster\Sites\FitnessGymYogaNicheSetup::class,
            'clinic'           => \Bookster\Sites\ClinicNicheSetup::class,
            'spa'              => \Bookster\Sites\SpaNicheSetup::class,
            'sport'            => \Bookster\Sites\SportNicheSetup::class,
            'tutor'            => \Bookster\Sites\TutorNicheSetup::class,
        ];
        return $map[ $template_id ] ?? null;
    }

    /**
     * Install (if missing) and activate a theme from WordPress.org.
     *
     * @param string $slug Theme slug.
     * @return string Empty on success, else why it failed.
     */
    private function install_and_activate_theme( string $slug ): string {
        if ( get_stylesheet() === $slug ) {
            return '';
        }

        $theme = wp_get_theme( $slug );
        if ( ! $theme->exists() || $theme->errors() ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
            require_once ABSPATH . 'wp-admin/includes/class-theme-upgrader.php';
            require_once ABSPATH . 'wp-admin/includes/theme.php';

            $api = themes_api( 'theme_information', [ 'slug' => $slug ] );
            if ( is_wp_error( $api ) ) {
                return $api->get_error_message();
            }
            if ( empty( $api->download_link ) ) {
                return __( 'WordPress.org has no download for this theme.', 'bookster' );
            }

            $upgrader = new \Theme_Upgrader( new \WP_Ajax_Upgrader_Skin() );
            $result   = $upgrader->install( $api->download_link, [ 'overwrite_package' => true ] );
            if ( is_wp_error( $result ) ) {
                return $result->get_error_message();
            }

            // Verify the theme files were actually written to disk
            wp_clean_themes_cache();
            if ( ! $result || ! wp_get_theme( $slug )->exists() ) {
                return __( 'The theme files could not be written. Check that wp-content is writable.', 'bookster' );
            }
        }//end if

        switch_theme( $slug );
        return '';
    }

    /**
     * Remove what an earlier landing page import added to menus, so a retry doesn't duplicate it.
     * Brandy reuses a menu that has a sample menu's name ("Primary menu") and appends its items to it,
     * so the menus it created and the items it appended are matched by id, never by name.
     */
    private function clean_landing_page_sample_menus() {
        $added = (array) get_option( self::SAMPLE_MENUS_OPTION, [] );
        foreach ( (array) ( $added['items'] ?? [] ) as $item_id ) {
            if ( 'nav_menu_item' === get_post_type( (int) $item_id ) ) {
                wp_delete_post( (int) $item_id, true );
            }
        }
        foreach ( (array) ( $added['menus'] ?? [] ) as $menu_id ) {
            if ( wp_get_nav_menu_object( (int) $menu_id ) ) {
                wp_delete_nav_menu( (int) $menu_id );
            }
        }
        delete_option( self::SAMPLE_MENUS_OPTION );
    }

    /**
     * @param \Brandy\Niches\NicheService $niche_service
     */
    private static function has_sample_menu( $niche_service ): bool {
        foreach ( (array) ( $niche_service->selected_niche['sample_menus'] ?? [] ) as $menu ) {
            if ( ! empty( $menu['name'] ) && wp_get_nav_menu_object( $menu['name'] ) ) {
                return true;
            }
        }
        return false;
    }

    public function install_theme( string $slug ): array {
        $error = $this->install_and_activate_theme( $slug );
        if ( '' !== $error ) {
            /* translators: %s: reason the theme install failed */
            return self::step( 'failed', sprintf( __( 'Could not install the theme: %s', 'bookster' ), $error ) );
        }
        return self::step( 'done', '', 1 );
    }

    /**
     * Install Brandy niche landing pages and menus for a template. Sample menus from an earlier
     * attempt are removed first, so a retry does not duplicate them.
     *
     * @param string $template_id Template slug (e.g., 'pet-care').
     */
    public function install_landing_page( $template_id ): array {
        $niche_class = $this->get_niche_class_for_template( $template_id );
        if ( null === $niche_class ) {
            return self::step( 'skipped', __( 'This template has no landing page.', 'bookster' ) );
        }

        if ( ! class_exists( '\Brandy\Niches\NicheService' ) || ! class_exists( '\Brandy\Abstracts\AbstractNicheSetup' ) ) {
            return self::step( 'failed', __( 'The landing page needs the Brandy theme to be active.', 'bookster' ) );
        }

        $niche_id      = constant( $niche_class . '::NICHE_ID' );
        $niche_service = new \Brandy\Niches\NicheService( $niche_id, '' );
        $recorded      = false !== get_option( self::SAMPLE_MENUS_OPTION, false );
        $this->clean_landing_page_sample_menus();

        $parts = [ 'posts', 'pages', 'menus' ];
        // No record: a landing page imported before 3.4, or an import that died before recording. Its menus may still
        // be there, and Brandy appends to a menu with a sample menu's name, so importing them again would duplicate.
        if ( ! $recorded && self::has_sample_menu( $niche_service ) ) {
            $parts = [ 'posts', 'pages' ];
        }

        $added    = [
            'menus' => [],
            'items' => [],
        ];
        $add_menu = static function ( $menu_id ) use ( &$added ) {
            $added['menus'][] = (int) $menu_id;
        };
        $add_item = static function ( $menu_id, $item_id ) use ( &$added ) {
            $added['items'][] = (int) $item_id;
        };
        add_action( 'wp_create_nav_menu', $add_menu );
        add_action( 'wp_add_nav_menu_item', $add_item, 10, 2 );
        try {
            $niche_service->install_niche( $parts, 'gutenberg' );
        } finally {
            remove_action( 'wp_create_nav_menu', $add_menu );
            remove_action( 'wp_add_nav_menu_item', $add_item, 10 );
            // Recorded even when the import fails partway, so a retry removes what it made.
            update_option( self::SAMPLE_MENUS_OPTION, $added, false );
        }
        return self::step( 'done', '', 1 );
    }
}
