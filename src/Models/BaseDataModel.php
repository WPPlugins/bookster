<?php
namespace Bookster\Models;

use TenQuality\WP\Database\Abstracts\DataModel;

/**
 * Base Model
 */
abstract class BaseDataModel extends DataModel {

    protected static $integer_attributes = [];

    protected static $boolean_attributes = [];

    protected static $json_attributes = [];

    public static function get_tablename() {
        global $wpdb;
        return $wpdb->prefix . static::TABLE;
    }

    /**
     * @param  BaseDataModel $model
     * @return BaseDataModel
     */
    public static function cast_attributes( $model ) {
        foreach ( $model::$integer_attributes as $attribute ) {
            if ( isset( $model->attributes[ $attribute ] ) ) {
                $model->attributes[ $attribute ] = (int) $model->attributes[ $attribute ];
            }
        }
        foreach ( $model::$boolean_attributes as $attribute ) {
            if ( isset( $model->attributes[ $attribute ] ) ) {
                $model->attributes[ $attribute ] = (bool) $model->attributes[ $attribute ];
            }
        }
        foreach ( $model::$json_attributes as $attribute ) {
            if ( isset( $model->attributes[ $attribute ] ) ) {
                $model->attributes[ $attribute ] = json_decode( $model->attributes[ $attribute ] );
            }
        }

        return $model;
    }

    /**
     * Cast some object column to text before saving.
     *
     * @param  array $data
     * @return array
     */
    public static function prepare_saved_data( array $data ) {
        foreach ( static::$json_attributes as $attribute ) {
            if ( isset( $data[ $attribute ] ) ) {
                $data[ $attribute ] = wp_json_encode( $data[ $attribute ] );
            }
        }

        return $data;
    }

    /**
     * Cast query params from string to correct type.
     *
     * @param  array $args
     * @return array
     */
    public static function parse_query_params( array $args ) {
        foreach ( static::$integer_attributes as $attribute ) {
            if ( isset( $args[ $attribute ] ) ) {
                $args[ $attribute ] = (int) $args[ $attribute ];
            }
        }
        foreach ( static::$boolean_attributes as $attribute ) {
            if ( isset( $args[ $attribute ] ) ) {
                $args[ $attribute ] = 'false' === $args[ $attribute ] ? false : true;
            }
        }
        return $args;
    }
}
