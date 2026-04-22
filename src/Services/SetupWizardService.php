<?php
namespace Bookster\Services;

use Bookster\Features\Logger;
use Bookster\Features\License\LicenseHelper;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Utils\RandomUtils;

/**
 * Setup Wizard Service
 * Handles all setup wizard functionality: importing templates, uploading images, tracking imports
 *
 * @method static SetupWizardService get_instance()
 */
class SetupWizardService extends BaseService {
    use SingletonTrait;

    /** @var ServicesService */
    private $services_service;
    /** @var ServicesCategoriesService */
    private $services_categories_service;
    /** @var AgentsService */
    private $agents_service;
    /** @var SettingsService */
    private $settings_service;
    /** @var AddonsService */
    private $addons_service;
    /** @var CleanService */
    private $clean_service;
    /** @var ImageService */
    private $image_service;

    protected function __construct() {
        $this->services_service            = ServicesService::get_instance();
        $this->services_categories_service = ServicesCategoriesService::get_instance();
        $this->agents_service              = AgentsService::get_instance();
        $this->settings_service            = SettingsService::get_instance();
        $this->addons_service              = AddonsService::get_instance();
        $this->clean_service               = CleanService::get_instance();
        $this->image_service               = ImageService::get_instance();
    }

    /**
     * Get starter directory path for a template
     *
     * @param string $template_id Template ID (e.g., 'pet-care', 'fitness-gym-yoga').
     * @return string Full path to starter directory
     */
    private function get_starter_path( $template_id ) {
        return BOOKSTER_PLUGIN_PATH . 'src/Sites/' . $template_id . '/';
    }

    /**
     * Load JSON file from starter directory
     *
     * @param string $template_id
     * @param string $filename JSON filename (e.g., 'agents.json').
     * @return array|null Decoded JSON data, or null on error
     */
    private function load_json( $template_id, $filename ) {
        $file_path = $this->get_starter_path( $template_id ) . $filename;

        // If a remote URL is provided, fetch via WordPress HTTP API
        if ( filter_var( $file_path, FILTER_VALIDATE_URL ) ) {
            $response = wp_remote_get( $file_path, [ 'timeout' => 10 ] );
            if ( is_wp_error( $response ) ) {
                Logger::log_error( sprintf( 'Failed to fetch remote template file: %s. Error: %s', $file_path, $response->get_error_message() ) );
                return null;
            }

            $status_code = wp_remote_retrieve_response_code( $response );
            if ( 200 !== $status_code ) {
                Logger::log_error( sprintf( 'Unexpected HTTP status (%d) fetching template file: %s', $status_code, $file_path ) );
                return null;
            }

            $json_content = wp_remote_retrieve_body( $response );
        } else {
            // Local file path: ensure it exists and read directly
            if ( ! file_exists( $file_path ) ) {
                Logger::log_error( "Template file not found: {$file_path}" );
                return null;
            }

            $json_content = file_get_contents( $file_path );
            if ( false === $json_content ) {
                Logger::log_error( "Failed to read template file: {$file_path}" );
                return null;
            }
        }//end if

        $data = json_decode( $json_content, true );
        if ( null === $data && JSON_ERROR_NONE !== json_last_error() ) {
            Logger::log_error( "Invalid JSON in template file: {$file_path}" );
            return null;
        }

        return $data;
    }

    /**
     * Import agents from JSON file
     *
     * @param string $template_id Template ID (e.g., 'pet-care').
     * @return array {
     *     @type int[] $created Array of created agent IDs
     *     @type int   $count   Count of successfully created agents
     * }
     */
    public function import_agents( $template_id ) {
        $agents_data = $this->load_json( $template_id, 'agents.json' );
        $plan        = LicenseHelper::get_license_plan();

        if ( null === $agents_data || 'Free' === $plan ) {
            return [
                'created' => [],
                'count'   => 0,
            ];
        }

        $created        = [];
        $attachment_ids = [];

        foreach ( $agents_data as $agent_data ) {
            try {
                // Upload avatar image if URL provided
                if ( ! empty( $agent_data['transient_avatar_url'] ) ) {
                    $avatar_id = $this->image_service->upload_image( $agent_data['transient_avatar_url'] );
                    if ( $avatar_id ) {
                        $agent_data['avatar_id'] = $avatar_id;
                        $attachment_ids[]        = $avatar_id;
                    }
                    unset( $agent_data['transient_avatar_url'] );
                }

                // Skip WP user connection for sample agents
                $agent     = $this->agents_service->insert( $agent_data, true );
                $created[] = $agent->agent_id;
            } catch ( \Exception $e ) {
                Logger::log_throwable( $e );
                continue;
            }
        }

        // Track imported agents and attachments for cleanup
        if ( count( $created ) > 0 ) {
            $this->clean_service->mark_imported_agents( $created );
        }
        if ( count( $attachment_ids ) > 0 ) {
            $this->clean_service->mark_imported_attachments( $attachment_ids );
        }

        return [
            'created' => $created,
            'count'   => count( $created ),
        ];
    }

    /**
     * Import services from JSON file
     *
     * @param string $template_id Template ID (e.g., 'pet-care').
     * @return array {
     *     @type int[] $created_categories Array of created category IDs
     *     @type int[] $created_services   Array of created service IDs
     *     @type int   $count              Count of successfully created services
     * }
     */
    public function import_services( $template_id ) {
        $categories_data = $this->load_json( $template_id, 'services.json' );
        if ( null === $categories_data ) {
            return [
                'created_categories' => [],
                'created_services'   => [],
                'count'              => 0,
            ];
        }

        $plan = LicenseHelper::get_license_plan();
        if ( 'Free' === $plan ) {
            $categories_data = [ $categories_data[0] ];
        }

        $created_categories = [];
        $created_services   = [];
        $attachment_ids     = [];

        foreach ( $categories_data as $category_data ) {
            try {
                // Extract services from category
                $services = $category_data['services'] ?? [];
                unset( $category_data['services'] );

                // Create category
                $category             = $this->services_categories_service->insert( $category_data );
                $created_categories[] = $category->service_category_id;

                // Create services within category
                foreach ( $services as $service_data ) {
                    try {
                        // Set category ID
                        $service_data['service_category_id'] = $category->service_category_id;

                        // Set service to active and public by default
                        $service_data['activated']  = true;
                        $service_data['visibility'] = 'public';

                        // Upload cover image if URL provided
                        if ( ! empty( $service_data['transient_cover_url'] ) ) {
                            $cover_id = $this->image_service->upload_image( $service_data['transient_cover_url'] );
                            if ( $cover_id ) {
                                $service_data['cover_id'] = $cover_id;
                                $attachment_ids[]         = $cover_id;
                            }
                            unset( $service_data['transient_cover_url'] );
                        }

                        $service            = $this->services_service->insert( $service_data );
                        $created_services[] = $service->service_id;
                    } catch ( \Exception $e ) {
                        Logger::log_throwable( $e );
                        continue;
                    }//end try
                }//end foreach
            } catch ( \Exception $e ) {
                Logger::log_throwable( $e );
                continue;
            }//end try
        }//end foreach

        // Track imported services, categories, and attachments for cleanup
        if ( count( $created_categories ) > 0 ) {
            $this->clean_service->mark_imported_categories( $created_categories );
        }
        if ( count( $created_services ) > 0 ) {
            $this->clean_service->mark_imported_services( $created_services );
        }
        if ( count( $attachment_ids ) > 0 ) {
            $this->clean_service->mark_imported_attachments( $attachment_ids );
        }

        return [
            'created_categories' => $created_categories,
            'created_services'   => $created_services,
            'count'              => count( $created_services ),
        ];
    }

    /**
     * Import extras from JSON file
     *
     * @param string $template_id Template ID (e.g., 'pet-care').
     * @return array {
     *     @type string[] $created Array of created extra IDs
     *     @type int      $count   Count of successfully created extras
     * }
     */
    public function import_extras( $template_id ) {
        $extras_data = $this->load_json( $template_id, 'extras.json' );
        if ( null === $extras_data ) {
            return [
                'created' => [],
                'count'   => 0,
            ];
        }

        $created        = [];
        $attachment_ids = [];

        // Get current extras
        $all_extras = get_option( CleanService::EXTRAS_OPTION, [] );

        foreach ( $extras_data as $extra_data ) {
            try {
                // Generate unique ID for extra
                $extra_id               = RandomUtils::gen_unique_id();
                $extra_data['extra_id'] = $extra_id;

                // Upload cover image if URL provided
                if ( ! empty( $extra_data['transient_cover_url'] ) ) {
                    $cover_id = $this->image_service->upload_image( $extra_data['transient_cover_url'] );
                    if ( $cover_id ) {
                        $extra_data['cover_id'] = $cover_id;
                        $attachment_ids[]       = $cover_id;
                    }
                    unset( $extra_data['transient_cover_url'] );
                }

                // Add extra to list
                $all_extras[] = $extra_data;
                $created[]    = $extra_id;
            } catch ( \Exception $e ) {
                Logger::log_throwable( $e );
                continue;
            }//end try
        }//end foreach

        // Update extras option
        if ( count( $created ) > 0 ) {
            update_option( CleanService::EXTRAS_OPTION, $all_extras );
            $this->clean_service->mark_imported_extras( $created );
        }
        if ( count( $attachment_ids ) > 0 ) {
            $this->clean_service->mark_imported_attachments( $attachment_ids );
        }

        return [
            'created' => $created,
            'count'   => count( $created ),
        ];
    }

    /**
     * Import locations from JSON file
     *
     * @param string $template_id Template ID (e.g., 'pet-care').
     * @return array {
     *     @type int[] $created Array of created location IDs
     *     @type int   $count   Count of successfully created locations
     * }
     */
    public function import_locations( $template_id ) {
        $locations_data = $this->load_json( $template_id, 'locations.json' );
        if ( null === $locations_data ) {
            return [
                'created' => [],
                'count'   => 0,
            ];
        }

        // Check if LocationsService class exists (from bookster-location addon)
        if ( ! class_exists( 'Bookster_Location\Services\LocationsService' ) ) {
            // Addon not installed, skip import
            return [
                'created' => [],
                'count'   => 0,
            ];
        }

        $locations_service = \Bookster_Location\Services\LocationsService::get_instance();
        $created           = [];
        $attachment_ids    = [];

        foreach ( $locations_data as $location_data ) {
            try {
                // Upload cover image if URL provided
                if ( ! empty( $location_data['transient_cover_url'] ) ) {
                    $cover_id = $this->image_service->upload_image( $location_data['transient_cover_url'] );
                    if ( $cover_id ) {
                        $location_data['cover_id'] = $cover_id;
                        $attachment_ids[]          = $cover_id;
                    }
                    unset( $location_data['transient_cover_url'] );
                }

                // Insert location
                $location  = $locations_service->insert( $location_data );
                $created[] = $location->location_id;
            } catch ( \Exception $e ) {
                Logger::log_throwable( $e );
                continue;
            }
        }

        // Track imported locations and attachments for cleanup
        if ( count( $created ) > 0 ) {
            $this->clean_service->mark_imported_locations( $created );
        }
        if ( count( $attachment_ids ) > 0 ) {
            $this->clean_service->mark_imported_attachments( $attachment_ids );
        }

        return [
            'created' => $created,
            'count'   => count( $created ),
        ];
    }

    /**
     * Import coupons from JSON file
     *
     * @param string $template_id Template ID (e.g., 'pet-care').
     * @return array {
     *     @type string[] $created Array of created coupon IDs
     *     @type int      $count   Count of successfully created coupons
     * }
     */
    public function import_coupons( $template_id ) {
        $coupons_data = $this->load_json( $template_id, 'coupons.json' );
        if ( null === $coupons_data ) {
            return [
                'created' => [],
                'count'   => 0,
            ];
        }

        // Check if DiscountsFeesService class exists (from bookster-discounts-fees addon)
        if ( ! class_exists( 'Bookster_Discounts_Fees\Services\DiscountsFeesService' ) ) {
            // Addon not installed, skip import
            return [
                'created' => [],
                'count'   => 0,
            ];
        }

        try {
            $discounts_fees_service = \Bookster_Discounts_Fees\Services\DiscountsFeesService::get_instance();

            // Get current settings
            $current_settings = $discounts_fees_service->get_settings();
            if ( ! isset( $current_settings['pricing'] ) ) {
                $current_settings['pricing'] = [];
            }

            $created = [];

            foreach ( $coupons_data as $coupon_data ) {
                // Generate unique ID for coupon
                $pricing_id                 = RandomUtils::gen_unique_id();
                $coupon_data['pricing_id']  = $pricing_id;
                $coupon_data['usage_count'] = 0;

                // Add coupon to list
                $current_settings['pricing'][] = $coupon_data;
                $created[]                     = $pricing_id;
            }

            // Update settings
            if ( count( $created ) > 0 ) {
                $discounts_fees_service->patch_settings( $current_settings );
                $this->clean_service->mark_imported_coupons( $created );
            }

            return [
                'created' => $created,
                'count'   => count( $created ),
            ];
        } catch ( \Exception $e ) {
            Logger::log_throwable( $e );
            return [
                'created' => [],
                'count'   => 0,
            ];
        }//end try
    }

    /**
     * Import custom fields from JSON file
     *
     * @param string $template_id Template ID (e.g., 'pet-care').
     * @return array {
     *     @type int $count Count of successfully created custom fields
     * }
     */
    public function import_custom_fields( $template_id ) {
        $custom_fields_data = $this->load_json( $template_id, 'custom-fields.json' );
        if ( null === $custom_fields_data ) {
            return [
                'count' => 0,
            ];
        }

        // Check if CustomFieldsService class exists (from bookster-custom-fields addon)
        if ( ! class_exists( 'Bookster_Custom_Fields\Services\CustomFieldsService' ) ) {
            // Addon not installed, skip import
            return [
                'count' => 0,
            ];
        }

        try {
            $custom_fields_service = \Bookster_Custom_Fields\Services\CustomFieldsService::get_instance();

            $current_settings = $custom_fields_service->get_settings();

            $merged_settings = $current_settings;
            if ( isset( $custom_fields_data['customer'] ) ) {
                $merged_settings['customer'] = array_merge(
                    $current_settings['customer'] ?? [],
                    $custom_fields_data['customer']
                );
            }
            if ( isset( $custom_fields_data['appointment'] ) ) {
                $merged_settings['appointment'] = array_merge(
                    $current_settings['appointment'] ?? [],
                    $custom_fields_data['appointment']
                );
            }

            $custom_fields_service->patch_settings( $merged_settings );

            $count = 0;
            if ( isset( $custom_fields_data['customer'] ) ) {
                $count += count( $custom_fields_data['customer'] );
            }
            if ( isset( $custom_fields_data['appointment'] ) ) {
                $count += count( $custom_fields_data['appointment'] );
            }

            // Track imported fields for cleanup
            if ( $count > 0 ) {
                $this->clean_service->mark_imported_custom_fields( $custom_fields_data );
            }

            return [
                'count' => $count,
            ];
        } catch ( \Exception $e ) {
            Logger::log_throwable( $e );
            return [
                'count' => 0,
            ];
        }//end try
    }

    /**
     * Import and apply options from JSON file
     *
     * @param string $template_id Template ID (e.g., 'pet-care').
     * @return bool Success status
     */
    public function import_options( $template_id ) {
        $options_data = $this->load_json( $template_id, 'options.json' );
        if ( null === $options_data ) {
            return false;
        }

        try {
            // Apply each WordPress option
            foreach ( $options_data as $option_name => $option_value ) {
                update_option( $option_name, $option_value );
            }
            return true;
        } catch ( \Exception $e ) {
            Logger::log_throwable( $e );
            return false;
        }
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
     * Get Brandy niche ID for a given template slug
     *
     * @param string $template_id Template slug (e.g., 'pet-care', 'fitness-gym-yoga').
     * @return string|null Brandy niche ID, or null if no mapping found
     */
    private function get_niche_id_for_template( $template_id ) {
        $map = [
            'pet-care'         => \Bookster\Sites\PetCareNicheSetup::NICHE_ID,
            'fitness-gym-yoga' => \Bookster\Sites\FitnessGymYogaNicheSetup::NICHE_ID,
        ];
        return $map[ $template_id ] ?? null;
    }

    /**
     * Install Brandy niche landing pages and menus for a given template
     *
     * @param string $slug Template slug (e.g., 'pet-care', 'fitness-gym-yoga').
     * @return array {
     *     @type bool   $success  Whether the niche was installed
     *     @type string $niche_id The Brandy niche ID that was installed, or empty string on failure
     * }
     */
    private function install_and_activate_theme( string $slug ): bool {
        if ( get_stylesheet() === $slug ) {
            return true;
        }

        $theme = wp_get_theme( $slug );
        if ( ! $theme->exists() || $theme->errors() ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
            require_once ABSPATH . 'wp-admin/includes/class-theme-upgrader.php';
            require_once ABSPATH . 'wp-admin/includes/theme.php';

            $api = themes_api( 'theme_information', [ 'slug' => $slug ] );
            if ( is_wp_error( $api ) || empty( $api->download_link ) ) {
                return false;
            }

            $upgrader = new \Theme_Upgrader( new \WP_Ajax_Upgrader_Skin() );
            $result   = $upgrader->install( $api->download_link, [ 'overwrite_package' => true ] );

            if ( is_wp_error( $result ) || ! $result ) {
                return false;
            }

            // Verify the theme files were actually written to disk
            wp_clean_themes_cache();
            if ( ! wp_get_theme( $slug )->exists() ) {
                return false;
            }
        }//end if

        switch_theme( $slug );
        return true;
    }

    /**
     * Clean up sample data that Brandy's niche installer creates, to avoid duplicates with our own imports
     *
     * @param \Brandy\Niches\NicheService $niche_service
     */
    private function clean_landing_page_sample_data( $niche_service ) {
        /** Clean menus */
        if ( empty( $this->selected_niche ) ) {
            return;
        }
        $menus = $niche_service->selected_niche['sample_menus'];
        foreach ( $menus as $menu ) {
            $menu_exists = wp_get_nav_menu_object( $menu['name'] );
            if ( $menu_exists ) {
                wp_delete_nav_menu( $menu_exists );
            }
        }
    }

    public function install_theme( string $slug ): array {
        $activated = $this->install_and_activate_theme( $slug );
        return [ 'activated' => $activated ];
    }

    public function install_landing_page( $template_id ) {
        $niche_id = $this->get_niche_id_for_template( $template_id );

        if ( null === $niche_id ) {
            Logger::log_error( "No Brandy niche mapping found for template: {$template_id}" );
            return [
                'success'  => false,
                'niche_id' => '',
            ];
        }

        if ( ! class_exists( '\Brandy\Niches\NicheService' ) ) {
            Logger::log_error( 'Brandy NicheService class not found. Brandy theme may not be active.' );
            return [
                'success'  => false,
                'niche_id' => $niche_id,
            ];
        }

        try {
            $niche_service = new \Brandy\Niches\NicheService( $niche_id, '' );
            $this->clean_landing_page_sample_data( $niche_service );
            $niche_service->install_niche( [ 'posts', 'pages', 'menus' ], 'gutenberg' );
            return [
                'success'  => true,
                'niche_id' => $niche_id,
            ];
        } catch ( \Exception $e ) {
            Logger::log_throwable( $e );
            return [
                'success'  => false,
                'niche_id' => $niche_id,
            ];
        }
    }
}
