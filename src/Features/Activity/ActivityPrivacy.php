<?php
namespace Bookster\Features\Activity;

use Bookster\Features\Record\RecordTypes;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\CustomerModel;
use Bookster\Models\OrderModel;

/**
 * The WordPress personal data eraser removes staff comments on an erased customer's appointments and
 * orders: comments are free text and may name them. Save rows hold ids and field names only. No exporter.
 *
 * @method static ActivityPrivacy get_instance()
 */
class ActivityPrivacy {
    use SingletonTrait;

    public const ERASER = 'bookster-activity-comments';

    protected function __construct() {
        add_filter( 'wp_privacy_personal_data_erasers', [ $this, 'register' ] );
        add_action( 'bookster_orders_deleted', [ $this, 'forget_gone' ] );
    }

    /** @param array $erasers */
    public function register( $erasers ) {
        $erasers[ self::ERASER ] = [
            'eraser_friendly_name' => __( 'Bookster staff comments', 'bookster' ),
            'callback'             => [ $this, 'erase' ],
        ];
        return $erasers;
    }

    /**
     * One page erases all: a customer has few records.
     *
     * @param string $email
     * @param int    $page
     */
    public function erase( $email, $page = 1 ) {
        $removed = ActivityStore::table_ready() ? ActivityStore::delete_comments( self::subjects_of_email( (string) $email ) ) : 0;
        return [
            'items_removed'  => $removed > 0,
            'items_retained' => false,
            'messages'       => [],
            'done'           => true,
        ];
    }

    /**
     * Rows of deleted orders and appointments go with them. Deleting a customer, agent or service removes
     * appointments with raw deletes that fire no appointment event, then empties orders, which lands here.
     */
    public function forget_gone() {
        if ( ActivityStore::table_ready() ) {
            ActivityStore::delete_orphans( RecordTypes::ORDER, OrderModel::get_tablename(), 'order_id' );
            ActivityStore::delete_orphans( RecordTypes::APPOINTMENT, AppointmentModel::get_tablename(), 'appointment_id' );
        }
    }

    /**
     * The appointments and orders of the customers with this email.
     *
     * @param string $email
     * @return array<array{0: string, 1: int}>
     */
    public static function subjects_of_email( string $email ): array {
        global $wpdb;
        $email = sanitize_email( $email );
        if ( '' === $email ) {
            return [];
        }
        $customers = CustomerModel::get_tablename();
        $bookings  = BookingModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows     = $wpdb->get_results( $wpdb->prepare( "SELECT b.appointment_id, b.order_id FROM $bookings b JOIN $customers c ON c.customer_id = b.customer_id WHERE c.email = %s", $email ) );
        $subjects = [];
        foreach ( $rows as $row ) {
            $subjects[ 'a' . $row->appointment_id ] = [ RecordTypes::APPOINTMENT, (int) $row->appointment_id ];
            if ( null !== $row->order_id ) {
                $subjects[ 'o' . $row->order_id ] = [ RecordTypes::ORDER, (int) $row->order_id ];
            }
        }
        return array_values( $subjects );
    }
}
