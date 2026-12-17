<?php
namespace Bookster\Features\Transfer\Sections;

use Bookster\Engine\Tasks\ImageUploadTask;
use Bookster\Features\Transfer\IdMap;
use Bookster\Features\Transfer\Rows;
use Bookster\Features\Transfer\SectionResult;
use Bookster\Features\Utils\ArrayUtils;
use Bookster\Features\Utils\RandomUtils;
use Bookster\Services\CleanService;
use Bookster\Features\Transfer\TransferSection;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Service extras (Extra Options add-on). `unavailable_services` holds service refs.
 *
 * @method static ExtrasSection get_instance()
 */
class ExtrasSection implements TransferSection {
    use SingletonTrait;

    public const SERVICE_CLASS = 'Bookster_Extra_Options\Services\ExtrasService';

    /** Stored keys an imported extra keeps; see the add-on's `extra.schema.ts`. */
    public const EXTRA_KEYS = [
        'name',
        'description',
        'activated',
        'type',
        'price',
        'duration',
        'quantity',
        'unit_label',
        'fee',
        'choices',
        'charge',
        'unavailable_services',
    ];

    public function key(): string {
        return 'extras';
    }

    public function is_available(): bool {
        return class_exists( self::SERVICE_CLASS );
    }

    public function export(): array {
        if ( ! $this->is_available() ) {
            return [];
        }

        $extras = array_map(
            function ( $extra ) {
                $extra['transient_cover_url'] = Rows::attachment_url( $extra['cover_id'] ?? null );
                return $extra;
            },
            (array) call_user_func( [ self::SERVICE_CLASS, 'get_instance' ] )->get_data()
        );

        return self::shape( $extras );
    }

    /**
     * @param  array[] $extras Stored extras.
     * @return array[]
     */
    public static function shape( array $extras ): array {
        return array_values(
            array_map(
                function ( $extra, $index ) {
                    // Old rows may lack an id; the position keeps refs unique within the file.
                    $ref = ! empty( $extra['extra_id'] ) ? $extra['extra_id'] : '#' . $index;
                    unset( $extra['extra_id'], $extra['cover_id'] );
                    $extra['unavailable_services'] = Rows::int_list( $extra['unavailable_services'] ?? [] );
                    return [ 'ref' => (string) $ref ] + $extra;
                },
                $extras,
                array_keys( $extras )
            )
        );
    }

    public function import( array $data, IdMap $map, bool $as_demo_data ): SectionResult {
        $result        = new SectionResult();
        $all_extras    = get_option( CleanService::EXTRAS_OPTION, [] );
        $all_extras    = is_array( $all_extras ) ? $all_extras : [];
        $cover_url_map = [];

        foreach ( array_values( $data ) as $i => $extra_data ) {
            $label  = Rows::label( $extra_data, 'Extra', $i );
            $errors = self::validate_extra( $extra_data );
            if ( ! empty( $errors ) ) {
                $result->skip( $label, implode( ' ', $errors ) );
                continue;
            }

            list( $extra, $dropped ) = self::prepare_extra( $extra_data, RandomUtils::gen_unique_id(), $map );

            $all_extras[] = $extra;
            $result->add_imported( IdMap::EXTRA, $extra['extra_id'] );
            if ( isset( $extra_data['ref'] ) ) {
                $map->set( IdMap::EXTRA, $extra_data['ref'], $extra['extra_id'] );
            }
            if ( $dropped > 0 ) {
                $result->warn( $label, sprintf( '%d unavailable service link(s) dropped: the service was not imported.', $dropped ) );
            }
            if ( ! empty( $extra_data['transient_cover_url'] ) ) {
                $cover_url_map[ $extra['extra_id'] ] = $extra_data['transient_cover_url'];
            }
        }//end foreach

        $created_ids = $result->created( IdMap::EXTRA );
        if ( empty( $created_ids ) ) {
            return $result;
        }

        update_option( CleanService::EXTRAS_OPTION, $all_extras );
        if ( $as_demo_data ) {
            CleanService::get_instance()->mark_imported_extras( $created_ids );
        }
        ImageUploadTask::get_instance()->dispatch_upload_covers( $created_ids, $cover_url_map, 'extra', $as_demo_data );

        return $result;
    }

    /**
     * The stored extra: a new ID, no cover yet, service links pointed at the target's services.
     *
     * @param  array  $row      A valid extra row.
     * @param  string $extra_id New ID on the target.
     * @param  IdMap  $map
     * @return array{0: array, 1: int} The extra, and how many service links had no target.
     */
    public static function prepare_extra( array $row, string $extra_id, IdMap $map ): array {
        $extra             = ArrayUtils::pick( $row, self::EXTRA_KEYS );
        $extra['extra_id'] = $extra_id;

        $dropped = 0;
        if ( ! empty( $row['unavailable_services'] ) ) {
            list( $extra['unavailable_services'], $dropped ) = $map->map_list( IdMap::SERVICE, $row['unavailable_services'] );
        }
        return [ $extra, $dropped ];
    }

    /**
     * @param  mixed $extra
     * @return string[]
     */
    public static function validate_extra( $extra ): array {
        if ( ! is_array( $extra ) ) {
            return [ 'must be an object.' ];
        }

        $errors = [];
        if ( empty( $extra['name'] ) || ! is_string( $extra['name'] ) ) {
            $errors[] = 'needs a name.';
        }
        if ( isset( $extra['unavailable_services'] ) && ! is_array( $extra['unavailable_services'] ) ) {
            $errors[] = 'unavailable_services must be a list.';
        }
        foreach ( [ 'description', 'unit_label' ] as $key ) {
            if ( isset( $extra[ $key ] ) && ! is_string( $extra[ $key ] ) ) {
                $errors[] = "$key must be text.";
            }
        }
        if ( isset( $extra['activated'] ) && ! is_bool( $extra['activated'] ) ) {
            $errors[] = 'activated must be true or false.';
        }
        foreach ( [ 'price', 'duration' ] as $key ) {
            if ( isset( $extra[ $key ] ) && ! self::is_amount( $extra[ $key ] ) ) {
                $errors[] = "$key must be a number of 0 or more.";
            }
        }
        if ( isset( $extra['type'] ) && ! in_array( $extra['type'], [ 'yes_no', 'quantity', 'choices' ], true ) ) {
            $errors[] = 'type must be yes_no, quantity or choices.';
        }
        if ( isset( $extra['charge'] ) && ! in_array( $extra['charge'], [ 'each', 'visit' ], true ) ) {
            $errors[] = 'charge must be each or visit.';
        }
        if ( isset( $extra['quantity'] ) ) {
            $quantity = $extra['quantity'];
            if ( ! is_array( $quantity ) || ( isset( $quantity['max'] ) && ( ! self::is_amount( $quantity['max'] ) || $quantity['max'] <= 0 ) )
                || ( isset( $quantity['activated'] ) && ! in_array( $quantity['activated'], [ 'enable', 'disable' ], true ) ) ) {
                $errors[] = 'quantity must be an object with a max above 0.';
            }
        }
        if ( isset( $extra['fee'] ) && ( ! is_array( $extra['fee'] ) || ! is_string( $extra['fee']['label'] ?? null ) || ! self::is_amount( $extra['fee']['price'] ?? null ) ) ) {
            $errors[] = 'fee must have a label and a price of 0 or more.';
        }
        if ( isset( $extra['choices'] ) ) {
            $valid = is_array( $extra['choices'] );
            foreach ( $valid ? $extra['choices'] : [] as $choice ) {
                $valid = $valid && is_array( $choice ) && is_string( $choice['id'] ?? null ) && '' !== $choice['id']
                    && is_string( $choice['label'] ?? null ) && self::is_amount( $choice['price'] ?? null ) && self::is_amount( $choice['duration'] ?? null );
            }
            if ( ! $valid ) {
                $errors[] = 'choices must each have an id, a label, and a price and duration of 0 or more.';
            }
        }
        return array_merge( $errors, Rows::validate_url_field( $extra, 'transient_cover_url' ) );
    }

    /**
     * @param mixed $value
     */
    private static function is_amount( $value ): bool {
        return ( is_int( $value ) || is_float( $value ) ) && $value >= 0;
    }
}
