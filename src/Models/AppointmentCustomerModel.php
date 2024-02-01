<?php
namespace Bookster\Models;

use TenQuality\WP\Database\Traits\DataModelTrait;

/**
 * Appointment => Customer, One To Many Model
 */
class AppointmentCustomerModel extends BaseDataModel {

    use DataModelTrait;

    const TABLE      = 'bookster_appointment_customers';
    protected $table = self::TABLE;

    protected $primary_key = 'appointment_customer_id';
    protected $properties  = [
        'appointment_customer_id',
        'appointment_id',
        'customer_id',
    ];

    /** Properties used for keyword search */
    protected static $keywords = [];

    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table           = $wpdb->prefix . self::TABLE;

        return "CREATE TABLE $table (
            appointment_customer_id bigint(20) unsigned NOT NULL auto_increment,
            appointment_id bigint(20) unsigned NOT NULL,
            customer_id bigint(20) unsigned NOT NULL,
            PRIMARY KEY  (appointment_customer_id),
            UNIQUE KEY appt_customer_idx (appointment_id, customer_id)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'appointment_customer_id',
        'appointment_id',
        'customer_id',
    ];
}

add_filter(
    'data_model_' . AppointmentCustomerModel::TABLE,
    [ BaseDataModel::class, 'cast_attributes' ]
);
