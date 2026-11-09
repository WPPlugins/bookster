<?php
namespace Bookster\Services;

use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\OrderModel;
use Bookster\Models\CustomerModel;
use Bookster\Models\Database\QueryBuilder;
use Bookster\Features\Booking\BookingsInputMatch;
use Bookster\Features\Booking\Details;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Errors\NotFoundException;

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
        $builder  = $this->create_builder_find_where_with_info( $this->prepare_where_args( $args ) );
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
     * @param array $attributes
     * @return BookingModel
     */
    public function insert( $attributes ) {
        $attributes = $this->order_guard->filter_booking_insert( $attributes );
        $booking    = BookingModel::insert( BookingModel::prepare_saved_data( $attributes ) );
        if ( is_null( $booking ) ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Booking: ' . $wpdb->last_error ) );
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
        $emptied_order_ids = [];
        foreach ( $booking_ids_to_delete as $booking_id ) {
            $booking = BookingModel::find( (int) $booking_id );
            if ( ! $booking || (int) $booking->appointment_id !== (int) $appt_id ) {
                continue;
            }
            $this->order_guard->check_booking_delete( $booking );
            BookingModel::delete_where( [ 'booking_id' => (int) $booking_id ] );
            if ( $booking->order_id ) {
                $emptied_order_ids[] = (int) $booking->order_id;
            }
        }
        OrdersService::get_instance()->delete_empty_orders( array_values( array_unique( $emptied_order_ids ) ) );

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
        $success = BookingModel::delete_where( [ 'appointment_id' => $appointment_id ] );

        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Editing Data: ' . $wpdb->last_error ) );
        }
    }

    /**
     * Every booking update goes through the order guard: it drops fields only order code may
     * write and rejects changes the booking's order policy controls.
     *
     * @param BookingModel $booking
     * @param array        $attributes
     */
    private function save_update( BookingModel $booking, array $attributes ) {
        $attributes = $this->order_guard->filter_booking_update( $booking, $attributes );
        if ( empty( $attributes ) ) {
            return;
        }

        $success = $booking->update( BookingModel::prepare_saved_data( $attributes ) );
        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Editing Data: ' . $wpdb->last_error ) );
        }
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
     * Generate default booking details
     *
     * @param  string $total_amount
     * @param  string $service_name
     */
    private function gen_default_details( $total_amount, $service_name ) {
        $total_amount = (float) $total_amount;

        return Details::from_json(
            [
                'booking'    => [
                    'items'    => [
                        [
                            'id'        => 'aaa-bbb-ccc-ddd',
                            'title'     => $service_name,
                            'quantity'  => 1,
                            'unitPrice' => $total_amount,
                            'amount'    => $total_amount,
                        ],
                    ],
                    'subtotal' => $total_amount,
                ],
                'adjustment' => [
                    'items'    => [],
                    'subtotal' => $total_amount,
                ],
                'tax'        => [
                    'items' => [],
                    'total' => $total_amount,
                ],
            ]
        );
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
