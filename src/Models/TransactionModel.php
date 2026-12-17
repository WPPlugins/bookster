<?php
namespace Bookster\Models;

use Bookster\Features\Record\RecordTypes;
use Bookster\Models\Database\DataModel;

/**
 * Transaction Model
 *
 * @property int     $transaction_id
 * @property string  $transaction_secret_id
 * @property ?int    $booking_id
 * @property ?int    $appointment_id
 * @property ?int    $customer_id
 * @property ?int    $order_id  Set when the payment is for an order; it is allocated across the order's bookings.
 * @property string  $transaction_type TransactionTypeEnum; rows from before 3.5 read `payment`.
 * @property ?int    $parent_id The payment a refund belongs to.
 * @property ?string $payable_type What the money is for (RecordTypes); null on rows from before 3.5.
 * @property ?int    $payable_id
 * @property string  $payment_gateway
 * @property string  $amount Decimal, signed: payment +, refund −, adjustment either.
 * @property string  $transaction_status
 * @property ?string $transaction_message
 * @property ?string $transaction_link
 * @property ?object $transaction_meta
 * @property string  $created_at
 * @property string  $updated_at
 */
class TransactionModel extends DataModel {

    const TABLE = 'bookster_transactions';

    protected $primary_key = 'transaction_id';
    protected $properties  = [
        'transaction_id',
        'transaction_secret_id',
        'booking_id',
        'appointment_id',
        'customer_id',
        'order_id',
        'transaction_type',
        'parent_id',
        'payable_type',
        'payable_id',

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
        $tablename       = static::get_tablename();

        return "CREATE TABLE $tablename (
            transaction_id bigint(20) unsigned NOT NULL auto_increment,
            transaction_secret_id varchar(255),
            booking_id bigint(20) unsigned,
            appointment_id bigint(20) unsigned,
            customer_id bigint(20) unsigned,
            order_id bigint(20) unsigned,
            transaction_type varchar(20) NOT NULL default 'payment',
            parent_id bigint(20) unsigned,
            payable_type varchar(32),
            payable_id bigint(20) unsigned,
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
            KEY appt_customer_idx (appointment_id, customer_id),
            KEY booking_id_idx (booking_id),
            KEY order_id_idx (order_id),
            KEY payable_idx (payable_type, payable_id),
            KEY parent_id_idx (parent_id)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'transaction_id',
        'booking_id',
        'appointment_id',
        'customer_id',
        'order_id',
        'parent_id',
        'payable_id',
    ];

    protected static $json_attributes = [
        'transaction_meta',
    ];

    /**
     * What the money is for. Rows from before 3.5 have no payable columns and read it from their links.
     *
     * @return array{type: string, id: int}|null
     */
    public function payable_ref(): ?array {
        // Read into locals: DataModel has no __isset, so empty() on an attribute is always true.
        $type = (string) $this->payable_type;
        $id   = (int) $this->payable_id;
        if ( '' !== $type && $id > 0 ) {
            return [
                'type' => $type,
                'id'   => $id,
            ];
        }
        $order_id   = (int) $this->order_id;
        $booking_id = (int) $this->booking_id;
        if ( $order_id > 0 ) {
            return [
                'type' => RecordTypes::ORDER,
                'id'   => $order_id,
            ];
        }
        if ( $booking_id > 0 ) {
            return [
                'type' => RecordTypes::BOOKING,
                'id'   => $booking_id,
            ];
        }
        return null;
    }

    public function to_client_array() {
        $transaction_array = $this->to_array();

        unset( $transaction_array['transaction_secret_id'] );
        unset( $transaction_array['transaction_message'] );
        unset( $transaction_array['transaction_link'] );
        unset( $transaction_array['transaction_meta'] );

        return $transaction_array;
    }
}
