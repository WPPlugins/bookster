<?php
namespace Bookster\Models;

use TenQuality\WP\Database\Traits\DataModelTrait;

/**
 * Appointment => Agent, One To Many Model
 */
class AppointmentAgentModel extends BaseDataModel {

    use DataModelTrait;

    const TABLE      = 'bookster_appointment_agents';
    protected $table = self::TABLE;

    protected $primary_key = 'appointment_agent_id';
    protected $properties  = [
        'appointment_agent_id',
        'appointment_id',
        'agent_id',
    ];

    /** Properties used for keyword search */
    protected static $keywords = [];

    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table           = $wpdb->prefix . self::TABLE;

        return "CREATE TABLE $table (
            appointment_agent_id bigint(20) unsigned NOT NULL auto_increment,
            appointment_id bigint(20) unsigned NOT NULL,
            agent_id bigint(20) unsigned NOT NULL,
            PRIMARY KEY  (appointment_agent_id),
            UNIQUE KEY appt_agent_idx (appointment_id, agent_id)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'appointment_agent_id',
        'appointment_id',
        'agent_id',
    ];
}

add_filter(
    'data_model_' . AppointmentAgentModel::TABLE,
    [ BaseDataModel::class, 'cast_attributes' ]
);
