<?php
namespace Bookster\Features\Transfer\Sections;

use Bookster\Engine\Tasks\ImageUploadTask;
use Bookster\Features\Gates\Entitlements;
use Bookster\Features\License\ProFeatures;
use Bookster\Features\Logger;
use Bookster\Features\Transfer\IdMap;
use Bookster\Features\Transfer\Rows;
use Bookster\Features\Transfer\SectionResult;
use Bookster\Features\Utils\ArrayUtils;
use Bookster\Features\Transfer\TransferSection;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\CleanService;
use Bookster\Services\ServiceMetasService;
use Bookster\Services\ServicesCategoriesService;
use Bookster\Services\ServicesService;

/**
 * Service categories with their services, each with a `ref` that links it to other sections.
 *
 * @method static ServicesSection get_instance()
 */
class ServicesSection implements TransferSection {
    use SingletonTrait;

    public const SERVICE_KEYS = [
        'name',
        'activated',
        'visibility',
        'theme_color',
        'price',
        'booking_unit',
        'duration',
        'buffer_before',
        'buffer_after',
        'weekly_schedule_enabled',
        'weekly_schedule',
        'advanced_duration',
        'tagline',
        'description',
        'compare_at_price',
        'tags',
        'badges',
        'highlights',
    ];

    private const IMAGE_COLUMNS = [
        'transient_cover_url'    => 'cover_id',
        'transient_gallery_urls' => 'gallery_ids',
    ];

    /** Add-on settings kept in service meta => a class of the add-on that reads it. */
    private const ADDON_META = [
        'addonGroup'     => 'Bookster_Group\Engine\ExtendServiceModel',
        'addonRecurring' => 'Bookster_Recurring\Engine\RecurringServiceSetting',
    ];

    public function key(): string {
        return 'services';
    }

    public function is_available(): bool {
        return true;
    }

    public function export(): array {
        $categories = array_map(
            function ( $category ) {
                return $category->to_array();
            },
            ServicesCategoriesService::get_instance()->find_where(
                [
                    'order_by' => 'position',
                    'order'    => 'ASC',
                ]
            )
        );

        $services = array_map(
            function ( $service ) {
                $data                           = Rows::read( $service, array_merge( [ 'service_id', 'service_category_id' ], array_keys( self::ADDON_META ), self::SERVICE_KEYS ) );
                $data['transient_cover_url']    = Rows::attachment_url( $service->cover_id );
                $data['transient_gallery_urls'] = Rows::attachment_urls( $service->gallery_ids );
                return $data;
            },
            ServicesService::get_instance()->find_where_with_info( [] )
        );

        return self::shape( $categories, $services );
    }

    /**
     * @param  array[] $categories Category rows, ordered.
     * @param  array[] $services   Service rows, ordered within each category.
     * @return array[]
     */
    public static function shape( array $categories, array $services ): array {
        $services_by_category = [];
        foreach ( $services as $service ) {
            $row = [ 'ref' => (int) $service['service_id'] ] + ArrayUtils::pick( $service, self::SERVICE_KEYS );
            foreach ( [ 'price', 'compare_at_price' ] as $key ) {
                if ( isset( $row[ $key ] ) && is_numeric( $row[ $key ] ) ) {
                    $row[ $key ] = number_format( (float) $row[ $key ], 2, '.', '' );
                }
            }
            $row['transient_cover_url'] = $service['transient_cover_url'] ?? '';
            if ( ! empty( $service['transient_gallery_urls'] ) ) {
                $row['transient_gallery_urls'] = $service['transient_gallery_urls'];
            }
            foreach ( array_keys( self::ADDON_META ) as $key ) {
                if ( ! empty( $service[ $key ] ) ) {
                    $row[ $key ] = $service[ $key ];
                }
            }
            $services_by_category[ $service['service_category_id'] ][] = $row;
        }

        $result = [];
        foreach ( $categories as $category ) {
            $result[] = [
                'ref'         => (int) $category['service_category_id'],
                'name'        => $category['name'],
                'description' => $category['description'] ?? '',
                'services'    => $services_by_category[ $category['service_category_id'] ] ?? [],
            ];
        }
        return $result;
    }

    /**
     * Rows with `service_category_id` (setup wizard only) add their services to that existing category.
     * On the Free plan, all services go into one category.
     *
     * Covers and galleries upload in the background.
     *
     * @param  array $data
     * @param  IdMap $map
     * @param  bool  $as_demo_data
     * @return SectionResult
     */
    public function import( array $data, IdMap $map, bool $as_demo_data ): SectionResult {
        $result           = new SectionResult();
        $categories       = ServicesCategoriesService::get_instance();
        $services         = ServicesService::get_instance();
        $created_services = [];
        $image_url_map    = [];
        $pro_on           = ProFeatures::on();
        $clean            = CleanService::get_instance();
        $kept_categories  = $as_demo_data ? self::names_by_id( $categories, $clean->kept_ids( 'categories' ) ) : [];
        $kept_services    = $as_demo_data ? self::names_by_id( $services, $clean->kept_ids( 'services' ) ) : [];

        // Rows with `service_category_id` reuse that category: setup-wizard data, or the one-category merge.
        $use_existing = $as_demo_data;
        if ( ! empty( $data ) && ! Entitlements::can( Entitlements::MULTIPLE_CATEGORIES ) ) {
            $existing     = $categories->find_where( [ 'order_by' => 'position' ] );
            $data         = self::merge_categories( $data, empty( $existing ) ? null : $existing[0]->service_category_id, __( 'General', 'bookster' ) );
            $use_existing = true;
        }

        foreach ( array_values( $data ) as $i => $category_data ) {
            $category_label = Rows::label( $category_data, 'Category', $i );
            $errors         = self::validate_category( $category_data, $use_existing );
            if ( ! empty( $errors ) ) {
                $count = is_array( $category_data ) && is_array( $category_data['services'] ?? null ) ? count( $category_data['services'] ) : 0;
                $result->skip( $category_label, implode( ' ', $errors ), max( 1, $count ) );
                continue;
            }

            // ServicesService::insert() puts each new service first, so reverse to keep the file's order.
            $service_rows = array_reverse( array_values( $category_data['services'] ?? [] ), true );

            try {
                $kept_id = array_search( $category_data['name'] ?? null, $kept_categories, true );
                if ( $use_existing && isset( $category_data['service_category_id'] ) ) {
                    $category_id = (int) $category_data['service_category_id'];
                } elseif ( false !== $kept_id ) {
                    $category_id = $kept_id;
                    unset( $kept_categories[ $kept_id ] );
                    $clean->release_kept( 'categories', $kept_id );
                    $result->add_created( IdMap::SERVICE_CATEGORY, $category_id );
                } else {
                    $category    = $categories->insert(
                        [
                            'name'        => $category_data['name'],
                            'description' => $category_data['description'] ?? '',
                        ]
                    );
                    $category_id = $category->service_category_id;
                    $result->add_created( IdMap::SERVICE_CATEGORY, $category_id );
                }
                if ( isset( $category_data['ref'] ) ) {
                    $map->set( IdMap::SERVICE_CATEGORY, $category_data['ref'], $category_id );
                }
            } catch ( \Exception $e ) {
                Logger::log_throwable( $e );
                $result->skip( $category_label, $e->getMessage(), max( 1, count( $service_rows ) ) );
                continue;
            }//end try

            foreach ( $service_rows as $j => $service_data ) {
                $label  = Rows::label( $service_data, 'Service', $j );
                $errors = self::validate_service( $service_data );
                if ( ! empty( $errors ) ) {
                    $result->skip( $label, implode( ' ', $errors ) );
                    continue;
                }
                if ( ! $pro_on && 'day' === ( $service_data['booking_unit'] ?? 'slot' ) ) {
                    $result->skip( $label, __( 'Full-day services need Bookster Pro.', 'bookster' ) );
                    continue;
                }

                try {
                    $attributes   = self::prepare_service( $service_data, $category_id, $as_demo_data );
                    $rows_dropped = false;
                    if ( ! $pro_on ) {
                        // A kept service keeps its stored rows; row 1 takes the file's price and duration.
                        $rows_dropped = self::needs_pro_rows( $attributes['advanced_duration'] ?? null );
                        unset( $attributes['advanced_duration'] );
                    }

                    $kept_id = array_search( $service_data['name'], $kept_services, true );
                    if ( false === $kept_id ) {
                        $saved = $services->insert( $attributes );
                    } else {
                        $saved = $services->update( $kept_id, $attributes );
                        unset( $kept_services[ $kept_id ] );
                        $clean->release_kept( 'services', $kept_id );
                    }
                    $result->add_imported( IdMap::SERVICE, $saved->service_id );
                    if ( $rows_dropped ) {
                        $result->warn( $label, __( 'Extra durations and deposits in this file need Bookster Pro and were not imported.', 'bookster' ) );
                    }
                    if ( isset( $service_data['ref'] ) ) {
                        $map->set( IdMap::SERVICE, $service_data['ref'], $saved->service_id );
                    }
                } catch ( \Exception $e ) {
                    Logger::log_throwable( $e );
                    $result->skip( $label, $e->getMessage() );
                    continue;
                }//end try

                try {
                    $this->save_addon_meta( $saved->service_id, $service_data );
                } catch ( \Exception $e ) {
                    Logger::log_throwable( $e );
                    $result->warn( $label, $e->getMessage() );
                }

                $created_services[] = $saved;
                $uploads            = Rows::image_uploads( $service_data, self::IMAGE_COLUMNS );
                if ( ! empty( $uploads ) ) {
                    $image_url_map[ $saved->service_id ] = $uploads;
                }
            }//end foreach
        }//end foreach

        if ( $as_demo_data ) {
            if ( ! empty( $result->created( IdMap::SERVICE_CATEGORY ) ) ) {
                $clean->mark_imported_categories( $result->created( IdMap::SERVICE_CATEGORY ) );
            }
            if ( ! empty( $result->created( IdMap::SERVICE ) ) ) {
                $clean->mark_imported_services( $result->created( IdMap::SERVICE ) );
            }
        }

        ImageUploadTask::get_instance()->dispatch_upload_covers( $created_services, $image_url_map, 'service', $as_demo_data );

        return $result;
    }

    /**
     * Demo records a clean kept (CleanService::kept_ids()); a demo import takes over the one with the same name.
     *
     * @param  ServicesService|ServicesCategoriesService $service
     * @param  int[]                                     $ids
     * @return array<int, string> id => name
     */
    private static function names_by_id( $service, array $ids ): array {
        $names = [];
        foreach ( $ids as $id ) {
            try {
                $names[ (int) $id ] = $service->find_by_id( (int) $id )->name;
            } catch ( \Exception $e ) {
                // Deleted since the clean: nothing to take over.
                continue;
            }
        }
        return $names;
    }

    /**
     * The Free plan has one category: put every service into the target's first category, or a new one.
     *
     * Rows that are not valid categories are kept as they are, so the import reports them. The source
     * categories stay out of the IdMap: a custom-field rule on one of them would match every merged
     * service, so it is dropped instead.
     *
     * @param  array    $data                 Category rows.
     * @param  int|null $existing_category_id The target's first category, if any.
     * @param  string   $new_category_name    Name for a new category when there is none.
     * @return array[]  The merged row first, when there are services.
     */
    public static function merge_categories( array $data, $existing_category_id, string $new_category_name ): array {
        $services = [];
        $invalid  = [];
        foreach ( $data as $category ) {
            if ( ! is_array( $category ) || ! is_array( $category['services'] ?? [] ) ) {
                $invalid[] = $category;
                continue;
            }
            $services = array_merge( $services, array_values( $category['services'] ?? [] ) );
        }

        if ( empty( $services ) ) {
            return $invalid;
        }

        $merged = null === $existing_category_id
            ? [
                'name'        => $new_category_name,
                'description' => '',
            ]
            : [ 'service_category_id' => (int) $existing_category_id ];

        $merged['services'] = $services;
        return array_merge( [ $merged ], $invalid );
    }

    /**
     * Rows that say more than the plain price and duration do.
     *
     * @param mixed $rows
     */
    public static function needs_pro_rows( $rows ): bool {
        if ( ! is_array( $rows ) ) {
            return false;
        }
        if ( count( $rows ) > 1 ) {
            return true;
        }
        $deposit = $rows[0]['deposit'] ?? null;
        return null !== $deposit && '' !== $deposit;
    }

    /**
     * Attributes for ServicesService::insert().
     *
     * @param  array $row          A valid service row.
     * @param  int   $category_id  Target category.
     * @param  bool  $as_demo_data Forces active + public.
     * @return array
     */
    public static function prepare_service( array $row, int $category_id, bool $as_demo_data ): array {
        $attributes = ArrayUtils::pick( $row, self::SERVICE_KEYS );

        $attributes['service_category_id'] = $category_id;
        $attributes['activated']           = $as_demo_data ? true : ( $attributes['activated'] ?? true );
        $attributes['visibility']          = $as_demo_data ? 'public' : ( $attributes['visibility'] ?? 'public' );
        $attributes                       += [
            'description'             => '',
            'price'                   => 0,
            'buffer_before'           => 0,
            'buffer_after'            => 0,
            'cover_id'                => null,
            'gallery_ids'             => null,
            'weekly_schedule_enabled' => false,
            'weekly_schedule'         => null,
            'advanced_duration'       => null,
        ];

        return $attributes;
    }

    /**
     * @param  mixed $category
     * @param  bool  $use_existing Allows an existing `service_category_id` in place of a name.
     * @return string[]
     */
    public static function validate_category( $category, bool $use_existing ): array {
        if ( ! is_array( $category ) ) {
            return [ 'must be an object.' ];
        }

        $errors       = [];
        $has_existing = $use_existing && isset( $category['service_category_id'] );
        if ( ! $has_existing && ( empty( $category['name'] ) || ! is_string( $category['name'] ) ) ) {
            $errors[] = 'needs a name.';
        }
        if ( isset( $category['description'] ) && ! is_string( $category['description'] ) ) {
            $errors[] = 'description must be text.';
        }
        if ( isset( $category['services'] ) && ! is_array( $category['services'] ) ) {
            $errors[] = 'services must be a list.';
        }
        return $errors;
    }

    /**
     * @param  mixed $service
     * @return string[]
     */
    public static function validate_service( $service ): array {
        if ( ! is_array( $service ) ) {
            return [ 'must be an object.' ];
        }

        $errors = [];
        if ( empty( $service['name'] ) || ! is_string( $service['name'] ) ) {
            $errors[] = 'needs a name.';
        }
        if ( ! isset( $service['duration'] ) || ! is_numeric( $service['duration'] ) || $service['duration'] <= 0 ) {
            $errors[] = 'needs a duration above 0.';
        }
        foreach ( [ 'price', 'compare_at_price', 'buffer_before', 'buffer_after' ] as $key ) {
            if ( isset( $service[ $key ] ) && ( ! is_numeric( $service[ $key ] ) || $service[ $key ] < 0 ) ) {
                $errors[] = "$key must be a number of 0 or more.";
            }
        }
        foreach ( [ 'activated', 'weekly_schedule_enabled' ] as $key ) {
            if ( isset( $service[ $key ] ) && ! is_bool( $service[ $key ] ) ) {
                $errors[] = "$key must be true or false.";
            }
        }
        if ( isset( $service['visibility'] ) && ! in_array( $service['visibility'], [ 'public', 'private' ], true ) ) {
            $errors[] = 'visibility must be public or private.';
        }
        if ( isset( $service['booking_unit'] ) && ! in_array( $service['booking_unit'], [ 'slot', 'day' ], true ) ) {
            $errors[] = 'booking_unit must be slot or day.';
        }
        foreach ( [ 'description', 'tagline', 'theme_color' ] as $key ) {
            if ( isset( $service[ $key ] ) && ! is_string( $service[ $key ] ) ) {
                $errors[] = "$key must be text.";
            }
        }
        foreach ( [ 'weekly_schedule', 'advanced_duration', 'tags', 'badges', 'highlights', 'addonGroup' ] as $key ) {
            if ( isset( $service[ $key ] ) && ! is_array( $service[ $key ] ) ) {
                $errors[] = "$key must be a list or an object.";
            }
        }

        if ( ! empty( $service['weekly_schedule_enabled'] ) && is_array( $service['weekly_schedule'] ?? null ) ) {
            $errors = array_merge( $errors, Rows::schedule_errors( $service['weekly_schedule'], 'weekly_schedule', 'weekly' ) );
        }

        return array_merge(
            $errors,
            Rows::validate_url_field( $service, 'transient_cover_url' ),
            Rows::validate_url_list_field( $service, 'transient_gallery_urls' )
        );
    }

    /**
     * Add-on settings live in service meta, not in a column, so they stay out of the insert attributes.
     * A setting is kept only while its add-on is active.
     *
     * @param int   $service_id
     * @param array $service_data
     */
    private function save_addon_meta( int $service_id, array $service_data ): void {
        foreach ( self::ADDON_META as $key => $addon_class ) {
            if ( ! is_array( $service_data[ $key ] ?? null ) || ! class_exists( $addon_class ) ) {
                continue;
            }
            ServiceMetasService::get_instance()->upsert( $service_id, $key, $service_data[ $key ] );
        }
    }
}
