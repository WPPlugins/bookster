<?php
namespace Bookster\Services\Orders;

use Bookster\Features\Order\OrderStatus;
use Bookster\Features\Utils\Decimal;
use Bookster\Models\AppointmentModel;
use Bookster\Models\AssignmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\CustomerModel;
use Bookster\Models\Database\ChildRows;
use Bookster\Models\Database\QueryBuilder;
use Bookster\Models\OrderModel;
use Bookster\Models\TransactionModel;

/**
 * Loads and derives what order lists show: children, customers and totals.
 */
trait OrderListDataTrait {

    /**
     * Order payments plus any payment made on one of its bookings.
     *
     * @param int   $order_id
     * @param int[] $booking_ids
     * @return TransactionModel[]
     */
    private function get_transactions( int $order_id, array $booking_ids ): array {
        global $wpdb;
        $table = TransactionModel::get_tablename();
        $where = $wpdb->prepare( 'order_id = %d', $order_id );
        if ( ! empty( $booking_ids ) ) {
            $where .= ' OR ' . TransactionModel::build_in_query( array_map( 'intval', $booking_ids ), '%d', 'booking_id' );
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( "SELECT * FROM $table WHERE $where ORDER BY transaction_id ASC", ARRAY_A );
        $this->validate_wpdb_query();
        return array_map( [ TransactionModel::class, 'init_from_data' ], is_array( $rows ) ? $rows : [] );
    }

    /**
     * One batched load for all orders: bookings with customer and appointment fields, then
     * derived totals and statuses.
     *
     * @param OrderModel[] $orders
     * @return array[]
     */
    private function to_infos( array $orders ): array {
        if ( empty( $orders ) ) {
            return [];
        }
        $order_ids = array_map(
            function ( $order ) {
                return (int) $order->order_id;
            },
            $orders
        );

        $children_by_order = array_fill_keys( $order_ids, [] );
        foreach ( $this->query_children( $order_ids ) as $child ) {
            $children_by_order[ (int) $child['order_id'] ][] = $child;
        }
        $customers = $this->query_customers( $orders );

        $infos = [];
        foreach ( $orders as $order ) {
            $children = $children_by_order[ (int) $order->order_id ];
            $infos[]  = array_merge(
                $order->to_array(),
                [
                    'customer_id' => null === $order->customer_id ? null : (int) $order->customer_id,
                    'customer'    => $customers[ (int) $order->customer_id ] ?? null,
                    'bookings'    => $children,
                ],
                $this->totals( $children )
            );
        }
        return $infos;
    }

    /**
     * Money and payment status count open bookings only (the same set Complete Payment settles).
     * An order with no open booking shows what its bookings held.
     *
     * @param array[] $children OrderChild arrays.
     */
    private function totals( array $children ): array {
        $open    = array_values(
            array_filter(
                $children,
                function ( $child ) {
                    return OrderStatus::is_open( (string) $child['book_status'], (string) $child['payment_status'] );
                }
            )
        );
        $counted = empty( $open ) ? $children : $open;

        $total    = 0;
        $paid     = 0;
        $refunded = 0;
        foreach ( $counted as $child ) {
            $total    += Decimal::from_string( (string) $child['total_amount'] )->to_minor_units();
            $paid     += Decimal::from_string( (string) $child['paid_amount'] )->to_minor_units();
            $refunded += Decimal::from_string( (string) ( $child['refunded_amount'] ?? '0' ) )->to_minor_units();
        }
        return [
            'total_amount'    => Decimal::from_minor_units( $total )->to_string(),
            'paid_amount'     => Decimal::from_minor_units( $paid )->to_string(),
            'refunded_amount' => Decimal::from_minor_units( $refunded )->to_string(),
            'due_amount'      => Decimal::from_minor_units( self::due_minor( $children ) )->to_string(),
            'payment_status'  => OrderStatus::payment_status( array_column( $counted, 'payment_status' ) ),
            'book_status'     => OrderStatus::book_status( array_column( $children, 'book_status' ) ),
        ];
    }

    /**
     * What Complete Payment records: each open booking that still owes, up to its total less what it
     * received (a refund never makes money owed). An overpaid booking does not offset another booking's balance.
     *
     * @param array[] $rows Booking arrays: book_status, payment_status, total_amount, paid_amount, refunded_amount.
     * @return int Minor units.
     */
    private static function due_minor( array $rows ): int {
        $due = 0;
        foreach ( $rows as $row ) {
            if ( OrderStatus::is_open( (string) $row['book_status'], (string) $row['payment_status'] )
                && in_array( $row['payment_status'], [ 'unpaid', 'incomplete' ], true ) ) {
                $due += max(
                    0,
                    Decimal::from_string( (string) $row['total_amount'] )->to_minor_units() - Decimal::from_string( (string) $row['paid_amount'] )->to_minor_units()
                        - Decimal::from_string( (string) ( $row['refunded_amount'] ?? '0' ) )->to_minor_units()
                );
            }
        }
        return $due;
    }

    /**
     * @param int[] $order_ids
     * @return array[] OrderChild arrays, in booking order.
     */
    private function query_children( array $order_ids ): array {
        $builder = BookingModel::create_where_builder( [], 'booking' );
        $builder->where( [ 'raw' => BookingModel::build_in_query( $order_ids, '%d', 'order_id', 'booking' ) ] )
            ->join(
                CustomerModel::TABLE . ' as `cust`',
                [ [ 'raw' => 'booking.customer_id = cust.customer_id' ] ],
                'LEFT'
            )
            ->join(
                AppointmentModel::TABLE . ' as `appt`',
                [ [ 'raw' => 'booking.appointment_id = appt.appointment_id' ] ],
                'LEFT'
            )
            ->select( 'booking.*' )
            ->select(
                "JSON_OBJECT(
                    'customer_id', cust.`customer_id`,
                    'avatar_id', cust.`avatar_id`,
                    'wp_user_id', cust.`wp_user_id`,
                    'first_name', cust.`first_name`,
                    'last_name', cust.`last_name`,
                    'email', cust.`email`,
                    'phone', cust.`phone`
                ) AS '_customer'"
            )
            ->select( 'appt.service_id AS _appt_service_id' )
            ->select( 'appt.datetime_start AS _appt_datetime_start' )
            ->select( 'appt.datetime_end AS _appt_datetime_end' )
            ->select( 'appt.abs_min_start AS _appt_abs_min_start' )
            ->select( 'appt.abs_min_end AS _appt_abs_min_end' )
            ->order_by( 'booking.booking_id', 'ASC' );

        $rows = $builder->get();
        $this->validate_wpdb_query();
        $rows = is_array( $rows ) ? $rows : [];

        $agent_ids_by_appt = [];
        $in                = ChildRows::in( array_column( $rows, 'appointment_id' ), 'appointment_id' );
        if ( null !== $in ) {
            $assignments = new QueryBuilder( AssignmentModel::TABLE . '_order_children' );
            $assignments->from( AssignmentModel::TABLE )
                ->select( 'appointment_id' )
                ->select( 'agent_id' )
                ->where( [ 'raw' => $in ] )
                ->order_by( 'appointment_id' )
                ->order_by( 'agent_id' );
            foreach ( ChildRows::group( $assignments->get(), 'appointment_id' ) as $appt_id => $assigned ) {
                $agent_ids_by_appt[ $appt_id ] = array_map( 'intval', array_column( $assigned, 'agent_id' ) );
            }
            $this->validate_wpdb_query();
        }

        return array_map(
            function ( $row ) use ( $agent_ids_by_appt ) {
                $child                = BookingModel::init_from_data( $row )->to_array();
                $child['order_id']    = (int) $row['order_id'];
                $child['customer_id'] = null === $row['customer_id'] ? null : (int) $row['customer_id'];
                $child['appointment'] = [
                    'appointment_id' => (int) $row['appointment_id'],
                    'service_id'     => (int) $row['_appt_service_id'],
                    'agent_ids'      => $agent_ids_by_appt[ (int) $row['appointment_id'] ] ?? [],
                    'datetime_start' => $row['_appt_datetime_start'],
                    'datetime_end'   => $row['_appt_datetime_end'],
                    'abs_min_start'  => (int) $row['_appt_abs_min_start'],
                    'abs_min_end'    => (int) $row['_appt_abs_min_end'],
                ];
                return $child;
            },
            $rows
        );
    }

    /**
     * @param OrderModel[] $orders
     * @return array<int, array> CustomerInfo by customer_id.
     */
    private function query_customers( array $orders ): array {
        $customer_ids = array_values(
            array_unique(
                array_filter(
                    array_map(
                        function ( $order ) {
                            return (int) $order->customer_id;
                        },
                        $orders
                    )
                )
            )
        );
        if ( empty( $customer_ids ) ) {
            return [];
        }
        $rows = CustomerModel::create_where_builder(
            [
                'in_args' => [
                    'customer_id' => [
                        'values'      => $customer_ids,
                        'placeholder' => '%d',
                    ],
                ],
            ]
        )->get();
        $this->validate_wpdb_query();

        $customers = [];
        foreach ( is_array( $rows ) ? $rows : [] as $row ) {
            $customer                               = CustomerModel::init_from_data( $row )->to_array();
            $customers[ (int) $row['customer_id'] ] = array_intersect_key(
                $customer,
                array_flip( [ 'customer_id', 'wp_user_id', 'avatar_id', 'first_name', 'last_name', 'email', 'phone', 'transient_avatar_url' ] )
            );
        }
        return $customers;
    }

    /**
     * @param BookingModel[] $bookings
     * @return array<int, AppointmentModel> Appointments with bookings loaded, by appointment_id.
     */
    private function load_appointments( array $bookings ): array {
        $appointment_ids = array_values(
            array_unique(
                array_map(
                    function ( $booking ) {
                        return (int) $booking->appointment_id;
                    },
                    $bookings
                )
            )
        );
        $appointments    = [];
        foreach ( $this->appointments_service->find_by_ids_with_info( $appointment_ids ) as $appointment ) {
            $appointments[ (int) $appointment->appointment_id ] = $appointment;
        }
        return $appointments;
    }
}
