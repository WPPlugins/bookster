<?php
namespace Bookster\Services\Orders;

use Bookster\Features\Order\OrderGroup;
use Bookster\Features\Order\OrderKinds;
use Bookster\Models\AgentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\Database\ChildRows;
use Bookster\Models\Database\QueryBuilder;
use Bookster\Models\OrderModel;
use Bookster\Models\ServiceModel;

/**
 * Groups the appointments of an order into one list row.
 */
trait OrderGroupsTrait {

    /**
     * OrderGroup per order of a grouped kind; other orders are left out.
     *
     * @param int[] $order_ids
     * @param array $scope     `agent_id`: only that agent's appointments; `customer_id`: only that customer's bookings.
     * @return array<int, array> By order id.
     */
    public function groups_of( array $order_ids, array $scope = [] ): array {
        $kinds     = OrderKinds::grouped();
        $order_ids = array_values( array_unique( array_map( 'intval', $order_ids ) ) );
        if ( empty( $kinds ) || empty( $order_ids ) ) {
            return [];
        }
        $rows = OrderModel::create_where_builder(
            [
                'in_args' => [
                    'order_id' => [
                        'values'      => $order_ids,
                        'placeholder' => '%d',
                    ],
                    'kind'     => [
                        'values'      => $kinds,
                        'placeholder' => '%s',
                    ],
                ],
            ]
        )->get();
        $this->validate_wpdb_query();
        $kind_of = array_column( (array) $rows, 'kind', 'order_id' );
        if ( empty( $kind_of ) ) {
            return [];
        }

        $agent_id    = $scope['agent_id'] ?? null;
        $customer_id = $scope['customer_id'] ?? null;
        $children    = array_fill_keys( array_keys( $kind_of ), [] );
        foreach ( $this->query_children( array_keys( $kind_of ) ) as $child ) {
            if ( ( null === $agent_id || in_array( (int) $agent_id, $child['appointment']['agent_ids'], true ) )
                && ( null === $customer_id || (int) $customer_id === $child['customer_id'] ) ) {
                $children[ $child['order_id'] ][] = $child;
            }
        }
        $orders_of = $this->orders_by_appointment( array_merge( ...array_values( array_map( fn( $c ) => array_column( array_column( $c, 'appointment' ), 'appointment_id' ), $children ) ) ) );

        $agent_ids   = [];
        $service_ids = [];
        foreach ( $children as $order_children ) {
            foreach ( $order_children as $child ) {
                $agent_ids     = array_merge( $agent_ids, $child['appointment']['agent_ids'] ?? [] );
                $service_ids[] = $child['appointment']['service_id'] ?? 0;
            }
        }
        $agent_names   = $this->agent_names( $agent_ids );
        $service_names = $this->service_names( $service_ids );
        $groups        = [];
        $registered    = OrderKinds::registered();
        foreach ( $children as $order_id => $order_children ) {
            $shared = [];
            foreach ( $order_children as $child ) {
                $appt_id = (int) $child['appointment']['appointment_id'];
                if ( [ (int) $order_id ] !== ( $orders_of[ $appt_id ] ?? [] ) ) {
                    $shared[] = $appt_id;
                }
            }
            $groups[ $order_id ]           = OrderGroup::of( $order_id, (string) $kind_of[ $order_id ], $order_children, $shared, $agent_names, $service_names );
            $groups[ $order_id ]['visits'] = $registered[ (string) $kind_of[ $order_id ] ]['visits'] ?? OrderKinds::VISITS_EACH_BOOKING;
        }

        /**
         * Orders shown as one list row, by order id. An add-on may give one a `name` (e.g. its
         * bundle's), which lists show in place of the service.
         *
         * @param array[] $groups
         */
        return (array) apply_filters( 'bookster_order_groups', $groups );
    }

    /**
     * Adds `order_group` to each list row whose bookings are all in one order of a grouped kind.
     *
     * @param array[] $rows  Appointment arrays (`bookings`), or a customer's (`booking`).
     * @param array   $scope See groups_of().
     * @return array[]
     */
    public function with_groups( array $rows, array $scope = [] ): array {
        $order_ids = array_map(
            function ( $row ) {
                $bookings = isset( $row['booking'] ) ? [ $row['booking'] ] : ( $row['bookings'] ?? [] );
                $ids      = array_values( array_unique( array_map( fn( $b ) => (int) ( $b['order_id'] ?? 0 ), $bookings ) ) );
                return 1 === count( $ids ) && $ids[0] > 0 ? $ids[0] : null;
            },
            $rows
        );
        $groups    = $this->groups_of( array_filter( $order_ids ), $scope );

        foreach ( $rows as $index => &$row ) {
            $order_id = $order_ids[ $index ];
            if ( null !== $order_id && isset( $groups[ $order_id ] ) ) {
                $row['order_group'] = $groups[ $order_id ];
            }
        }
        unset( $row );
        return $rows;
    }

    /**
     * Order ids of every booking per appointment, 0 for a booking outside an order.
     *
     * @param int[] $appointment_ids
     * @return array<int, int[]> Sorted, by appointment id.
     */
    private function orders_by_appointment( array $appointment_ids ): array {
        $in = ChildRows::in( $appointment_ids, 'appointment_id' );
        if ( null === $in ) {
            return [];
        }
        $builder = new QueryBuilder( BookingModel::TABLE . '_orders_by_appointment' );
        $builder->from( BookingModel::TABLE )
            ->select( 'appointment_id' )
            ->select( 'order_id' )
            ->where( [ 'raw' => $in ] );
        $rows = $builder->get();
        $this->validate_wpdb_query();

        $orders = [];
        foreach ( (array) $rows as $row ) {
            $orders[ (int) $row['appointment_id'] ][] = (int) $row['order_id'];
        }
        foreach ( $orders as &$ids ) {
            $ids = array_values( array_unique( $ids ) );
            sort( $ids );
        }
        unset( $ids );
        return $orders;
    }

    /**
     * Names of these agents, so a grouped row can say who does each part.
     *
     * @param int[] $agent_ids
     * @return array<int, string> Agent id => "First Last".
     */
    private function agent_names( array $agent_ids ): array {
        $agent_ids = array_values( array_unique( array_map( 'intval', $agent_ids ) ) );
        if ( empty( $agent_ids ) ) {
            return [];
        }
        $rows = AgentModel::create_where_builder(
            [
                'in_args' => [
                    'agent_id' => [
                        'values'      => $agent_ids,
                        'placeholder' => '%d',
                    ],
                ],
            ]
        )->select( 'agent_id, first_name, last_name' )->get( ARRAY_A );
        $this->validate_wpdb_query();
        $names = [];
        foreach ( (array) $rows as $row ) {
            $names[ (int) $row['agent_id'] ] = trim( $row['first_name'] . ' ' . $row['last_name'] );
        }
        return $names;
    }

    /**
     * Names of these services, deactivated ones too.
     *
     * @param int[] $service_ids
     * @return array<int, string> Service id => name.
     */
    private function service_names( array $service_ids ): array {
        $service_ids = array_values( array_filter( array_unique( array_map( 'intval', $service_ids ) ) ) );
        if ( empty( $service_ids ) ) {
            return [];
        }
        $rows = ServiceModel::create_where_builder(
            [
                'in_args' => [
                    'service_id' => [
                        'values'      => $service_ids,
                        'placeholder' => '%d',
                    ],
                ],
            ]
        )->select( 'service_id, name' )->get( ARRAY_A );
        $this->validate_wpdb_query();
        return array_column( (array) $rows, 'name', 'service_id' );
    }
}
