<?php
namespace Bookster\Models;

use Bookster\Models\Database\DataModel;

/**
 * Appointment => Customer, One To Many Model => save booking, payment
 *
 * @property int                $booking_id
 * @property int                $appointment_id
 * @property ?int               $customer_id
 * @property ?int               $order_id       Order this booking belongs to; null for a standalone booking.
 * @property ?string            $order_policy   Read-only, joined from the order: its stored policy.
 * @property ?string            $order_kind     Read-only, joined from the order: what it is (`series`, `stay`, `bundle`…), '' for none.
 * @property ?string            $book_status
 * @property int                $seats          Places this booking takes in its appointment; 1 unless the group addon sets it.
 * @property string             $total_amount
 * @property string             $paid_amount
 * @property string             $payment_status
 * @property ?string            $customer_note
 * @property array              $booking_details
 * @property ?array             $guest_info
 * @property CustomerModel|null $customer
 */
class BookingModel extends DataModel {

    const TABLE = 'bookster_bookings';

    protected $primary_key          = 'booking_id';
    protected $properties           = [
        'booking_id',
        'appointment_id',
        'customer_id',
        'order_id',
        'order_policy',
        'order_kind',

        'book_status',
        'seats',
        'total_amount',
        'paid_amount',
        'payment_status',
        'booking_details',

        'customer_note',
        'customer',
        'guest_info',
    ];
    protected $protected_properties = [
        'booking_id',
        'created_at',
        'updated_at',

        '_customer',
        'customer',
        'order_policy',
        'order_kind',
    ];

    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $tablename       = static::get_tablename();

        return "CREATE TABLE $tablename (
            booking_id bigint(20) unsigned NOT NULL auto_increment,
            appointment_id bigint(20) unsigned NOT NULL,
            customer_id bigint(20) unsigned,
            order_id bigint(20) unsigned,
            book_status varchar(10),
            seats smallint(5) unsigned NOT NULL default 1,
            total_amount decimal(13,2) NOT NULL default 0,
            paid_amount decimal(13,2) NOT NULL default 0,
            payment_status varchar(10) NOT NULL default 'incomplete',
            booking_details text,
            customer_note text,
            guest_info text,
            created_at timestamp NOT NULL default CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL default CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (booking_id),
            UNIQUE KEY appt_customer_idx (appointment_id, customer_id),
            KEY order_id_idx (order_id),
            KEY payment_status_idx (payment_status),
            KEY book_status_idx (book_status)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'booking_id',
        'appointment_id',
        'customer_id',
        'order_id',
        'seats',
    ];

    protected static $jsonarr_attributes = [
        'booking_details',
        '_customer',
        'guest_info',
    ];

    /**
     * Seats is at least 1 and fits the smallint column, whatever the payload sends.
     *
     * @param  mixed[] $data
     * @return mixed[]
     */
    public static function prepare_saved_data( array $data ) {
        if ( isset( $data['seats'] ) ) {
            $data['seats'] = min( 65535, max( 1, (int) $data['seats'] ) );
        }
        return parent::prepare_saved_data( $data );
    }

    protected function getCustomerAlias() {
        if ( isset( $this->attributes['customer'] ) ) {
            return $this->attributes['customer'];
        }

        if ( $this->_customer && isset( $this->_customer['customer_id'] ) ) {
            $this->attributes['customer'] = CustomerModel::init_from_data( $this->_customer );
            return $this->attributes['customer'];
        }

        if ( empty( $this->attributes['customer_id'] ) && ! empty( $this->attributes['guest_info'] ) ) {
            $guest_info = $this->attributes['guest_info'];
            $first_name = $guest_info['first_name'] ?? '';
            $last_name  = $guest_info['last_name'] ?? '';
            $email      = $guest_info['email'] ?? '';
            $phone      = $guest_info['phone'] ?? '';

            if ( '' === $first_name && '' === $last_name ) {
                $first_name = __( 'Guest', 'bookster' );
            }

            $guest_data = [
                'customer_id' => null,

                'wp_user_id'  => null,
                'avatar_id'   => null,

                'first_name'  => $first_name,
                'last_name'   => $last_name,
                'email'       => $email,
                'phone'       => $phone,
            ];

            $this->attributes['customer'] = CustomerModel::init_from_data( $guest_data );
            return $this->attributes['customer'];
        }//end if
        return null;
    }
}
