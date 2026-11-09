<?php
namespace Bookster\Services;

use Bookster\Features\Logger;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AppointmentModel;
use Bookster\Models\AssignmentModel;

/**
 * Clean-up Service
 *
 * @method static CleanService get_instance()
 */
class CleanService extends BaseService {
    use SingletonTrait;

    /** Prefix of the per-type options; also the single option older versions recorded every type in. */
    public const IMPORTED_DATA_OPTION = 'bookster_setup_wizard_imported_data';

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
     * One option per type, so the background image upload, which records attachments while later wizard steps are
     * still running, can never write back a stale copy of the other types.
     *
     * @param string $type Type: agents, services, categories, etc.
     */
    private function type_option( string $type ): string {
        return self::IMPORTED_DATA_OPTION . '_' . $type;
    }

    /**
     * @param string $type Type: agents, services, categories, etc.
     * @return array|null
     */
    private function get_imported_type( $type ) {
        $value = get_option( $this->type_option( $type ), null );
        if ( null === $value ) {
            // Recorded before the per-type options, in the single option.
            $legacy = get_option( self::IMPORTED_DATA_OPTION, [] );
            $value  = is_array( $legacy ) ? ( $legacy[ $type ] ?? null ) : null;
        }
        return $value ?? ( 'custom_fields' === $type ? null : [] );
    }

    /**
     * Mark data as imported for a specific type
     *
     * @param string $type Type: agents, services, categories, etc.
     * @param mixed  $new_data Data to mark as imported.
     */
    private function mark_imported( $type, $new_data ) {
        update_option( $this->type_option( $type ), $new_data, false );
    }

    /**
     * Clear imported data for a specific type
     *
     * @param string $type Type: agents, services, categories, etc.
     */
    private function clear_imported_type( $type ) {
        delete_option( $this->type_option( $type ) );

        $legacy = get_option( self::IMPORTED_DATA_OPTION, null );
        if ( is_array( $legacy ) && array_key_exists( $type, $legacy ) ) {
            unset( $legacy[ $type ] );
            if ( empty( $legacy ) ) {
                delete_option( self::IMPORTED_DATA_OPTION );
            } else {
                update_option( self::IMPORTED_DATA_OPTION, $legacy );
            }
        }
    }

    public function clean_all_imported_data() {
        $this->clean_imported_agents();
        $this->clean_imported_services();
        $this->clean_imported_extras();
        $this->clean_imported_locations();
        $this->clean_imported_custom_fields();
        $this->clean_imported_coupons();
        $this->clean_imported_attachments();
        // Types that had nothing to clean return early, so drop the single option older versions used here.
        delete_option( self::IMPORTED_DATA_OPTION );
    }

    public function clean_imported_agents() {
        $kept = [];
        foreach ( $this->with_kept( 'agents' ) as $agent_id ) {
            try {
                // Deleting cascades to the agent's appointments, which may be real bookings by now.
                if ( $this->has_rows( AssignmentModel::get_tablename(), 'agent_id', $agent_id ) ) {
                    $this->agents_service->update( $agent_id, [ 'activated' => false ] );
                    $kept[] = $agent_id;
                    continue;
                }
                $this->agents_service->delete( $agent_id );
            } catch ( \Exception $ex ) {
                Logger::log_throwable( $ex );
            }
        }
        $this->clear_imported_type( 'agents' );
        $this->mark_imported( 'kept_agents', $kept );
    }

    public function clean_imported_services() {
        $kept_services = [];
        foreach ( $this->with_kept( 'services' ) as $service_id ) {
            try {
                // As for agents: a service with appointments is turned off, not deleted.
                if ( $this->has_rows( AppointmentModel::get_tablename(), 'service_id', $service_id ) ) {
                    $this->services_service->update( $service_id, [ 'activated' => false ] );
                    $kept_services[] = $service_id;
                    continue;
                }
                $this->services_service->delete( $service_id );
            } catch ( \Exception $ex ) {
                Logger::log_throwable( $ex );
            }
        }
        $kept_categories = [];
        foreach ( $this->with_kept( 'categories' ) as $category_id ) {
            try {
                // Deleting a category deletes its services: the ones kept above, and any the user added to it.
                if ( $this->services_service->find_where( [ 'service_category_id' => $category_id ] ) ) {
                    $kept_categories[] = $category_id;
                    continue;
                }
                $this->services_categories_service->delete( $category_id );
            } catch ( \Exception $ex ) {
                Logger::log_throwable( $ex );
            }
        }
        $this->clear_imported_type( 'services' );
        $this->clear_imported_type( 'categories' );
        $this->mark_imported( 'kept_services', $kept_services );
        $this->mark_imported( 'kept_categories', $kept_categories );
    }

    /**
     * Demo records a clean kept, because they have appointments. The next demo import takes them over
     * instead of creating a second record with the same email or name.
     *
     * @param string $type agents, services, categories or locations.
     * @return int[]
     */
    public function kept_ids( string $type ): array {
        return array_values( $this->get_imported_type( 'kept_' . $type ) );
    }

    /**
     * A demo import took the record over: from here on it is tracked as imported again.
     *
     * @param string $type agents, services, categories or locations.
     * @param int    $id
     */
    public function release_kept( string $type, int $id ) {
        $this->mark_imported( 'kept_' . $type, array_values( array_diff( $this->kept_ids( $type ), [ $id ] ) ) );
    }

    /**
     * @param string $type agents, services, categories or locations.
     * @return int[]
     */
    private function with_kept( string $type ): array {
        return array_unique( array_merge( $this->get_imported_type( $type ), $this->kept_ids( $type ) ) );
    }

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

    public function clean_imported_locations() {
        $location_ids = $this->with_kept( 'locations' );
        if ( empty( $location_ids ) ) {
            return;
        }

        // Check if LocationsService class exists (from bookster-location addon)
        if ( ! class_exists( 'Bookster_Location\Services\LocationsService' ) ) {
            // Addon not installed, just clean the tracking option
            $this->clear_imported_type( 'locations' );
            return;
        }

        $locations_service = \Bookster_Location\Services\LocationsService::get_instance();

        // delete() refuses a location with appointments, which would stay on with its demo cover deleted.
        $with_appointments = array_values(
            array_filter(
                $location_ids,
                fn( $location_id ) => $this->has_rows( AppointmentModel::get_tablename(), 'location_id', $location_id )
            )
        );

        // Deletes go first: turning a location off first can leave a deletable one as the last active,
        // which delete() refuses. A location that stays for any reason is kept for the next import.
        $kept = $with_appointments;
        foreach ( array_diff( $location_ids, $with_appointments ) as $location_id ) {
            try {
                $locations_service->delete( $location_id );
            } catch ( \Exception $ex ) {
                Logger::log_throwable( $ex );
                $kept[] = $location_id;
            }
        }
        foreach ( $with_appointments as $location_id ) {
            try {
                $locations_service->update( $location_id, [ 'activated' => false ] );
            } catch ( \Exception $ex ) {
                Logger::log_throwable( $ex );
            }
        }

        $this->clear_imported_type( 'locations' );
        $this->mark_imported( 'kept_locations', $kept );
    }

    public function clean_imported_custom_fields() {
        $imported_custom_fields_data = $this->get_imported_type( 'custom_fields' );
        if ( null === $imported_custom_fields_data ) {
            return;
        }

        if ( ! class_exists( 'Bookster_Custom_Fields\Services\CustomFieldsService' ) ) {
            // Addon not installed, just clean the tracking option
            $this->clear_imported_type( 'custom_fields' );
            return;
        }

        $custom_fields_service = \Bookster_Custom_Fields\Services\CustomFieldsService::get_instance();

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

        $custom_fields_service->patch_settings( $current_settings );
        $this->clear_imported_type( 'custom_fields' );
    }

    public function clean_imported_coupons() {
        $imported_coupon_ids = $this->get_imported_type( 'coupons' );
        if ( empty( $imported_coupon_ids ) ) {
            return;
        }

        if ( ! class_exists( 'Bookster_Discounts_Fees\Services\DiscountsFeesService' ) ) {
            // Addon not installed, just clean the tracking option
            $this->clear_imported_type( 'coupons' );
            return;
        }

        $discounts_fees_service = \Bookster_Discounts_Fees\Services\DiscountsFeesService::get_instance();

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

        $discounts_fees_service->patch_settings( $current_settings );
        $this->clear_imported_type( 'coupons' );
    }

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

                // Clean up the origin URL meta used for caching
                delete_post_meta( $attachment_id, ImageService::ORIGIN_URL );

                $result = wp_delete_attachment( $attachment_id, true );

                if ( ! $result ) {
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

    private function has_rows( string $table, string $column, int $id ): bool {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT EXISTS( SELECT 1 FROM `$table` WHERE `$column` = %d )", $id ) );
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
