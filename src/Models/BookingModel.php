<?php
namespace Bookster\Models;

use Bookster\Features\Booking\BookingContact;
use Bookster\Features\Runs\Backfill;
use Bookster\Models\Database\DataModel;

/**
 * Appointment => Customer, One To Many Model => save booking, payment
 *
 * @property int                $booking_id
 * @property int                $appointment_id
 * @property ?int               $customer_id
 * @property ?int               $order_id       Order this booking belongs to; null for a standalone booking.
 * @property ?string            $ref            The code people quote, without its `BK-`.
 * @property ?string            $order_ref      Read-only, joined from the order: its ref.
 * @property ?string            $order_policy   Read-only, joined from the order: its stored policy.
 * @property ?string            $order_kind     Read-only, joined from the order: what it is (`series`, `stay`, `bundle`…), '' for none.
 * @property ?string            $book_status
 * @property int                $seats          Places this booking takes in its appointment; 1 unless the group addon sets it.
 * @property string             $total_amount
 * @property string             $paid_amount    Net: what was received less refunds, the sum of its ledger lines.
 * @property string             $refunded_amount What went back, beside `paid_amount`; received = paid + refunded.
 * @property string             $payment_status
 * @property ?string            $customer_note
 * @property array              $booking_details
 * @property ?array             $contact        What the booking was made with (BookingContact).
 * @property ?array             $guest_info     Read until the contact backfill is done; dropped in a later release.
 * @property CustomerModel|null $customer
 */
class BookingModel extends DataModel {

    const TABLE = 'bookster_bookings';
    /** Set once the upgrade added `refunded_amount` and summed it from the refund lines. */
    const REFUNDED_READY_OPTION = 'bookster_refunded_amount_ready';

    protected $primary_key          = 'booking_id';
    protected $properties           = [
        'booking_id',
        'appointment_id',
        'customer_id',
        'order_id',
        'order_policy',
        'order_kind',
        'ref',
        'order_ref',

        'book_status',
        'seats',
        'total_amount',
        'paid_amount',
        'refunded_amount',
        'payment_status',
        'booking_details',

        'customer_note',
        'customer',
        'contact',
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
        'ref',
        'order_ref',
    ];

    protected $read_only_properties = [ 'ref', 'order_ref' ];

    /**
     * Until the upgrade runs (an admin request), new code can meet a table without the column: a front-end
     * request right after the plugin files update, or a webhook.
     */
    public static function refunded_ready(): bool {
        return false !== get_option( self::REFUNDED_READY_OPTION );
    }

    /**
     * The column in SQL, or 0 before the upgrade added it.
     *
     * @param string $alias The bookings table's alias.
     */
    public static function refunded_sql( string $alias ): string {
        return self::refunded_ready() ? "$alias.refunded_amount" : '0';
    }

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
            refunded_amount decimal(13,2) NOT NULL default 0,
            payment_status varchar(10) NOT NULL default 'incomplete',
            booking_details text,
            customer_note text,
            guest_info text,
            contact text,
            ref char(6) default NULL,
            created_at timestamp NOT NULL default CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL default CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (booking_id),
            UNIQUE KEY appt_customer_idx (appointment_id, customer_id),
            UNIQUE KEY ref_idx (ref),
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
        'contact',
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

        $contact = empty( $this->attributes['customer_id'] ) ? $this->contact_or_customer() : null;
        if ( null !== $contact ) {
            $first_name = $contact['first_name'];
            if ( '' === $first_name && '' === $contact['last_name'] ) {
                $first_name = __( 'Guest', 'bookster' );
            }

            $guest_data = [
                'customer_id' => null,

                'wp_user_id'  => null,
                'avatar_id'   => null,

                'first_name'  => $first_name,
                'last_name'   => $contact['last_name'],
                'email'       => $contact['email'],
                'phone'       => $contact['phone'],
            ];

            $this->attributes['customer'] = CustomerModel::init_from_data( $guest_data );
            return $this->attributes['customer'];
        }//end if
        return null;
    }

    /**
     * The contact to show and send to, by BookingContact::resolve().
     *
     * @return array{first_name: string, last_name: string, email: string, phone: string}|null
     */
    public function contact_or_customer() {
        $walk_in    = empty( $this->attributes['customer_id'] );
        $guest_info = $walk_in && ! Backfill::finished( BookingContact::BACKFILL ) ? $this->attributes['guest_info'] ?? null : null;
        $typed      = BookingContact::resolve( $this->attributes['contact'] ?? null, $guest_info, null );
        return $typed ?? ( $walk_in ? null : BookingContact::resolve( null, null, $this->customer_record() ) );
    }

    /**
     * REST output: `contact` resolved, with the `guest_info` alias (BookingContact::api_fields()).
     *
     * @return mixed[]
     */
    public function to_array() {
        $arr = parent::to_array();
        unset( $arr['contact'], $arr['guest_info'] );
        $customer_id = (int) ( $this->attributes['customer_id'] ?? 0 );
        return $arr + array_filter( BookingContact::api_fields( $this->contact_or_customer(), $customer_id > 0 ? $customer_id : null ) );
    }

    /** @return array|null The customer record's contact fields; null for a walk-in. */
    private function customer_record() {
        $customer_id = (int) ( $this->attributes['customer_id'] ?? 0 );
        if ( ! $customer_id ) {
            return null;
        }
        $joined = $this->attributes['customer'] ?? null;
        if ( $joined instanceof CustomerModel && (int) $joined->customer_id === $customer_id ) {
            return $joined->to_array();
        }
        if ( $this->_customer && (int) ( $this->_customer['customer_id'] ?? 0 ) === $customer_id ) {
            return $this->_customer;
        }
        $customer = CustomerModel::find( $customer_id );
        return $customer ? $customer->to_array() : null;
    }
}
