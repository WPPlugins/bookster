<?php
namespace Bookster\Services\Records;

use Bookster\Models\ServiceModel;
use Bookster\Models\ServiceCategoryModel;
use Bookster\Services\BaseService;
use Bookster\Services\ServicesService;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Persistent Layer for Service and Category Records.
 * With caching (transient, works with Redis/Memcached) and invalidation logic.
 * Use Cases: optimize rendering blocks, initialize js data.
 *
 * The transient stores every service and category (active + inactive) as fully
 * resolved `to_array()` payloads — cover-image URLs are preloaded and baked in
 * once, before the transient is written, so cache reads never touch the
 * attachment tables. Active/visibility filtering is a read-time concern.
 *
 * @method static ServiceRecordsService get_instance()
 */
class ServiceRecordsService extends BaseService {
    use SingletonTrait;

    public const TRANSIENT_KEY = 'bookster_active_services_by_category';

    /** @var ServicesService */
    private $services_service;

    protected function __construct() {
        $this->services_service = ServicesService::get_instance();
    }

    /**
     * Resolved cached payload: [ 'services' => array[], 'categories' => array[] ].
     *
     * @return array{services: array, categories: array}
     */
    private function get_cached_data(): array {
        $data = get_transient( self::TRANSIENT_KEY );
        if ( false === $data ) {
            $services = array_map(
                [ ServiceModel::class, 'init_from_data' ],
                $this->services_service->attach_relations( $this->services_service->create_builder_find_where_with_info( [] )->get() )
            );
            $this->validate_wpdb_query();

            $categories = array_map(
                [ ServiceCategoryModel::class, 'init_from_data' ],
                ServiceCategoryModel::create_where_builder(
                    [
                        'order_by' => 'position',
                        'order'    => 'ASC',
                    ]
                )->select( '*' )->get()
            );
            $this->validate_wpdb_query();

            $this->preload_attachments( $services );

            $data = [
                'services'   => array_map(
                    function( $service ) {
                        return $service->to_array();
                    },
                    $services
                ),
                'categories' => array_map(
                    function( $category ) {
                        return $category->to_array();
                    },
                    $categories
                ),
            ];
            set_transient( self::TRANSIENT_KEY, $data, 10 * MINUTE_IN_SECONDS );
        }//end if

        return $data;
    }

    /**
     * @return ServiceModel[]
     */
    public function get_all_services() {
        return array_map( [ ServiceModel::class, 'init_from_data' ], $this->get_cached_data()['services'] );
    }

    /**
     * @return ServiceModel[]
     */
    public function get_active_services() {
        return array_values(
            array_filter(
                $this->get_all_services(),
                function( $service ) {
                    return true === $service->activated;
                }
            )
        );
    }

    /**
     * @return ServiceCategoryModel[]
     */
    public function get_all_categories() {
        return array_map( [ ServiceCategoryModel::class, 'init_from_data' ], $this->get_cached_data()['categories'] );
    }

    /**
     * Categories as nested arrays, each with a `services` key holding its
     * services (as arrays). Mirrors the legacy `booksterServices` payload and
     * ServicesController::get_services_group_by_category().
     *
     * @return array[]
     */
    public function get_services_by_category() {
        $data     = $this->get_cached_data();
        $services = $data['services'];

        return array_map(
            function( $category ) use ( $services ) {
                $group = [];
                foreach ( $services as $service ) {
                    if ( $category['service_category_id'] === $service['service_category_id'] ) {
                        $group[] = $service;
                    }
                }
                $category['services'] = $group;
                return $category;
            },
            $data['categories']
        );
    }

    /**
     * @param int $service_id
     * @return ServiceModel|null
     */
    public function get_service( int $service_id ) {
        foreach ( $this->get_all_services() as $service ) {
            if ( $service->service_id === $service_id ) {
                return $service;
            }
        }
        return null;
    }

    /**
     * Warm the WP post cache for every service cover image in one query,
     * so per-item `wp_get_attachment_image*()` calls don't each hit the DB.
     *
     * @param ServiceModel[] $services
     */
    private function preload_attachments( array $services ) {
        $attachment_ids = [];
        foreach ( $services as $service ) {
            if ( ! empty( $service->cover_id ) ) {
                $attachment_ids[] = (int) $service->cover_id;
            }
            foreach ( (array) $service->gallery_ids as $gallery_id ) {
                if ( ! empty( $gallery_id ) ) {
                    $attachment_ids[] = (int) $gallery_id;
                }
            }
        }

        if ( $attachment_ids ) {
            get_posts(
                [
                    'include'   => array_unique( $attachment_ids ),
                    'post_type' => 'attachment',
                ]
            );
        }
    }

    public static function invalidate_cache() {
        delete_transient( self::TRANSIENT_KEY );
    }
}
