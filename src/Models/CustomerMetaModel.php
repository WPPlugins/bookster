<?php
namespace Bookster\Models;

use TenQuality\WP\Database\Traits\DataModelTrait;

/**
 * Customer Meta Model
 */
class CustomerMetaModel extends BaseDataModel {

    use DataModelTrait;
    use BooksterDataModelTrait;

    const TABLE      = 'bookster_customer_metas';
    protected $table = self::TABLE;

    protected $primary_key = 'customer_meta_id';
    protected $properties  = [
        'customer_meta_id',
        'customer_id',
        'meta_key',
        'meta_value',
    ];

    /** Properties used for keyword search */
    protected static $keywords = [];

    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table           = $wpdb->prefix . self::TABLE;

        return "CREATE TABLE $table (
            customer_meta_id bigint(20) unsigned NOT NULL auto_increment,
            customer_id bigint(20) unsigned NOT NULL,
            meta_key varchar(127) NOT NULL,
            meta_value longtext NOT NULL,
            PRIMARY KEY  (customer_meta_id),
            UNIQUE KEY meta_key_idx (customer_id, meta_key)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'customer_meta_id',
        'customer_id',
    ];

    protected static $json_attributes = [
        'meta_value',
    ];
}

add_filter(
    'data_model_' . CustomerMetaModel::TABLE,
    [ BaseDataModel::class, 'cast_attributes' ]
);
