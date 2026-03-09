<?php
namespace Bookster\Services;

use Bookster\Features\Logger;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Clean Service
 * Handles cleanup and tracking of imported setup wizard data
 *
 * @method static CleanService get_instance()
 */
class CleanService extends BaseService {
    use SingletonTrait;

    // Import tracking constant
    public const IMPORTED_DATA_OPTION = 'bookster_setup_wizard_imported_data';

    // Addon option keys
    public const EXTRAS_OPTION        = 'bookster_extra_service_extras';
    public const CUSTOM_FIELDS_OPTION = 'bookster_settings_custom_fields';
    public const COUPONS_OPTION       = 'bookster_discounts_fees_settings_v2_1';

    /** @var ServicesService */
    private $services_service;
    /** @var ServicesCategoriesService */
    private $services_categories_service;
    /** @var AgentsService */
    private $agents_service;

    protected function __construct() {
        $this->services_service            = ServicesService::get_instance();
        $this->services_categories_service = ServicesCategoriesService::get_instance();
        $this->agents_service              = AgentsService::get_instance();
    }

    /**
     * Get default empty imported data structure
     *
     * @return array
     */
    private function get_default_imported_data() {
        return [
            'agents'        => [],
            'services'      => [],
            'categories'    => [],
            'attachments'   => [],
            'extras'        => [],
            'locations'     => [],
            'custom_fields' => null,
            'coupons'       => [],
        ];
    }

    /**
     * Get all imported data
     *
     * @return array
     */
    private function get_imported_data() {
        $data = get_option( self::IMPORTED_DATA_OPTION, null );
        if ( null === $data ) {
            return $this->get_default_imported_data();
        }
        // Ensure all keys exist
        return array_merge( $this->get_default_imported_data(), $data );
    }

    /**
     * Update imported data
     *
     * @param array $data
     */
    private function update_imported_data( $data ) {
        update_option( self::IMPORTED_DATA_OPTION, $data );
    }

    /**
     * Get imported data for a specific type
     *
     * @param string $type Type: agents, services, categories, etc.
     * @return array|null
     */
    private function get_imported_type( $type ) {
        $data = $this->get_imported_data();
        return $data[ $type ] ?? ( 'custom_fields' === $type ? null : [] );
    }

    /**
     * Mark data as imported for a specific type
     *
     * @param string $type Type: agents, services, categories, etc.
     * @param mixed  $new_data Data to mark as imported.
     */
    private function mark_imported( $type, $new_data ) {
        $data          = $this->get_imported_data();
        $data[ $type ] = $new_data;
        $this->update_imported_data( $data );
    }

    /**
     * Clear imported data for a specific type
     *
     * @param string $type Type: agents, services, categories, etc.
     */
    private function clear_imported_type( $type ) {
        $data          = $this->get_imported_data();
        $data[ $type ] = 'custom_fields' === $type ? null : [];
        $this->update_imported_data( $data );
    }

    /**
     * Clean all previously imported data
     */
    public function clean_all_imported_data() {
        $this->clean_imported_agents();
        $this->clean_imported_services();
        $this->clean_imported_extras();
        $this->clean_imported_locations();
        $this->clean_imported_custom_fields();
        $this->clean_imported_coupons();
        $this->clean_imported_attachments();
    }

    /**
     * Clean imported agents
     */
    public function clean_imported_agents() {
        $imported_agents = $this->get_imported_type( 'agents' );
        foreach ( $imported_agents as $agent_id ) {
            try {
                $this->agents_service->delete( $agent_id );
            } catch ( \Exception $ex ) {
                Logger::log_throwable( $ex );
            }
        }
        $this->clear_imported_type( 'agents' );
    }

    /**
     * Clean imported services and categories
     */
    public function clean_imported_services() {
        $imported_services   = $this->get_imported_type( 'services' );
        $imported_categories = $this->get_imported_type( 'categories' );

        foreach ( $imported_services as $service_id ) {
            try {
                $this->services_service->delete( $service_id );
            } catch ( \Exception $ex ) {
                Logger::log_throwable( $ex );
            }
        }
        foreach ( $imported_categories as $category_id ) {
            try {
                $this->services_categories_service->delete( $category_id );
            } catch ( \Exception $ex ) {
                Logger::log_throwable( $ex );
            }
        }
        $this->clear_imported_type( 'services' );
        $this->clear_imported_type( 'categories' );
    }

    /**
     * Clean imported extras
     */
    public function clean_imported_extras() {
        $imported_extra_ids = $this->get_imported_type( 'extras' );
        if ( empty( $imported_extra_ids ) ) {
            return;
        }

        // Get current extras
        $all_extras = get_option( self::EXTRAS_OPTION, [] );

        // Filter out imported extras
        $remaining_extras = array_filter(
            $all_extras,
            function ( $extra ) use ( $imported_extra_ids ) {
                return ! in_array( $extra['extra_id'], $imported_extra_ids, true );
            }
        );

        // Update extras option
        update_option( self::EXTRAS_OPTION, array_values( $remaining_extras ) );
        $this->clear_imported_type( 'extras' );
    }

    /**
     * Clean imported locations
     */
    public function clean_imported_locations() {
        $imported_location_ids = $this->get_imported_type( 'locations' );
        if ( empty( $imported_location_ids ) ) {
            return;
        }

        // Check if LocationsService class exists (from bookster-location addon)
        if ( ! class_exists( 'Bookster_Location\Services\LocationsService' ) ) {
            // Addon not installed, just clean the tracking option
            $this->clear_imported_type( 'locations' );
            return;
        }

        $locations_service = \Bookster_Location\Services\LocationsService::get_instance();

        // Delete imported locations
        foreach ( $imported_location_ids as $location_id ) {
            try {
                $locations_service->delete( $location_id );
            } catch ( \Exception $ex ) {
                Logger::log_throwable( $ex );
            }
        }

        $this->clear_imported_type( 'locations' );
    }

    /**
     * Clean imported custom fields
     */
    public function clean_imported_custom_fields() {
        $imported_custom_fields_data = $this->get_imported_type( 'custom_fields' );
        if ( null === $imported_custom_fields_data ) {
            return;
        }

        // Check if CustomFieldsService class exists (from bookster-custom-fields addon)
        if ( ! class_exists( 'Bookster_Custom_Fields\Services\CustomFieldsService' ) ) {
            // Addon not installed, just clean the tracking option
            $this->clear_imported_type( 'custom_fields' );
            return;
        }

        $custom_fields_service = \Bookster_Custom_Fields\Services\CustomFieldsService::get_instance();

        // Get current settings
        $current_settings = $custom_fields_service->get_settings();

        // Extract field IDs from imported data
        $imported_field_ids = [];
        if ( isset( $imported_custom_fields_data['customer'] ) ) {
            foreach ( $imported_custom_fields_data['customer'] as $field ) {
                $imported_field_ids[] = $field['id'];
            }
        }
        if ( isset( $imported_custom_fields_data['appointment'] ) ) {
            foreach ( $imported_custom_fields_data['appointment'] as $field ) {
                $imported_field_ids[] = $field['id'];
            }
        }

        // Remove imported fields from current settings
        if ( ! empty( $current_settings['customer'] ) ) {
            $current_settings['customer'] = array_filter(
                $current_settings['customer'],
                function ( $field ) use ( $imported_field_ids ) {
                    return ! in_array( $field['id'], $imported_field_ids, true );
                }
            );
            $current_settings['customer'] = array_values( $current_settings['customer'] );
        }

        if ( ! empty( $current_settings['appointment'] ) ) {
            $current_settings['appointment'] = array_filter(
                $current_settings['appointment'],
                function ( $field ) use ( $imported_field_ids ) {
                    return ! in_array( $field['id'], $imported_field_ids, true );
                }
            );
            $current_settings['appointment'] = array_values( $current_settings['appointment'] );
        }

        // Update settings
        $custom_fields_service->patch_settings( $current_settings );
        $this->clear_imported_type( 'custom_fields' );
    }

    /**
     * Clean imported coupons
     */
    public function clean_imported_coupons() {
        $imported_coupon_ids = $this->get_imported_type( 'coupons' );
        if ( empty( $imported_coupon_ids ) ) {
            return;
        }

        // Check if DiscountsFeesService class exists (from bookster-discounts-fees addon)
        if ( ! class_exists( 'Bookster_Discounts_Fees\Services\DiscountsFeesService' ) ) {
            // Addon not installed, just clean the tracking option
            $this->clear_imported_type( 'coupons' );
            return;
        }

        $discounts_fees_service = \Bookster_Discounts_Fees\Services\DiscountsFeesService::get_instance();

        // Get current settings
        $current_settings = $discounts_fees_service->get_settings();

        // Remove imported coupons from pricing list
        if ( isset( $current_settings['pricing'] ) ) {
            $current_settings['pricing'] = array_filter(
                $current_settings['pricing'],
                function ( $pricing ) use ( $imported_coupon_ids ) {
                    return ! in_array( $pricing['pricing_id'], $imported_coupon_ids, true );
                }
            );
            $current_settings['pricing'] = array_values( $current_settings['pricing'] );
        }

        // Update settings
        $discounts_fees_service->patch_settings( $current_settings );
        $this->clear_imported_type( 'coupons' );
    }

    /**
     * Clean imported attachments
     */
    public function clean_imported_attachments() {
        $imported_attachments = $this->get_imported_type( 'attachments' );
        foreach ( $imported_attachments as $attachment_id ) {
            try {
                // Verify attachment exists before deletion
                $attachment = get_post( $attachment_id );
                if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
                    Logger::log_error( "Attachment not found or invalid: {$attachment_id}" );
                    continue;
                }

                // Clean up the origin URL meta used for caching (from ImageService)
                delete_post_meta( $attachment_id, ImageService::ORIGIN_URL );

                // Force delete attachment (bypass trash)
                $result = wp_delete_attachment( $attachment_id, true );
                if ( false === $result || null === $result ) {
                    Logger::log_error( "Failed to delete attachment: {$attachment_id}" );
                }
            } catch ( \Exception $ex ) {
                Logger::log_throwable( $ex );
            }
        }//end foreach
        $this->clear_imported_type( 'attachments' );
    }

    /**
     * Mark agents as imported
     *
     * @param int[] $agent_ids
     */
    public function mark_imported_agents( $agent_ids ) {
        $imported_agents = $this->get_imported_type( 'agents' );
        $imported_agents = $this->merge_ids( $imported_agents, $agent_ids );
        $this->mark_imported( 'agents', $imported_agents );
    }

    /**
     * Mark services as imported
     *
     * @param int[] $service_ids
     */
    public function mark_imported_services( $service_ids ) {
        $imported_services = $this->get_imported_type( 'services' );
        $imported_services = $this->merge_ids( $imported_services, $service_ids );
        $this->mark_imported( 'services', $imported_services );
    }

    /**
     * Mark categories as imported
     *
     * @param int[] $category_ids
     */
    public function mark_imported_categories( $category_ids ) {
        $imported_categories = $this->get_imported_type( 'categories' );
        $imported_categories = $this->merge_ids( $imported_categories, $category_ids );
        $this->mark_imported( 'categories', $imported_categories );
    }

    /**
     * Mark attachments as imported
     *
     * @param int[] $attachment_ids
     */
    public function mark_imported_attachments( $attachment_ids ) {
        $imported_attachments = $this->get_imported_type( 'attachments' );
        $imported_attachments = $this->merge_ids( $imported_attachments, $attachment_ids );
        $this->mark_imported( 'attachments', $imported_attachments );
    }

    /**
     * Mark extras as imported
     *
     * @param string[] $extra_ids
     */
    public function mark_imported_extras( $extra_ids ) {
        $imported_extras = $this->get_imported_type( 'extras' );
        $imported_extras = array_merge( $imported_extras, $extra_ids );
        $imported_extras = array_unique( $imported_extras );
        $this->mark_imported( 'extras', $imported_extras );
    }

    /**
     * Mark locations as imported
     *
     * @param int[] $location_ids
     */
    public function mark_imported_locations( $location_ids ) {
        $imported_locations = $this->get_imported_type( 'locations' );
        $imported_locations = $this->merge_ids( $imported_locations, $location_ids );
        $this->mark_imported( 'locations', $imported_locations );
    }

    /**
     * Mark custom fields as imported
     *
     * @param array $custom_fields_data Custom fields data structure.
     */
    public function mark_imported_custom_fields( $custom_fields_data ) {
        $this->mark_imported( 'custom_fields', $custom_fields_data );
    }

    /**
     * Mark coupons as imported
     *
     * @param string[] $coupon_ids
     */
    public function mark_imported_coupons( $coupon_ids ) {
        $imported_coupons = $this->get_imported_type( 'coupons' );
        $imported_coupons = array_merge( $imported_coupons, $coupon_ids );
        $imported_coupons = array_unique( $imported_coupons );
        $this->mark_imported( 'coupons', $imported_coupons );
    }

    /**
     * Merge ids and remove non-integer values, remove duplicate values
     *
     * @param int[] $ids
     * @param int[] $new_ids
     * @return int[]
     */
    private function merge_ids( $ids, $new_ids ) {
        $return_ids = array_merge( $ids, $new_ids );
        $return_ids = array_filter(
            $return_ids,
            function ( $value ) {
                return is_int( $value );
            }
        );
        $return_ids = array_unique( $return_ids );
        return $return_ids;
    }
}
