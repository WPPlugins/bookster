<?php
namespace Bookster\Models;

use TenQuality\WP\Database\QueryBuilder;

trait BooksterDataModelTrait {

    /**
     * Returns a collection of models.
     *
     * @since 1.0.0
     * @param array  $args
     * @param string $alias SQL table alias.
     * @return QueryBuilder
     */
    public static function create_where_builder( $args = [], $alias = false ): QueryBuilder {
        // Pull specific data from args
        $limit = isset( $args['limit'] ) ? $args['limit'] : null;
        unset( $args['limit'] );
        $offset = isset( $args['offset'] ) ? $args['offset'] : 0;
        unset( $args['offset'] );
        $keywords = isset( $args['keywords'] ) ? $args['keywords'] : null;
        unset( $args['keywords'] );
        $keywords_separator = isset( $args['keywords_separator'] ) ? $args['keywords_separator'] : ' ';
        unset( $args['keywords_separator'] );
        $order_by = isset( $args['order_by'] ) ? $args['order_by'] : null;
        unset( $args['order_by'] );
        $order = isset( $args['order'] ) ? $args['order'] : 'ASC';
        unset( $args['order'] );
        $in_args = isset( $args['in_args'] ) ? $args['in_args'] : [];
        unset( $args['in_args'] );

        if ( false === $alias ) {
            $alias = self::TABLE;
        }

        // Build query and retrieve
        $builder = new QueryBuilder( self::TABLE . '_where' );
        $builder->from( self::TABLE . ' as `' . $alias . '`' )
            ->keywords( $keywords, static::$keywords, $keywords_separator )
            ->where( $args )
            ->order_by( $order_by, $order )
            ->limit( $limit )
            ->offset( $offset );

        foreach ( $in_args as $column => $in_arg ) {
            global $wpdb;
            $values      = $in_arg['values'];
            $placeholder = $in_arg['placeholder'];
            $alias_arg   = $in_arg['alias'] ?? $alias;

            $in_query = call_user_func_array(
                [ $wpdb, 'prepare' ],
                array_merge(
                    [ "$alias_arg.$column IN (" . implode( ', ', array_fill( 0, count( $values ), $placeholder ) ) . ')' ],
                    $values
                )
            );

            $builder->where( [ 'raw' => $in_query ] );
        }

        return $builder;
    }
}
