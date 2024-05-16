<?php
namespace Bookster\Models;

use TenQuality\WP\Database\Traits\DataModelTrait;

/**
 * Service Meta Model
 */
class ServiceMetaModel extends BaseDataModel {

    use DataModelTrait;

    const TABLE      = 'bookster_service_metas';
    protected $table = self::TABLE;

    protected $primary_key = 'service_meta_id';
    protected $properties  = [
        'service_meta_id',
        'service_id',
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
            service_meta_id bigint(20) unsigned NOT NULL auto_increment,
            service_id bigint(20) unsigned NOT NULL,
            meta_key varchar(127) NOT NULL,
            meta_value longtext NOT NULL,
            PRIMARY KEY  (service_meta_id),
            UNIQUE KEY meta_key_idx (service_id, meta_key)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'service_meta_id',
        'service_id',
    ];
}

add_filter(
    'data_model_' . ServiceMetaModel::TABLE,
    [ BaseDataModel::class, 'cast_attributes' ]
);
