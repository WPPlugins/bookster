<?php
namespace Bookster\Services;

use Bookster\Models\AppointmentAgentModel;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Appointment -> Agents Service
 *
 * @method static AppointmentAgentsService get_instance()
 */
class AppointmentAgentsService extends BaseService {
    use SingletonTrait;

    public function update( $appointment_id, $agent_ids = [] ) {
        global $wpdb;

        // unlink all agents not in the list
        $query = call_user_func_array(
            [ $wpdb, 'prepare' ],
            array_merge(
                [
                    'DELETE FROM `' . $wpdb->prefix . AppointmentAgentModel::TABLE . '` WHERE appointment_id = %d AND agent_id NOT IN (' . implode( ', ', array_fill( 0, count( $agent_ids ), '%d' ) ) . ' )',
                    $appointment_id,
                ],
                $agent_ids
            )
        );
        $this->exec_wpdb_query( $query );

        // link all agents in the list
        foreach ( $agent_ids as $agent_id ) {
            $this->exec_wpdb_query(
                $wpdb->prepare(
                    'INSERT INTO `' . $wpdb->prefix . AppointmentAgentModel::TABLE . '` (appointment_id,agent_id) VALUES (%d,%d) ON DUPLICATE KEY UPDATE appointment_agent_id = appointment_agent_id',
                    $appointment_id,
                    $agent_id
                )
            );
        }
    }

    public function delete_by_appt_id( $appointment_id ) {
        $success = AppointmentAgentModel::delete_where( [ 'appointment_id' => $appointment_id ] );

        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Editing Data: ' . $wpdb->last_error ) );
        }
    }
}
