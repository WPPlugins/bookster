<?php
namespace Bookster\Models;

use TenQuality\WP\Database\Traits\DataModelTrait;

/**
 * Transaction Model
 */
class TransactionModel extends BaseDataModel {

    use DataModelTrait;

    const TABLE      = 'bookster_transactions';
    protected $table = self::TABLE;

    protected $primary_key = 'transaction_id';
    protected $properties  = [
        'transaction_id',
        'appointment_id',

        'payment_gateway',
        'amount',
        'transaction_status',
        'transaction_message',
        'transaction_link',
        'transaction_meta',

        'created_at',
        'updated_at',
    ];

    protected static $keywords = [];

    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table           = $wpdb->prefix . self::TABLE;

        return "CREATE TABLE $table (
            transaction_id bigint(20) unsigned NOT NULL auto_increment,
            appointment_id bigint(20) unsigned NOT NULL,
            payment_gateway varchar(255) NOT NULL,
            amount decimal(13,2) NOT NULL,
            transaction_status varchar(10) NOT NULL default 'succeeded',
            transaction_message text,
            transaction_link varchar(255),
            transaction_meta longtext,
            created_at timestamp NOT NULL default CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL default CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (transaction_id),
            KEY appointment_idx (appointment_id)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'transaction_id',
        'appointment_id',
    ];

    protected static $json_attributes = [
        'transaction_meta',
    ];
}

add_filter(
    'data_model_' . TransactionModel::TABLE,
    [ BaseDataModel::class, 'cast_attributes' ]
);
