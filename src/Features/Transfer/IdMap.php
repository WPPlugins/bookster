<?php
namespace Bookster\Features\Transfer;

/**
 * Source-site ID => target-site ID, per record type.
 *
 * Filled while importing, so later sections can point their links at the new records.
 */
class IdMap {

    public const SERVICE_CATEGORY = 'service_category';
    public const SERVICE          = 'service';
    public const AGENT            = 'agent';
    public const LOCATION         = 'location';
    public const EXTRA            = 'extra';

    /** @var array<string, array<string, int|string>> */
    private $map = [];

    /**
     * @param string     $type      One of the class constants.
     * @param int|string $source_id
     * @param int|string $target_id
     */
    public function set( string $type, $source_id, $target_id ): void {
        $this->map[ $type ][ (string) $source_id ] = $target_id;
    }

    /**
     * @param  string     $type
     * @param  int|string $source_id
     * @return int|string|null Null when the source record was not imported.
     */
    public function get( string $type, $source_id ) {
        return $this->map[ $type ][ (string) $source_id ] ?? null;
    }

    /**
     * Map a list of source IDs, dropping the ones with no target.
     *
     * @param  string            $type
     * @param  array<int|string> $source_ids
     * @return array{0: array<int|string>, 1: int} Target IDs, and how many were dropped.
     */
    public function map_list( string $type, array $source_ids ): array {
        $target_ids = [];
        $dropped    = 0;
        foreach ( $source_ids as $source_id ) {
            $target_id = $this->get( $type, $source_id );
            if ( null === $target_id ) {
                ++$dropped;
                continue;
            }
            $target_ids[] = $target_id;
        }
        return [ $target_ids, $dropped ];
    }

    /** For keeping one map across the setup wizard's step requests. */
    public function to_array(): array {
        return $this->map;
    }

    /**
     * @param mixed $data What to_array() returned; anything else gives an empty map.
     */
    public static function from_array( $data ): self {
        $map = new self();
        if ( is_array( $data ) ) {
            foreach ( $data as $type => $ids ) {
                if ( is_array( $ids ) ) {
                    $map->map[ (string) $type ] = $ids;
                }
            }
        }
        return $map;
    }
}
