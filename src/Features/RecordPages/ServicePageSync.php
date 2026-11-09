<?php
namespace Bookster\Features\RecordPages;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\ServiceModel;

/**
 * Sync Bookster services with bookster_service CPT posts.
 *
 * @method static ServicePageSync get_instance()
 */
class ServicePageSync {
    use SingletonTrait;

    protected function __construct() {
        add_action( 'bookster_after_insert_service', [ $this, 'on_service_saved' ] );
        add_action( 'bookster_after_update_service', [ $this, 'on_service_saved' ] );
        add_action( 'bookster_after_delete_service', [ $this, 'on_service_deleted' ] );
        add_action( 'bookster_record_page_enabled', [ $this, 'on_page_type_enabled' ] );
    }

    public function on_service_saved( ServiceModel $service ) {
        ServicePage::get_instance()->sync_page(
            $service->service_id,
            (string) $service->name,
            self::post_status( (bool) $service->activated, (string) $service->visibility )
        );
    }

    public function on_service_deleted( int $service_id ) {
        ServicePage::get_instance()->delete_page( $service_id );
    }

    /**
     * A page is public only for a service customers can book.
     *
     * @param bool   $activated
     * @param string $visibility
     * @return string
     */
    private static function post_status( bool $activated, string $visibility ): string {
        return $activated && 'public' === $visibility ? 'publish' : 'draft';
    }

    public function on_page_type_enabled( string $type ) {
        if ( 'service' === $type ) {
            $this->backfill_existing_services();
        }
    }

    public function backfill_existing_services() {
        global $wpdb;
        $service_table = ServiceModel::get_tablename();
        $services      = $wpdb->get_results( "SELECT service_id, name, activated, visibility FROM {$service_table}" );// phpcs:ignore WordPress.DB

        $records = [];
        foreach ( $services as $row ) {
            $records[ (int) $row->service_id ] = [
                'title'       => (string) $row->name,
                'post_status' => self::post_status( (bool) $row->activated, (string) $row->visibility ),
            ];
        }
        ServicePage::get_instance()->backfill( $records );
    }
}
