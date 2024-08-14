<?php
namespace Bookster\Services;

use Bookster\Models\AppointmentCustomerModel;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Appointment -> Customers Service
 *
 * @method static AppointmentCustomersService get_instance()
 */
class AppointmentCustomersService extends BaseService {
    use SingletonTrait;

    public function update( $appointment_id, $customer_ids = [] ) {
        global $wpdb;

        // unlink all agents not in the list
        $query = call_user_func_array(
            [ $wpdb, 'prepare' ],
            array_merge(
                [
                    'DELETE FROM `' . $wpdb->prefix . AppointmentCustomerModel::TABLE . '` WHERE appointment_id = %d AND customer_id NOT IN (' . implode( ', ', array_fill( 0, count( $customer_ids ), '%d' ) ) . ' )',
                    $appointment_id,
                ],
                $customer_ids
            )
        );
        $this->exec_wpdb_query( $query );

        // link all customers in the list
        foreach ( $customer_ids as $customer_id ) {
            $this->exec_wpdb_query(
                $wpdb->prepare(
                    'INSERT INTO `' . $wpdb->prefix . AppointmentCustomerModel::TABLE . '` (appointment_id,customer_id) VALUES (%d,%d) ON DUPLICATE KEY UPDATE appointment_customer_id = appointment_customer_id',
                    $appointment_id,
                    $customer_id
                )
            );
        }
    }

    public function delete_by_appt_id( $appointment_id ) {
        $success = AppointmentCustomerModel::delete_where( [ 'appointment_id' => $appointment_id ] );

        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Editing Data: ' . $wpdb->last_error ) );
        }
    }
}
