<?php
namespace Bookster\Features\Transfer\Sections;

use Bookster\Engine\Tasks\ImageUploadTask;
use Bookster\Features\Logger;
use Bookster\Features\Transfer\IdMap;
use Bookster\Features\Transfer\Rows;
use Bookster\Features\Transfer\SectionResult;
use Bookster\Services\CleanService;
use Bookster\Features\Utils\ArrayUtils;
use Bookster\Features\Transfer\TransferSection;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Locations (Location add-on). `unavailable_*` lists hold service and agent refs.
 *
 * @method static LocationsSection get_instance()
 */
class LocationsSection implements TransferSection {
    use SingletonTrait;

    public const SERVICE_CLASS = 'Bookster_Location\Services\LocationsService';

    public const LOCATION_KEYS = [
        'name',
        'address',
        'description',
        'phone',
        'map_link',
        'activated',
        'weekly_schedule_enabled',
        'weekly_schedule',
        'highlights',
    ];

    /** A taken-over kept location gets these where the row has none, as an inserted one would; its demo images are deleted. */
    private const TAKEOVER_RESET = [
        'description'             => '',
        'weekly_schedule_enabled' => false,
        'weekly_schedule'         => [],
        'unavailable_service_ids' => [],
        'unavailable_agent_ids'   => [],
        'gallery_ids'             => [],
        'highlights'              => [],
    ];

    private const IMAGE_COLUMNS = [
        'transient_cover_url'    => 'cover_id',
        'transient_gallery_urls' => 'gallery_ids',
    ];

    public function key(): string {
        return 'locations';
    }

    public function is_available(): bool {
        return class_exists( self::SERVICE_CLASS );
    }

    public function export(): array {
        if ( ! $this->is_available() ) {
            return [];
        }

        $locations = array_map(
            function ( $location ) {
                $data                           = Rows::read( $location, array_merge( [ 'location_id', 'unavailable_service_ids', 'unavailable_agent_ids' ], self::LOCATION_KEYS ) );
                $data['transient_cover_url']    = Rows::attachment_url( $location->cover_id );
                $data['transient_gallery_urls'] = Rows::attachment_urls( $location->gallery_ids );
                return $data;
            },
            call_user_func( [ self::SERVICE_CLASS, 'get_instance' ] )->find_where_with_info(
                [
                    'order_by' => 'position',
                    'order'    => 'ASC',
                ]
            )
        );

        return self::shape( $locations );
    }

    /**
     * @param  array[] $locations Location rows, ordered.
     * @return array[]
     */
    public static function shape( array $locations ): array {
        return array_map(
            function ( $location ) {
                $row = [ 'ref' => (int) $location['location_id'] ]
                    + ArrayUtils::pick( $location, self::LOCATION_KEYS )
                    + [
                        'transient_cover_url'     => $location['transient_cover_url'] ?? '',
                        'unavailable_service_ids' => Rows::int_list( $location['unavailable_service_ids'] ?? [] ),
                        'unavailable_agent_ids'   => Rows::int_list( $location['unavailable_agent_ids'] ?? [] ),
                    ];
                if ( ! empty( $location['transient_gallery_urls'] ) ) {
                    $row['transient_gallery_urls'] = $location['transient_gallery_urls'];
                }
                return $row;
            },
            $locations
        );
    }

    public function import( array $data, IdMap $map, bool $as_demo_data ): SectionResult {
        $result = new SectionResult();
        if ( empty( $data ) ) {
            return $result;
        }
        if ( ! $this->is_available() ) {
            $result->skip( 'Locations', 'The Location addon is not active.', count( $data ) );
            return $result;
        }

        $locations_service = call_user_func( [ self::SERVICE_CLASS, 'get_instance' ] );
        $created_locations = [];
        $image_url_map     = [];
        $clean             = CleanService::get_instance();
        $kept_locations    = $as_demo_data ? self::kept_names( $locations_service, $clean->kept_ids( 'locations' ) ) : [];

        foreach ( array_values( $data ) as $i => $location_data ) {
            $label  = Rows::label( $location_data, 'Location', $i );
            $errors = self::validate_location( $location_data );
            if ( ! empty( $errors ) ) {
                $result->skip( $label, implode( ' ', $errors ) );
                continue;
            }

            try {
                list( $attributes, $dropped ) = self::prepare_location( $location_data, $map );

                $kept_id = array_search( $attributes['name'] ?? null, $kept_locations, true );
                if ( false === $kept_id ) {
                    $saved = $locations_service->insert( $attributes );
                } else {
                    $locations_service->update( $kept_id, $attributes + self::TAKEOVER_RESET );
                    $saved = $locations_service->find_by_id( $kept_id );
                    unset( $kept_locations[ $kept_id ] );
                    $clean->release_kept( 'locations', $kept_id );
                }
                $result->add_imported( IdMap::LOCATION, $saved->location_id );
                if ( isset( $location_data['ref'] ) ) {
                    $map->set( IdMap::LOCATION, $location_data['ref'], $saved->location_id );
                }
            } catch ( \Exception $e ) {
                Logger::log_throwable( $e );
                $result->skip( $label, $e->getMessage() );
                continue;
            }//end try

            if ( $dropped > 0 ) {
                $result->warn( $label, sprintf( '%d unavailable service/agent link(s) dropped: the record was not imported.', $dropped ) );
            }

            $created_locations[] = $saved;
            $uploads             = Rows::image_uploads( $location_data, self::IMAGE_COLUMNS );
            if ( ! empty( $uploads ) ) {
                $image_url_map[ $saved->location_id ] = $uploads;
            }
        }//end foreach

        if ( $as_demo_data && ! empty( $result->created( IdMap::LOCATION ) ) ) {
            $clean->mark_imported_locations( $result->created( IdMap::LOCATION ) );
            self::remove_placeholder( $locations_service, $result->created( IdMap::LOCATION ) );
        }

        ImageUploadTask::get_instance()->dispatch_upload_covers( $created_locations, $image_url_map, 'location', $as_demo_data );

        return $result;
    }

    /**
     * Demo locations a clean kept (CleanService::kept_ids()); a demo import takes over the one with the same name.
     *
     * @param  object $locations_service LocationsService.
     * @param  int[]  $ids
     * @return array<int, string> id => name
     */
    private static function kept_names( $locations_service, array $ids ): array {
        $names = [];
        foreach ( $ids as $id ) {
            try {
                $names[ (int) $id ] = $locations_service->find_by_id( (int) $id )->name;
            } catch ( \Exception $e ) {
                // Deleted since the clean: nothing to take over.
                continue;
            }
        }
        return $names;
    }

    /**
     * The Location add-on creates a blank "Main Location" on activation. Once a template brings its own
     * locations, an untouched one would be the first card customers see. delete() keeps it when an
     * appointment uses it.
     *
     * @param object $locations_service LocationsService.
     * @param int[]  $created_ids       Locations this import created.
     */
    private static function remove_placeholder( $locations_service, array $created_ids ): void {
        $created_ids = array_map( 'intval', $created_ids );
        foreach ( $locations_service->find_where_with_info( [] ) as $location ) {
            $untouched = 'Main Location' === $location->name && '' === (string) $location->address
                && '' === (string) $location->map_link && empty( $location->cover_id );
            if ( ! $untouched || in_array( (int) $location->location_id, $created_ids, true ) ) {
                continue;
            }
            try {
                $locations_service->delete( (int) $location->location_id );
            } catch ( \Exception $e ) {
                // In use: it stays.
                continue;
            }
        }
    }

    /**
     * Attributes for LocationsService::insert(), with unavailable links pointed at the target's records.
     *
     * @param  array $row A valid location row.
     * @param  IdMap $map
     * @return array{0: array, 1: int} Attributes, and links with no target.
     */
    public static function prepare_location( array $row, IdMap $map ): array {
        $attributes = ArrayUtils::pick( $row, self::LOCATION_KEYS ) + [
            'address'   => '',
            'phone'     => '',
            'map_link'  => '',
            'activated' => true,
            'cover_id'  => null,
        ];

        $dropped = 0;
        $links   = [
            'unavailable_service_ids' => IdMap::SERVICE,
            'unavailable_agent_ids'   => IdMap::AGENT,
        ];
        foreach ( $links as $key => $type ) {
            if ( empty( $row[ $key ] ) ) {
                continue;
            }
            list( $attributes[ $key ], $count ) = $map->map_list( $type, $row[ $key ] );
            $dropped                           += $count;
        }

        return [ $attributes, $dropped ];
    }

    /**
     * @param  mixed $location
     * @return string[]
     */
    public static function validate_location( $location ): array {
        if ( ! is_array( $location ) ) {
            return [ 'must be an object.' ];
        }

        $errors = [];
        if ( empty( $location['name'] ) || ! is_string( $location['name'] ) ) {
            $errors[] = 'needs a name.';
        }
        foreach ( [ 'address', 'description', 'phone', 'map_link' ] as $key ) {
            if ( isset( $location[ $key ] ) && ! is_string( $location[ $key ] ) ) {
                $errors[] = "$key must be text.";
            }
        }
        foreach ( [ 'activated', 'weekly_schedule_enabled' ] as $key ) {
            if ( isset( $location[ $key ] ) && ! is_bool( $location[ $key ] ) ) {
                $errors[] = "$key must be true or false.";
            }
        }
        foreach ( [ 'weekly_schedule', 'highlights', 'unavailable_service_ids', 'unavailable_agent_ids' ] as $key ) {
            if ( isset( $location[ $key ] ) && ! is_array( $location[ $key ] ) ) {
                $errors[] = "$key must be a list or an object.";
            }
        }
        if ( ! empty( $location['weekly_schedule_enabled'] ) && is_array( $location['weekly_schedule'] ?? null ) ) {
            $errors = array_merge( $errors, Rows::schedule_errors( $location['weekly_schedule'], 'weekly_schedule', 'schedule' ) );
        }

        return array_merge(
            $errors,
            Rows::validate_url_field( $location, 'transient_cover_url' ),
            Rows::validate_url_list_field( $location, 'transient_gallery_urls' )
        );
    }
}
