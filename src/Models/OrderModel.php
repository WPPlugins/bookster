<?php
namespace Bookster\Models;

use Bookster\Models\Database\DataModel;

/**
 * Order — groups bookings. Total, paid and status are derived from its child bookings, never stored.
 *
 * @property int     $order_id
 * @property ?int    $customer_id
 * @property string  $source  What created the order, e.g. `booking_form`, `admin`, or an addon slug.
 * @property string  $policy  Child-action policy, set at creation and never edited. See OrderPolicy.
 * @property ?string $ref     The code people quote, without its `OR-`.
 * @property string  $created_at
 * @property string  $updated_at
 */
class OrderModel extends DataModel {

    const TABLE = 'bookster_orders';

    protected $primary_key          = 'order_id';
    protected $properties           = [
        'order_id',
        'customer_id',
        'source',
        'policy',
        'kind',
        'ref',

        'created_at',
        'updated_at',
    ];
    protected $protected_properties = [
        'order_id',
        'ref',
        'created_at',
        'updated_at',
    ];

    protected $read_only_properties = [ 'ref' ];

    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $tablename       = static::get_tablename();

        return "CREATE TABLE $tablename (
            order_id bigint(20) unsigned NOT NULL auto_increment,
            customer_id bigint(20) unsigned,
            source varchar(50) NOT NULL default '',
            policy varchar(20) NOT NULL default 'linked',
            kind varchar(20) NOT NULL default '',
            ref char(6) default NULL,
            created_at timestamp NOT NULL default CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL default CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (order_id),
            UNIQUE KEY ref_idx (ref),
            KEY customer_id_idx (customer_id)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'order_id',
        'customer_id',
    ];
}
