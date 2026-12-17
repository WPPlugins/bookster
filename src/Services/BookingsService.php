<?php
namespace Bookster\Services;

use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Enums\PaymentStatusEnum;
use Bookster\Features\Payment\ManualPaymentEdit;
use Bookster\Services\Payments\PaymentSourcesService;
use Bookster\Services\Payments\ManualPaymentService;
use Bookster\Features\Utils\Decimal;
use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\BookingMetaModel;
use Bookster\Models\TransactionModel;
use Bookster\Models\OrderModel;
use Bookster\Models\CustomerModel;
use Bookster\Models\Database\QueryBuilder;
use Bookster\Features\Booking\BookingContact;
use Bookster\Features\Logger;
use Bookster\Features\Booking\BookingsInputMatch;
use Bookster\Features\Booking\Details;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Record\RecordTypes;

/**
 * Logic for Booking Models
 *
 * @method static BookingsService get_instance()
 */
class BookingsService extends BaseService {
    use SingletonTrait;

    /** @var OrderGuardService */
    private $order_guard;

    protected function __construct() {
        $this->order_guard = OrderGuardService::get_instance();
    }

    /**
     * Get Model with Customer Info
     *
     * @param int $booking_id
     * @return BookingModel
     */
    public function get_booking( $booking_id ) {
        $builder    = $this->create_builder_find_where_with_info( [ 'booking_id' => $booking_id ] );
        $attributes = $builder->first();
        $this->validate_wpdb_query();

        if ( ! $attributes ) {
            throw new NotFoundException( 'Booking Not Found', ObjectTypeEnum::BOOKING, $booking_id );
        }
        return BookingModel::init_from_data( $this->hydrate_rows( [ $attributes ] )[0] );
    }

    /**
     * Query bookings with included info from joined tables.
     *
     * @param array $args
     * @return BookingModel[]
     */
    public function query_where_with_info( array $args ): array {
        $builder = $this->create_builder_find_where_with_info( $this->prepare_where_args( $args ) );
        // Ties in any requested order would let a row move between pages.
        $builder->order_by( 'booking.booking_id', 'ASC' );
        $bookings = $builder->get();
        $this->validate_wpdb_query();

        return array_map( [ BookingModel::class, 'init_from_data' ], $this->hydrate_rows( $bookings ) );
    }

    /**
     * @param array $args
     * @return int
     */
    public function count_where( array $args ): int {
        $count = BookingModel::count( $this->prepare_count_args( $args ) );
        $this->validate_wpdb_query();

        return $count;
    }

    /**
     * @param array $args
     * @return int
     */
    public function count_where_with_info( array $args ): int {
        $builder = BookingModel::create_where_builder( $this->prepare_count_args( $args ), 'booking' );
        $builder->join(
            AppointmentModel::TABLE . ' as `appt`',
            [ [ 'raw' => 'booking.appointment_id = appt.appointment_id' ] ],
            'LEFT'
        )
        ->select( 'COUNT(DISTINCT booking.booking_id)' );

        $count = (int) $builder->value();
        $this->validate_wpdb_query();

        return $count;
    }

    /**
     * @param int $appointment_id
     * @return BookingModel[]
     */
    public function get_bookings( $appointment_id ) {
        $builder  = $this->create_builder_find_where_with_info( [ 'booking.appointment_id' => $appointment_id ] );
        $bookings = $builder->get();
        $this->validate_wpdb_query();

        return array_map( [ BookingModel::class, 'init_from_data' ], $this->hydrate_rows( $bookings ) );
    }

    /**
     * @param int $appointment_id
     * @param int $customer_id
     * @return BookingModel|null
     */
    public function get_booking_by_customer_id( $appointment_id, $customer_id ) {
        $builder = $this->create_builder_find_where_with_info(
            [
                'booking.appointment_id' => $appointment_id,
                'booking.customer_id'    => $customer_id,
            ]
        );
        $booking = $builder->first();
        $this->validate_wpdb_query();

        return null === $booking ? null : BookingModel::init_from_data( $this->hydrate_rows( [ $booking ] )[0] );
    }

    /**
     * @param array  $attributes
     * @param array  $context    trigger_by of a staff create, kept on its "Paid now" payment.
     * @param string $audience   'customer' (the checkout) or 'staff', for a duplicate-booking message.
     * @return BookingModel
     */
    public function insert( $attributes, array $context = [], string $audience = 'staff' ) {
        // Read by PaymentSourcesService::insert_staff_booking() on the create path; an edit's new booking takes none.
        // Only refunds write refunded_amount.
        unset( $attributes['paymentSources'], $attributes['refunded_amount'] );
        $attributes = $this->with_contact( $attributes, null );
        $attributes = $this->order_guard->filter_booking_insert( $attributes );
        // A staff-created booking that is already paid starts at 0 and gets the paid amount as a manual payment.
        $paid = null;
        if ( empty( $attributes['order_id'] ) && isset( $attributes['paid_amount'] ) ) {
            ManualPaymentEdit::require_paid_amount( (string) $attributes['paid_amount'] );
        }
        if ( empty( $attributes['order_id'] ) ) {
            ManualPaymentEdit::require_starting_status( (string) ( $attributes['payment_status'] ?? '' ), $attributes['paid_amount'] ?? 0, $attributes['total_amount'] ?? 0 );
        }
        if ( empty( $attributes['order_id'] ) && isset( $attributes['paid_amount'] ) ) {
            if ( ! Decimal::from_string( (string) $attributes['paid_amount'] )->is_zero() ) {
                $paid                      = (string) $attributes['paid_amount'];
                $attributes['paid_amount'] = '0';
                // The payment applies only to a booking that owes; it then sets the status from the amounts.
                $attributes['payment_status'] = PaymentStatusEnum::UNPAID;
            }
        }
        $booking = BookingModel::insert( BookingModel::prepare_saved_data( $attributes ) );
        if ( is_null( $booking ) ) {
            global $wpdb;
            SlotEnforcementService::reject_duplicate_booking(
                (string) $wpdb->last_error,
                $audience,
                (int) ( $attributes['appointment_id'] ?? 0 ),
                [ (int) ( $attributes['customer_id'] ?? 0 ) ]
            );
            throw new \Exception( esc_html( 'Error Saving Booking: ' . $wpdb->last_error ) );
        }

        RecordRefsService::get_instance()->ensure( RecordTypes::BOOKING, (int) $booking->booking_id );
        if ( null !== $paid ) {
            ManualPaymentService::get_instance()->pay_on_create( $booking, $paid, $context );
        }

        $booking = $this->get_booking( $booking->booking_id );
        return $booking;
    }

    /**
     * @param int   $booking_id
     * @param array $attributes
     * @return BookingModel
     */
    public function update( $booking_id, array $attributes ) {
        $booking = BookingModel::find( $booking_id );
        if ( ! $booking ) {
            throw new NotFoundException( 'Booking Not Found', ObjectTypeEnum::BOOKING, $booking_id );
        }

        $this->save_update( $booking, $attributes );
        return $booking;
    }

    /**
     * @param int   $appt_id
     * @param int   $customer_id
     * @param array $attributes
     */
    public function update_by_customer_id( $appt_id, $customer_id, $attributes ) {
        $booking = BookingModel::find_where(
            [
                'customer_id'    => $customer_id,
                'appointment_id' => $appt_id,
            ]
        );
        if ( ! $booking ) {
            throw new NotFoundException(
                "Booking Not Found: appointment_id $appt_id, customer_id $customer_id",
                ObjectTypeEnum::BOOKING
            );
        }

        $this->save_update( $booking, $attributes );
    }

    /**
     * Deletes first, then writes each input to the booking BookingsInputMatch picks.
     *
     * @param int   $appt_id
     * @param array $bookings_input
     * @param int[] $booking_ids_to_delete Explicit booking IDs to delete. Avoids race conditions from server-side diffing.
     */
    public function update_by_bookings_input( $appt_id, $bookings_input, $booking_ids_to_delete = [] ) {
        $removed = [];
        foreach ( $booking_ids_to_delete as $booking_id ) {
            $booking = BookingModel::find( (int) $booking_id );
            if ( ! $booking || (int) $booking->appointment_id !== (int) $appt_id ) {
                continue;
            }
            $this->order_guard->check_booking_delete( $booking );
            $removed[ (int) $booking_id ] = $booking;
        }
        if ( $removed ) {
            $removed_ids = array_keys( $removed );
            /** This action is documented in AppointmentsService::delete(). */
            do_action( 'bookster_bookings_deleting', $removed_ids, 0 );
            $emptied_order_ids = [];
            foreach ( $removed as $booking_id => $booking ) {
                $this->give_back_before_delete( $booking );
                BookingModel::delete_where( [ 'booking_id' => $booking_id ] );
                BookingMetasService::get_instance()->delete_by_booking_id( $booking_id );
                if ( $booking->order_id ) {
                    $emptied_order_ids[] = (int) $booking->order_id;
                }
            }
            OrdersService::get_instance()->delete_empty_orders( array_values( array_unique( $emptied_order_ids ) ) );
            /** This action is documented in AppointmentsService::delete(). */
            do_action( 'bookster_bookings_deleted', $removed_ids, 0 );
        }

        $bookings_by_id = [];
        foreach ( $this->get_bookings( $appt_id ) as $booking ) {
            $bookings_by_id[ (int) $booking->booking_id ] = $booking;
        }
        $plan = BookingsInputMatch::plan( array_map( static fn( $booking ) => $booking->customer_id, $bookings_by_id ), (array) $bookings_input );

        foreach ( $plan as $entry ) {
            if ( null !== $entry['booking_id'] ) {
                $this->save_update( $bookings_by_id[ $entry['booking_id'] ], $entry['input'] );
                continue;
            }
            $input                   = $entry['input'];
            $input['appointment_id'] = $appt_id;
            $this->insert( $input );
        }
    }

    /**
     * Callers check the order policy first (AppointmentsService::delete).
     *
     * @param int $appointment_id
     */
    public function delete_by_appt_id( $appointment_id ) {
        foreach ( BookingModel::where( [ 'appointment_id' => (int) $appointment_id ] ) as $booking ) {
            $this->give_back_before_delete( $booking );
        }
        $success = BookingModel::delete_where( [ 'appointment_id' => $appointment_id ] );

        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Editing Data: ' . $wpdb->last_error ) );
        }
    }

    /**
     * Every booking update goes through here. The payment fields leave first: a new paid amount becomes
     * an adjustment, after the rest is saved so its status reads the new total. Then the order guard drops
     * fields only order code may write and rejects changes the booking's order policy controls.
     *
     * @param BookingModel $booking
     * @param array        $attributes
     */
    private function save_update( BookingModel $booking, array $attributes ) {
        $was_canceled = BookStatusEnum::CANCELED === $booking->book_status;
        $old_total    = Decimal::from_string( (string) $booking->total_amount )->to_minor_units();
        // Payment sources apply only when a booking is created; only refunds write refunded_amount.
        unset( $attributes['paymentSources'], $attributes['refunded_amount'] );
        $old_customer = BookingsInputMatch::customer_id_of( $booking->customer_id );
        $new_customer = array_key_exists( 'customer_id', $attributes ) ? BookingsInputMatch::customer_id_of( $attributes['customer_id'] ) : $old_customer;
        if ( $new_customer !== $old_customer ) {
            $this->check_customer_change( $booking );
        }
        $attributes = $this->with_contact( $attributes, $booking );
        $split      = ManualPaymentEdit::split( $booking->to_array(), $attributes );
        $attributes = $this->order_guard->filter_booking_update( $booking, $split['attributes'] );
        if ( ! empty( $attributes ) ) {
            $success = $booking->update( BookingModel::prepare_saved_data( $attributes ) );
            if ( false === $success ) {
                global $wpdb;
                throw new \Exception( esc_html( 'Error Editing Data: ' . $wpdb->last_error ) );
            }
        }
        if ( $new_customer !== $old_customer ) {
            $this->move_to_customer( $booking, $old_customer, $new_customer );
        }
        // An order's booking repriced lower (e.g. a cheaper service on one date) hands what it no longer needs to the order's other dates.
        if ( (int) $booking->order_id > 0 && Decimal::from_string( (string) $booking->total_amount )->to_minor_units() < $old_total
            && PaymentApplierService::get_instance()->move_order_excess( $booking, [ 'trigger_by' => [ 'bookster' ] ] ) ) {
            $this->refresh_payment_fields( $booking );
        }
        // Every cancel path passes here: a package's appointment (or another source's use) goes back with it,
        // before a paid amount set in the same save, so that one adjusts what is left.
        if ( ! $was_canceled && BookStatusEnum::CANCELED === $booking->book_status ) {
            if ( [] !== PaymentSourcesService::get_instance()->on_cancel( $booking, [] ) ) {
                $this->refresh_payment_fields( $booking );
            }
        }
        if ( null !== $split['paid_amount'] ) {
            PaymentApplierService::get_instance()->adjust( $booking, $split['paid_amount'], [] );
            // adjust() writes through its locked copy; the caller's model is what update() returns.
            $this->refresh_payment_fields( $booking );
        }
    }

    /** @param BookingModel $booking */
    private function refresh_payment_fields( BookingModel $booking ): void {
        $fresh = BookingModel::find( (int) $booking->booking_id );
        if ( $fresh ) {
            $booking->paid_amount     = $fresh->paid_amount;
            $booking->refunded_amount = $fresh->refunded_amount;
            $booking->payment_status  = $fresh->payment_status;
        }
    }

    /**
     * An order's booking keeps the order's customer; a payment source (a package) may hold the booking to
     * the customer it was used for.
     *
     * @param BookingModel $booking
     * @throws InvalidArgumentException When the booking's customer can't change.
     */
    private function check_customer_change( BookingModel $booking ): void {
        if ( (int) $booking->order_id > 0 ) {
            throw new InvalidArgumentException( esc_html__( "This booking is part of an order and keeps the order's customer.", 'bookster' ) );
        }
        /**
         * Why this booking's customer can't change, or null when it can. Staff saves change the customer in
         * place: the booking keeps its id, payments and metas.
         *
         * @param string|null  $reason
         * @param BookingModel $booking
         */
        $reason = apply_filters( 'bookster_booking_customer_locked', null, $booking );
        if ( is_string( $reason ) && '' !== $reason ) {
            throw new InvalidArgumentException( esc_html( $reason ) );
        }
    }

    /**
     * Payments and metas of a booking follow its new customer. Metas saved before they had a booking_id
     * match on (appointment, customer), so they are tied to the booking first.
     *
     * @param BookingModel $booking
     * @param int|null     $old_customer
     * @param int|null     $new_customer
     */
    private function move_to_customer( BookingModel $booking, ?int $old_customer, ?int $new_customer ): void {
        global $wpdb;
        $booking_id = (int) $booking->booking_id;
        $metas      = BookingMetaModel::get_tablename();
        if ( null !== $old_customer ) {
            $this->exec_wpdb_query(
                $wpdb->prepare(
                    "UPDATE IGNORE $metas SET booking_id = %d WHERE booking_id IS NULL AND appointment_id = %d AND customer_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $booking_id,
                    (int) $booking->appointment_id,
                    $old_customer
                )
            );
        }
        $this->exec_wpdb_query(
            $wpdb->prepare( "UPDATE $metas SET customer_id = %d WHERE booking_id = %d", (int) $new_customer, $booking_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        );
        $transactions = TransactionModel::get_tablename();
        $this->exec_wpdb_query(
            null === $new_customer
                ? $wpdb->prepare( "UPDATE $transactions SET customer_id = NULL WHERE booking_id = %d", $booking_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                : $wpdb->prepare( "UPDATE $transactions SET customer_id = %d WHERE booking_id = %d", $new_customer, $booking_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        );
    }

    /**
     * A booking about to be deleted gives back what payment sources used on it, as a cancel does.
     *
     * @param BookingModel $booking
     */
    private function give_back_before_delete( BookingModel $booking ): void {
        if ( BookStatusEnum::CANCELED !== $booking->book_status ) {
            PaymentSourcesService::get_instance()->on_cancel( $booking, [] );
        }
    }

    /**
     * What a staff save stores as each booking's contact and customer. A linked booking's contact equal to
     * its record is sent as null, which keeps it following the record (BookingContact::for_customer()).
     * A new booking typed with an email no customer has gets a record made from it, as an online guest's
     * does; an email that has one is never linked here. An existing walk-in stays one: a booking's
     * customer can't change in place (BookingsInputMatch).
     *
     * @param array $bookings_input From BookingContact::normalize_bookings_input().
     * @return array
     */
    public function staff_contacts( array $bookings_input ): array {
        $customers = CustomersService::get_instance();
        foreach ( $bookings_input as $index => $input ) {
            $contact = $input['contact'] ?? null;
            if ( null === $contact ) {
                continue;
            }
            $customer_id = $input['customer_id'] ?? null;
            if ( null !== $customer_id ) {
                $customer = CustomerModel::find( (int) $customer_id );
                if ( null === BookingContact::for_customer( $contact, $customer ? $customer->to_array() : null ) ) {
                    $bookings_input[ $index ] = BookingContact::following( $input );
                }
                continue;
            }
            if ( ! empty( $input['booking_id'] ) || '' === $contact['email'] ) {
                continue;
            }
            $found  = $customers->find_one_with_info( [ 'email' => $contact['email'] ] );
            $insert = BookingContact::guest_customer_insert( null === $found ? null : $found->to_array(), $contact );
            if ( null === $insert ) {
                continue;
            }
            try {
                $made = $customers->insert( $insert );
            } catch ( \Throwable $ex ) {
                // With auto-link on, a WP user the email can't make (login too long, taken) would fail the save.
                Logger::log_throwable( $ex );
                continue;
            }
            $bookings_input[ $index ] = BookingContact::following( [ 'customer_id' => (int) $made->customer_id ] + $input );
        }//end foreach
        return $bookings_input;
    }

    /**
     * Every booking keeps a contact: the one sent, else its customer's details when it is new or moves to
     * another customer. Otherwise the stored contact stays. A staff save marked by BookingContact::following()
     * stores none: the booking follows its record.
     *
     * @param array             $attributes
     * @param BookingModel|null $booking    The booking updated; null for an insert.
     * @return array With BookingContact::columns() in place of `contact`.
     */
    private function with_contact( array $attributes, ?BookingModel $booking ): array {
        $attributes  = BookingContact::normalize_input( $attributes );
        $sent        = array_key_exists( 'contact', $attributes );
        $contact     = $attributes['contact'] ?? null;
        $customer_id = array_key_exists( 'customer_id', $attributes ) ? $attributes['customer_id'] : ( $booking ? $booking->customer_id : null );
        $customer_id = $customer_id ? (int) $customer_id : null;
        $moved       = null === $booking || (int) $booking->customer_id !== (int) $customer_id;
        $follows     = ! empty( $attributes[ BookingContact::FOLLOWS ] );
        unset( $attributes['contact'], $attributes[ BookingContact::FOLLOWS ] );
        if ( ! $sent && ! $moved ) {
            return $attributes;
        }
        if ( null === $contact && null !== $customer_id && ! $follows && BookingContact::ready() ) {
            $customer = CustomerModel::find( $customer_id );
            $contact  = $customer ? BookingContact::resolve( null, null, $customer->to_array() ) : null;
        }
        return array_merge( $attributes, BookingContact::columns( $contact, $customer_id ) );
    }

    private function create_builder_find_where_with_info( array $args ): QueryBuilder {
        $builder = BookingModel::create_where_builder( $args, 'booking' );
        $builder->join(
            CustomerModel::TABLE . ' as `cust`',
            [ [ 'raw' => 'booking.customer_id = cust.customer_id' ] ],
            'LEFT'
        )
        ->join(
            AppointmentModel::TABLE . ' as `appt`',
            [ [ 'raw' => 'booking.appointment_id = appt.appointment_id' ] ],
            'LEFT'
        )
        ->join(
            OrderModel::TABLE . ' as `ord`',
            [ [ 'raw' => 'booking.order_id = ord.order_id' ] ],
            'LEFT'
        );

        $builder->select( 'booking.*' )
        ->select( 'ord.policy AS order_policy' )
        ->select( 'ord.kind AS order_kind' )
        ->select( RecordRefsService::get_instance()->ready() ? 'ord.ref AS order_ref' : 'NULL AS order_ref' )
        ->select(
            "JSON_OBJECT(
                'customer_id', cust.`customer_id`,
                'first_name', cust.`first_name`,
                'last_name', cust.`last_name`,
                'email', cust.`email`,
                'phone', cust.`phone`
            ) AS '_customer'"
        );

        $builder = apply_filters( 'bookster_booking_info_query_builder', $builder );
        return $builder;
    }

    /**
     * Add-ons attach their per-booking data to a page of raw rows before the models are built.
     *
     * @param array[] $rows
     * @return array[]
     */
    private function hydrate_rows( array $rows ): array {
        return apply_filters( 'bookster_data_model_' . BookingModel::TABLE . '_rows', $rows );
    }
}
