<?php
namespace Bookster\Models;

use Bookster\Models\Database\DataModel;

/**
 * Order Meta Model
 *
 * @property int $order_meta_id
 * @property int $order_id
 * @property string $meta_key
 * @property mixed $meta_value
 */
class OrderMetaModel extends DataModel {

    const TABLE = 'bookster_order_metas';

    protected $primary_key = 'order_meta_id';
    protected $properties  = [
        'order_meta_id',
        'order_id',
        'meta_key',
        'meta_value',
    ];

    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $tablename       = static::get_tablename();

        return "CREATE TABLE $tablename (
            order_meta_id bigint(20) unsigned NOT NULL auto_increment,
            order_id bigint(20) unsigned NOT NULL,
            meta_key varchar(127) NOT NULL,
            meta_value longtext NOT NULL,
            PRIMARY KEY  (order_meta_id),
            UNIQUE KEY meta_key_idx (order_id, meta_key)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'order_meta_id',
        'order_id',
    ];

    protected static $jsonarr_attributes = [
        'meta_value',
    ];
}
