<?php

namespace Bookster\Engine\Tasks;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Logger;
use Bookster\Features\Tasks\BaseTask;
use Bookster\Features\Tasks\Dispatcher\AsyncDispatcher;
use Bookster\Services\AgentsService;
use Bookster\Services\CleanService;
use Bookster\Services\ImageService;
use Bookster\Services\ServicesService;

/**
 *
 * @method static ImageUploadTask get_instance()
 */
class ImageUploadTask extends BaseTask {
    use SingletonTrait;

    public const TASK_NAME = 'booskter_task_upload_images';

    private const UPLOADS_PER_TASK = 8;

    private const DEFAULT_COLUMNS = [
        'service'  => 'cover_id',
        'agent'    => 'avatar_id',
        'location' => 'cover_id',
        'extra'    => 'cover_id',
    ];

    /** @var ImageService */
    private $image_service;

    /** @var ServicesService */
    private $services_service;

    /** @var AgentsService */
    private $agents_service;

    /** @var CleanService */
    private $clean_service;

    protected function __construct() {
        $this->task_name        = static::TASK_NAME;
        $this->services_service = ServicesService::get_instance();
        $this->agents_service   = AgentsService::get_instance();
        $this->clean_service    = CleanService::get_instance();
        $this->image_service    = ImageService::get_instance();

        parent::init_hooks();
    }

    /**
     * Args:
     * - type: One of 'service', 'agent', 'location', 'extra'.
     * - created_records: The records created by the import, matching $type.
     * - image_url_map: Map of record ID => uploads, see upload_columns().
     *
     * @param array $args See Args above.
     */
    public function task_callback( $args ) {
        $type = $args['type'];

        if ( 'extra' === $type ) {
            $this->extra_task_callback( $args );
            return;
        }

        $update = $this->record_updater( $type );
        if ( $update ) {
            $this->record_task_callback( $args, $type . '_id', $update );
        }
    }

    /**
     * Uploads of one record: one URL for the type's default column, or column => URL (single image) | URL list (gallery).
     *
     * @param  string $type
     * @param  mixed  $uploads
     * @return array<string, string|string[]>
     */
    public static function upload_columns( string $type, $uploads ): array {
        if ( is_string( $uploads ) ) {
            $column = self::DEFAULT_COLUMNS[ $type ] ?? null;
            return '' === $uploads || null === $column ? [] : [ $column => $uploads ];
        }
        return is_array( $uploads ) ? $uploads : [];
    }

    /**
     * @param array  $created_records The records created by the import, matching $type.
     * @param array  $image_url_map   Map of record ID => uploads, see upload_columns().
     * @param string $type            One of 'service', 'agent', 'location', 'extra'.
     * @param bool   $track_imported  Whether uploaded attachments count as setup-wizard data (removed by its cleanup).
     */
    public function dispatch_upload_covers( array $created_records, array $image_url_map, string $type, bool $track_imported = true ) {

        if ( empty( $created_records ) || empty( $image_url_map ) ) {
            return;
        }

        if ( ! in_array( $type, [ 'service','agent', 'location', 'extra' ], true ) ) {
            LOGGER::log_error( 'ImageUploadTask::dispatch_upload_covers(): invalid type: ' . $type );
        }

        // Small queue items, so the dispatcher's time limit applies between uploads, not around all of them.
        foreach ( $this->chunk_records( $created_records, $image_url_map, $type ) as $records ) {
            $this->dispatch(
                [
                    'type'            => $type,
                    'created_records' => $records,
                    'image_url_map'   => $image_url_map,
                    'track_imported'  => $track_imported,
                ]
            );
        }
    }

    /**
     * @param mixed  $record A model, or an extra_id.
     * @param array  $image_url_map
     * @param string $type
     */
    private function record_upload_count( $record, array $image_url_map, string $type ): int {
        $id = 'extra' === $type ? $record : ( $record->{$type . '_id'} ?? null );
        if ( null === $id ) {
            return 0;
        }
        $count = 0;
        foreach ( self::upload_columns( $type, $image_url_map[ $id ] ?? null ) as $urls ) {
            $count += count( array_filter( (array) $urls ) );
        }
        return $count;
    }

    /**
     * Records with uploads, in groups of about UPLOADS_PER_TASK images.
     *
     * @param array  $created_records
     * @param array  $image_url_map
     * @param string $type
     * @return array[]
     */
    private function chunk_records( array $created_records, array $image_url_map, string $type ): array {
        $chunks  = [];
        $current = [];
        $count   = 0;
        foreach ( $created_records as $record ) {
            $uploads = $this->record_upload_count( $record, $image_url_map, $type );
            if ( 0 === $uploads ) {
                continue;
            }
            if ( ! empty( $current ) && $count + $uploads > self::UPLOADS_PER_TASK ) {
                $chunks[] = $current;
                $current  = [];
                $count    = 0;
            }
            $current[] = $record;
            $count    += $uploads;
        }
        if ( ! empty( $current ) ) {
            $chunks[] = $current;
        }
        return $chunks;
    }

    /**
     * @return AsyncDispatcher
     */
    protected function create_dispatcher() {
        return new AsyncDispatcher( $this->task_name );
    }

    /**
     * @param  string $type
     * @return callable|null fn( int $id, array $data ) saving the uploaded attachment ids.
     */
    private function record_updater( string $type ) {
        if ( 'service' === $type ) {
            return [ $this->services_service, 'update' ];
        }
        if ( 'agent' === $type ) {
            return [ $this->agents_service, 'update' ];
        }
        if ( 'location' === $type && class_exists( 'Bookster_Location\Services\LocationsService' ) ) {
            return [ \Bookster_Location\Services\LocationsService::get_instance(), 'update' ];
        }
        return null;
    }

    /**
     * Uploads each record's images, then saves all of that record's columns in one update.
     *
     * @param array    $args   Task args.
     * @param string   $id_key e.g. `service_id`.
     * @param callable $update See record_updater().
     */
    private function record_task_callback( array $args, string $id_key, callable $update ) {
        foreach ( $args['created_records'] as $record ) {
            $record_id      = $record->$id_key;
            $data           = [];
            $attachment_ids = [];

            foreach ( self::upload_columns( $args['type'], $args['image_url_map'][ $record_id ] ?? null ) as $column => $urls ) {
                $ids = [];
                foreach ( array_filter( (array) $urls ) as $url ) {
                    try {
                        list( $attachment_id, $created ) = $this->image_service->upload_image_status( $url );
                        if ( ! empty( $attachment_id ) ) {
                            $ids[] = $attachment_id;
                            if ( $created ) {
                                $attachment_ids[] = $attachment_id;
                            }
                        }
                    } catch ( \Exception $ex ) {
                        Logger::log_throwable( $ex );
                    }
                }
                if ( empty( $ids ) ) {
                    continue;
                }
                $data[ $column ] = is_array( $urls ) ? $ids : $ids[0];
            }//end foreach

            if ( empty( $data ) ) {
                continue;
            }
            if ( ! empty( $attachment_ids ) && ( $args['track_imported'] ?? true ) ) {
                $this->clean_service->mark_imported_attachments( $attachment_ids );
            }
            try {
                $update( $record_id, $data );
            } catch ( \Exception $ex ) {
                Logger::log_throwable( $ex );
            }
        }//end foreach
    }

    /**
     * Args:
     * - created_records: The extra_id values created by the import.
     * - image_url_map: Map of extra_id => cover image URL to upload.
     *
     * @param array $args See Args above.
     */
    private function extra_task_callback( array $args ) {
        $extra_ids     = $args['created_records'];
        $cover_url_map = $args['image_url_map'];

        $all_extras     = get_option( CleanService::EXTRAS_OPTION, [] );
        $attachment_ids = [];
        $updated        = false;

        foreach ( $all_extras as &$extra ) {
            if ( ! in_array( $extra['extra_id'], $extra_ids, true ) ) {
                continue;
            }

            $cover_url = $cover_url_map[ $extra['extra_id'] ] ?? null;
            if ( empty( $cover_url ) ) {
                continue;
            }

            try {
                list( $cover_id, $created ) = $this->image_service->upload_image_status( $cover_url );

                if ( empty( $cover_id ) ) {
                    continue;
                }

                $extra['cover_id'] = $cover_id;
                $updated           = true;
                if ( $created ) {
                    $attachment_ids[] = $cover_id;
                }
            } catch ( \Exception $ex ) {
                Logger::log_throwable( $ex );
                continue;
            }
        }//end foreach
        unset( $extra );

        if ( $updated ) {
            // The uploads are slow; another request may have changed the extras since they were read.
            $covers = array_column( $all_extras, 'cover_id', 'extra_id' );
            $latest = get_option( CleanService::EXTRAS_OPTION, [] );
            foreach ( $latest as &$extra ) {
                if ( in_array( $extra['extra_id'], $extra_ids, true ) && ! empty( $covers[ $extra['extra_id'] ] ) ) {
                    $extra['cover_id'] = $covers[ $extra['extra_id'] ];
                }
            }
            unset( $extra );
            update_option( CleanService::EXTRAS_OPTION, $latest );
        }

        if ( count( $attachment_ids ) > 0 && ( $args['track_imported'] ?? true ) ) {
            $this->clean_service->mark_imported_attachments( $attachment_ids );
        }
    }
}
