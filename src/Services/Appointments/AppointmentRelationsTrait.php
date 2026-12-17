<?php
namespace Bookster\Services\Appointments;

use Bookster\Features\Booking\BookingContact;
use Bookster\Services\RecordRefsService;
use Bookster\Models\AgentModel;
use Bookster\Models\AssignmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\CustomerModel;
use Bookster\Models\Database\ChildRows;
use Bookster\Models\Database\QueryBuilder;
use Bookster\Models\OrderModel;

/**
 * Attaches agents, bookings and customers to loaded appointments.
 */
trait AppointmentRelationsTrait {

    /**
     * Agents and bookings for appointment rows, attached before the models are built.
     *
     * @param array[]  $rows
     * @param int|null $customer_id Only this customer's bookings.
     * @return array[]
     */
    private function attach_relations( array $rows, $customer_id = null ): array {
        $appt_ids    = array_column( $rows, 'appointment_id' );
        $assignments = $this->load_assignments( $appt_ids, true );
        $bookings    = $this->load_bookings( $appt_ids, $customer_id );

        foreach ( $rows as &$row ) {
            $appt_id  = (int) $row['appointment_id'];
            $assigned = $assignments[ $appt_id ] ?? [];

            $row['agent_ids'] = self::agent_ids( $assigned );
            // A deleted agent keeps its assignment row; it is left out of `_agents`.
            $agents           = array_values( array_filter( $assigned, fn( $a ) => null !== $a['agent_id'] ) );
            $row['_agents']   = $agents ? array_map(
                fn( $a ) => array_diff_key(
                    $a,
                    [
                        'appointment_id'    => 1,
                        'assigned_agent_id' => 1,
                    ]
                ),
                $agents
            ) : null;
            $row['_bookings'] = $bookings[ $appt_id ] ?? null;
        }
        unset( $row );
        return $rows;
    }

    /**
     * Assigned agent ids, deleted agents included; null without any, so REST leaves the key out.
     *
     * @param array[] $assigned Rows from `load_assignments()`.
     * @return int[]|null
     */
    private static function agent_ids( array $assigned ): ?array {
        return $assigned ? array_map( fn( $a ) => (int) $a['assigned_agent_id'], $assigned ) : null;
    }

    /**
     * Agent ids and slim bookings for availability checks.
     *
     * @param array[] $rows
     * @param bool    $with_customer_ids
     * @return array[]
     */
    private function attach_booked_relations( array $rows, bool $with_customer_ids ): array {
        $appt_ids    = array_column( $rows, 'appointment_id' );
        $assignments = $this->load_assignments( $appt_ids, false );
        $bookings    = [];

        $in = ChildRows::in( $appt_ids, 'appointment_id' );
        if ( null !== $in ) {
            $builder = new QueryBuilder( BookingModel::TABLE . '_booked_children' );
            $builder->from( BookingModel::TABLE )
                ->select( 'appointment_id' )
                ->select( 'booking_id' )
                ->select( 'customer_id' )
                ->select( 'book_status' )
                ->select( 'seats' )
                ->where( [ 'raw' => $in ] )
                ->order_by( 'appointment_id' )
                ->order_by( 'customer_id' )
                ->order_by( 'booking_id' );
            $booking_rows = $builder->get();
            $this->validate_wpdb_query();
            $bookings = ChildRows::group( $booking_rows, 'appointment_id' );
        }

        foreach ( $rows as &$row ) {
            $appt_id  = (int) $row['appointment_id'];
            $assigned = $assignments[ $appt_id ] ?? [];

            $row['agent_ids'] = self::agent_ids( $assigned );
            $row['_bookings'] = isset( $bookings[ $appt_id ] ) ? array_map(
                function ( $booking ) use ( $with_customer_ids ) {
                    $slim = [
                        'book_status' => $booking['book_status'],
                        'booking_id'  => (int) $booking['booking_id'],
                        'seats'       => (int) $booking['seats'],
                    ];
                    if ( $with_customer_ids ) {
                        $slim['customer_id'] = null === $booking['customer_id'] ? null : (int) $booking['customer_id'];
                    }
                    return $slim;
                },
                $bookings[ $appt_id ]
            ) : null;
        }
        unset( $row );
        return $rows;
    }

    /**
     * Assignment rows by appointment id, ordered by agent id. With `$with_agents`, each row also
     * carries the agent's info; `agent_id` is null when the agent was deleted.
     *
     * @param array $appt_ids
     * @param bool  $with_agents
     * @return array<int, array[]>
     */
    private function load_assignments( array $appt_ids, bool $with_agents ): array {
        $in = ChildRows::in( $appt_ids, '_assg.appointment_id' );
        if ( null === $in ) {
            return [];
        }

        $builder = new QueryBuilder( AssignmentModel::TABLE . '_children' );
        $builder->from( AssignmentModel::TABLE . ' AS _assg' )
            ->select( '_assg.appointment_id' )
            ->select( '_assg.agent_id AS assigned_agent_id' );
        if ( $with_agents ) {
            $builder->join(
                AgentModel::TABLE . ' as `_a`',
                [ [ 'raw' => '_assg.agent_id = _a.agent_id' ] ],
                'LEFT'
            )
            ->select( '_a.agent_id' )
            ->select( '_a.avatar_id' )
            ->select( '_a.first_name' )
            ->select( '_a.last_name' )
            ->select( '_a.email' )
            ->select( '_a.phone' )
            ->select( '_a.activated' );
        }
        $builder->where( [ 'raw' => $in ] )
            ->order_by( '_assg.appointment_id' )
            ->order_by( '_assg.agent_id' );

        $rows = $builder->get();
        $this->validate_wpdb_query();
        return ChildRows::group( $rows, 'appointment_id' );
    }

    /**
     * Booking rows by appointment id, in the shape the booking model reads. Add-ons attach
     * their data per page on `bookster_data_model_bookster_bookings_rows`.
     *
     * @param array    $appt_ids
     * @param int|null $customer_id
     * @return array<int, array[]>
     */
    private function load_bookings( array $appt_ids, $customer_id = null ): array {
        $in = ChildRows::in( $appt_ids, '_booking.appointment_id' );
        if ( null === $in ) {
            return [];
        }

        $builder = new QueryBuilder( BookingModel::TABLE . '_children' );
        $builder->from( BookingModel::TABLE . ' AS _booking' )
            ->join(
                CustomerModel::TABLE . ' as `_cust`',
                [ [ 'raw' => '_booking.customer_id = _cust.customer_id' ] ],
                'LEFT'
            )
            ->join(
                OrderModel::TABLE . ' as `_ord`',
                [ [ 'raw' => '_booking.order_id = _ord.order_id' ] ],
                'LEFT'
            );
        foreach ( [ 'appointment_id', 'booking_id', 'customer_id', 'order_id', 'book_status', 'seats', 'total_amount', 'paid_amount', 'payment_status', 'booking_details', 'customer_note', 'guest_info' ] as $column ) {
            $builder->select( "_booking.$column" );
        }
        if ( BookingContact::ready() ) {
            $builder->select( '_booking.contact' );
        }
        $builder->select( BookingModel::refunded_sql( '_booking' ) . ' AS refunded_amount' );
        if ( RecordRefsService::get_instance()->ready() ) {
            $builder->select( '_booking.ref' );
            $builder->select( '_ord.ref AS order_ref' );
        }
        $builder->select( '_ord.policy AS order_policy' );
        $builder->select( '_ord.kind AS order_kind' );
        foreach ( self::BOOKING_CUSTOMER_FIELDS as $column ) {
            $builder->select( "_cust.$column AS _cust_$column" );
        }
        $builder->where( [ 'raw' => $in ] );
        if ( null !== $customer_id ) {
            $builder->where( [ '_booking.customer_id' => $customer_id ] );
        }
        $builder->order_by( '_booking.appointment_id' )
            ->order_by( '_booking.customer_id' )
            ->order_by( '_booking.booking_id' );

        $rows = $builder->get();
        $this->validate_wpdb_query();

        foreach ( $rows as &$row ) {
            $customer = [];
            foreach ( self::BOOKING_CUSTOMER_FIELDS as $column ) {
                $customer[ $column ] = $row[ "_cust_$column" ];
                unset( $row[ "_cust_$column" ] );
            }
            $row['_customer'] = $customer;
        }
        unset( $row );

        $rows   = apply_filters( 'bookster_data_model_' . BookingModel::TABLE . '_rows', $rows );
        $groups = ChildRows::group( $rows, 'appointment_id' );
        foreach ( $groups as &$group ) {
            foreach ( $group as &$booking ) {
                unset( $booking['appointment_id'] );
            }
            unset( $booking );
        }
        unset( $group );
        return $groups;
    }
}
