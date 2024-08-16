<?php
namespace Bookster\Models;

use TenQuality\WP\Database\Traits\DataModelTrait;

/**
 * Customer Model
 *
 * @property int $customer_id
 * @property int $wp_user_id
 */
class CustomerModel extends BaseDataModel {

    use DataModelTrait;
    use BooksterDataModelTrait;

    const TABLE      = 'bookster_customers';
    protected $table = self::TABLE;

    protected $primary_key = 'customer_id';
    protected $properties  = [
        'customer_id',
        'wp_user_id',
        'first_name',
        'last_name',
        'email',
        'phone',

        'avatar_id',
        'customer_note',
        'admin_note',

        'transient_avatar_url',
        'wp_user_display_name',
        'created_at',
        'updated_at',
    ];

    protected static $keywords = [ 'first_name', 'last_name', 'email', 'phone' ];

    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table           = $wpdb->prefix . self::TABLE;

        return "CREATE TABLE $table (
            customer_id bigint(20) unsigned NOT NULL auto_increment,
            wp_user_id bigint(20) unsigned,
            first_name varchar(127) NOT NULL,
            last_name varchar(127) NOT NULL,
            email varchar(127) NOT NULL,
            phone varchar(127),
            customer_note text, 
            admin_note text,
            avatar_id bigint(20) unsigned,
            created_at timestamp NOT NULL default CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL default CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (customer_id),
            UNIQUE KEY email_idx (email),
            UNIQUE KEY wp_user_idx (wp_user_id)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'customer_id',
        'wp_user_id',
        'avatar_id',
    ];

    protected function getTransient_avatar_urlAlias() {
        if ( isset( $this->attributes['transient_avatar_url'] ) ) {
            return $this->attributes['transient_avatar_url'];
        }
        if ( ! $this->avatar_id ) {
            return '';
        }
        $this->attributes['transient_avatar_url'] = wp_get_attachment_image_url( $this->avatar_id, 'thumbnail' );
        return $this->attributes['transient_avatar_url'];
    }

    public function to_array_for_customer_role() {
        $arr = $this->toArray();
        unset( $arr['admin_note'] );
        return $arr;
    }
}

add_filter(
    'data_model_' . CustomerModel::TABLE,
    [ BaseDataModel::class, 'cast_attributes' ]
);

add_filter(
    'data_model_' . CustomerModel::TABLE . '_excluded_save_fields',
    function( $protected_properties ) {
        $protected_properties[] = 'transient_avatar_url';
        $protected_properties[] = 'wp_user_display_name';
        return $protected_properties;
    }
);
