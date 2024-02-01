<?php
namespace Bookster\Models;

use TenQuality\WP\Database\Traits\DataModelTrait;

/**
 * Service Category Model
 */
class ServiceCategoryModel extends BaseDataModel {

    use DataModelTrait;

    const TABLE      = 'bookster_service_categories';
    protected $table = self::TABLE;

    protected $primary_key = 'service_category_id';
    protected $properties  = [
        'service_category_id',
        'name',
        'description',
        'position',
        'theme_color',

        'created_at',
        'updated_at',
    ];

    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table           = $wpdb->prefix . self::TABLE;

        return "CREATE TABLE $table (
            service_category_id bigint(20) unsigned NOT NULL auto_increment,
            name varchar(255) NOT NULL default '',
            description text,
            position smallint(6) NOT NULL default 1,
            theme_color varchar(10) NOT NULL default '#66cc8a',
            created_at timestamp NOT NULL default CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL default CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (service_category_id),
            UNIQUE KEY position_idx (position)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'service_category_id',
        'position',
    ];
}

add_filter(
    'data_model_' . ServiceCategoryModel::TABLE,
    [ BaseDataModel::class, 'cast_attributes' ]
);
