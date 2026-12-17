<?php
namespace Bookster\Services\Appointments;

use Bookster\Features\Payment\PaymentFilter;
use Bookster\Models\AppointmentModel;
use Bookster\Models\AssignmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\Database\QueryBuilder;
use Bookster\Models\OrderModel;
use Bookster\Models\ServiceModel;

/**
 * Builds the SQL of appointment queries.
 */
trait AppointmentQueryClausesTrait {

    /**
     * One row per appointment that matches the filters, with its group key: `o<order_id>` when every booking
     * of the appointment is in one order of a grouped kind, else `a<appointment_id>`. An appointment shared
     * by several orders (a group class) stays its own row.
     *
     * @param array    $args
     * @param string[] $kinds
     */
    private function grouped_rows_sql( array $args, array $kinds ): string {
        global $wpdb;
        $bookings = BookingModel::get_tablename();
        $orders   = OrderModel::get_tablename();
        $in_kinds = $wpdb->prepare( implode( ', ', array_fill( 0, count( $kinds ), '%s' ) ), $kinds ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

        $builder = $this->create_builder_find_where_with_info( $this->prepare_count_args( $args ) )
            ->select( 'appt.appointment_id' )
            ->select( 'MIN( appt.datetime_start ) AS datetime_start' )
            ->select(
                "(SELECT CASE WHEN COUNT(*) = COUNT( _b.order_id ) AND COUNT( DISTINCT _b.order_id ) = 1 THEN MIN( _b.order_id ) END
                FROM $bookings AS _b WHERE _b.appointment_id = appt.appointment_id) AS sole_order_id"
            )
            ->group_by( 'appt.appointment_id' );

        return "SELECT r.appointment_id, r.datetime_start,
                CASE WHEN _o.kind IN ( $in_kinds ) THEN CONCAT( 'o', _o.order_id ) ELSE CONCAT( 'a', r.appointment_id ) END AS group_key
            FROM ( {$builder->build_subquery()} ) AS r
            LEFT JOIN $orders AS _o ON _o.order_id = r.sole_order_id";
    }

    private function create_builder_find_where_with_info( array $args ): QueryBuilder {
        [ $args, $payment ] = PaymentFilter::split( $args );
        $builder            = AppointmentModel::create_where_builder( $args, 'appt' );
        if ( null !== $payment ) {
            $builder->where( [ 'raw' => $payment ] );
        }

        $builder->join(
            AssignmentModel::TABLE . ' as `assignment`',
            [ [ 'raw' => 'appt.appointment_id = assignment.appointment_id' ] ],
            'LEFT'
        )
        ->join(
            BookingModel::TABLE . ' as `booking`',
            [ [ 'raw' => 'appt.appointment_id = booking.appointment_id' ] ],
            'LEFT'
        );

        if ( ! isset( $args['order_by'] ) ) {
            $builder->order_by( 'datetime_start', 'DESC' );
        }

        $builder = apply_filters( 'bookster_appointments_info_query_builder', $builder );

        return $builder;
    }

    private function add_query_select_count_clause( $builder ) {
        $builder->select( 'COUNT(DISTINCT appt.appointment_id)' );
        return $builder;
    }

    /**
     * @param QueryBuilder $builder
     * @return QueryBuilder
     */
    private function add_query_clauses( $builder ) {
        $builder->select( 'appt.appointment_id' )
        ->select( 'appt.service_id' )
        ->select( 'appt.advanced_duration_id' )
        ->select( 'appt.location_id' )
        ->select( 'appt.datetime_start' )
        ->select( 'appt.datetime_end' )
        ->select( 'appt.utc_datetime_start' )
        ->select( 'appt.abs_min_start' )
        ->select( 'appt.abs_min_end' )
        ->select( 'appt.buffer_before' )
        ->select( 'appt.buffer_after' )
        ->select( 'appt.busy_abs_min_start' )
        ->select( 'appt.busy_abs_min_end' )
        ->select( 'appt.busy_datetime_start' )
        ->select( 'appt.busy_datetime_end' )
        ->select( 'appt.staff_note' )
        ->select( 'appt.updated_at' )
        ->select(
            "(SELECT JSON_OBJECT(
                'service_id', _serv.`service_id`,
                'description', _serv.`description`,
                'service_category_id', _serv.`service_category_id`,
                'name', _serv.`name`,
                'activated', _serv.`activated`,
                'price', _serv.`price`,
                'booking_unit', _serv.`booking_unit`
            )
            FROM " . ServiceModel::get_tablename() . " AS _serv
            WHERE _serv.service_id = appt.service_id
            ) AS '_service'"
        )

        ->group_by( 'appt.appointment_id' );

        $builder = apply_filters( 'bookster_appointment_info_query_builder', $builder );
        return $builder;
    }

    /**
     * @param QueryBuilder $builder
     * @return QueryBuilder
     */
    private function add_booked_clauses( $builder ) {
        $builder->select( 'appt.appointment_id' )
        ->select( 'appt.service_id' )
        ->select( 'appt.location_id' )
        ->select( 'appt.capacity' )
        ->select( 'appt.datetime_start' )
        ->select( 'appt.datetime_end' )
        ->select( 'appt.utc_datetime_start' )
        ->select( 'appt.abs_min_start' )
        ->select( 'appt.abs_min_end' )
        ->select( 'appt.buffer_before' )
        ->select( 'appt.buffer_after' )
        ->select( 'appt.busy_abs_min_start' )
        ->select( 'appt.busy_abs_min_end' )
        ->select( 'appt.busy_datetime_start' )
        ->select( 'appt.busy_datetime_end' )
        ->group_by( 'appt.appointment_id' );

        $builder = apply_filters( 'bookster_appointment_booked_query_builder', $builder );
        return $builder;
    }
}
