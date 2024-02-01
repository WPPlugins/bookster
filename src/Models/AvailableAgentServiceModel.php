<?php
namespace Bookster\Models;

use TenQuality\WP\Database\Traits\DataModelTrait;

/**
 * Available: Agent => Service, One To One Model
 */
class AvailableAgentServiceModel extends BaseDataModel {

    use DataModelTrait;

    const TABLE      = 'bookster_available_agent_service';
    protected $table = self::TABLE;

    protected $primary_key = 'available_agent_service_id';
    protected $properties  = [
        'available_agent_service_id',
        'agent_id',
        'service_id',
        'available',
        'meta',
    ];

    /** Properties used for keyword search */
    protected static $keywords = [];

    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table           = $wpdb->prefix . self::TABLE;

        return "CREATE TABLE $table (
            available_agent_service_id bigint(20) unsigned NOT NULL auto_increment,
            agent_id bigint(20) unsigned NOT NULL,
            service_id bigint(20) unsigned NOT NULL,
            available tinyint(1) NOT NULL default true,
            meta longtext,
            PRIMARY KEY  (available_agent_service_id),
            UNIQUE KEY agent_idx (agent_id, service_id),
            KEY service_idx (service_id)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'available_agent_service_id',
        'agent_id',
        'service_id',
    ];

    protected static $boolean_attributes = [
        'available',
    ];

    protected static $json_attributes = [
        'meta',
    ];
}

add_filter(
    'data_model_' . AvailableAgentServiceModel::TABLE,
    [ BaseDataModel::class, 'cast_attributes' ]
);
