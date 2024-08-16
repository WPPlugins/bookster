<?php
namespace Bookster\Models;

use TenQuality\WP\Database\Traits\DataModelTrait;

/**
 * Appointment Meta Model
 */
class AppointmentMetaModel extends BaseDataModel {

    use DataModelTrait;
    use BooksterDataModelTrait;

    const TABLE      = 'bookster_appointment_metas';
    protected $table = self::TABLE;

    protected $primary_key = 'appointment_meta_id';
    protected $properties  = [
        'appointment_meta_id',
        'appointment_id',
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
            appointment_meta_id bigint(20) unsigned NOT NULL auto_increment,
            appointment_id bigint(20) unsigned NOT NULL,
            meta_key varchar(127) NOT NULL,
            meta_value longtext NOT NULL,
            PRIMARY KEY  (appointment_meta_id),
            UNIQUE KEY meta_key_idx (appointment_id, meta_key)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'appointment_meta_id',
        'appointment_id',
    ];

    protected static $jsonarr_attributes = [
        'meta_value',
    ];
}

add_filter(
    'data_model_' . AppointmentMetaModel::TABLE,
    [ BaseDataModel::class, 'cast_attributes' ]
);
