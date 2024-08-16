<?php
namespace Bookster\Models;

use TenQuality\WP\Database\Abstracts\DataModel;

/**
 * Base Model
 */
abstract class BaseDataModel extends DataModel {

    protected static $integer_attributes = [];

    protected static $boolean_attributes = [];

    /** Save as json string, parse as php stdClass */
    protected static $json_attributes = [];

    /** Save as json string, parse as php array */
    protected static $jsonarr_attributes = [];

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
                $model->attributes[ $attribute ] = json_decode( $model->attributes[ $attribute ], false );
            }
        }

        foreach ( $model::$jsonarr_attributes as $attribute ) {
            if ( isset( $model->attributes[ $attribute ] ) ) {
                $model->attributes[ $attribute ] = json_decode( $model->attributes[ $attribute ], true );
            }
        }

        return $model;
    }

    /**
     * Default model constructor.
     *
     * @since 1.0.0
     *
     * @param array $attributes
     * @param mixed $id
     */
    public function __construct( $attributes = [], $id = null ) {
        parent::__construct( $attributes, $id );

        $this->properties = apply_filters( 'bookster_data_model_' . $this->table . '_properties', $this->properties );
    }

    public function save( $force_insert = false ) {
        $success = parent::save( $force_insert );

        do_action( 'bookster_data_model_' . $this->table . '_after_save', $this, $success );
        return $success;
    }

    public function update( $data = [] ) {
        $success = parent::update( $data );

        if ( empty( $data ) || ! is_array( $data ) ) {
            return;
        }
        foreach ( $data as $key => $value ) {
            $this->$key = $value;
        }
        do_action( 'bookster_data_model_' . $this->table . '_after_save', $this, $success );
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
        foreach ( static::$jsonarr_attributes as $attribute ) {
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
