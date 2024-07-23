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
        'transaction_secret_id',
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
            transaction_secret_id varchar(255),
            appointment_id bigint(20) unsigned,
            payment_gateway varchar(255) NOT NULL,
            amount decimal(13,2) NOT NULL,
            transaction_status varchar(10) NOT NULL default 'created',
            transaction_message text,
            transaction_link varchar(255),
            transaction_meta longtext,
            created_at timestamp NOT NULL default CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL default CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (transaction_id),
            KEY transaction_secret_idx (transaction_secret_id),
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

    public function to_client_array() {
        $transaction_array = $this->toArray();

        unset( $transaction_array['transaction_secret_id'] );
        unset( $transaction_array['transaction_message'] );
        unset( $transaction_array['transaction_link'] );
        unset( $transaction_array['transaction_meta'] );

        return $transaction_array;
    }
}

add_filter(
    'data_model_' . TransactionModel::TABLE,
    [ BaseDataModel::class, 'cast_attributes' ]
);
