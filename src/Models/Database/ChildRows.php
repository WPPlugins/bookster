<?php
namespace Bookster\Models\Database;

/**
 * Child records for a page of parent rows: one `IN (...)` query, grouped in PHP.
 * Avoid JSON aggregates in SQL: MariaDB truncates them at group_concat_max_len,
 * and older MySQL / MariaDB lack them.
 */
class ChildRows {

    /**
     * Prepared `column IN (...)` for integer ids; null when there are none.
     *
     * @param array  $ids
     * @param string $column
     */
    public static function in( array $ids, string $column ): ?string {
        $ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
        if ( empty( $ids ) ) {
            return null;
        }
        return DataModel::build_in_query( $ids, '%d', $column );
    }

    /**
     * Rows grouped by an integer column, row order kept.
     *
     * @param array[] $rows
     * @param string  $column
     * @return array<int, array[]>
     */
    public static function group( array $rows, string $column ): array {
        $groups = [];
        foreach ( $rows as $row ) {
            $groups[ (int) $row[ $column ] ][] = $row;
        }
        return $groups;
    }
}
