<?php
namespace Bookster\Models;

use TenQuality\WP\Database\Traits\DataModelTrait;

/**
 * Agent Meta Model
 */
class AgentMetaModel extends BaseDataModel {

    use DataModelTrait;

    const TABLE      = 'bookster_agent_metas';
    protected $table = self::TABLE;

    protected $primary_key = 'agent_meta_id';
    protected $properties  = [
        'agent_meta_id',
        'agent_id',
        'meta_key',
        'meta_value',
    ];

    /** Properties used for keyword search */
    protected static $keywords = [];

    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table           = $wpdb->prefix . self::TABLE;

        return "CREATE TABLE $table (
            agent_meta_id bigint(20) unsigned NOT NULL auto_increment,
            agent_id bigint(20) unsigned NOT NULL,
            meta_key varchar(127) NOT NULL,
            meta_value longtext NOT NULL,
            PRIMARY KEY  (agent_meta_id),
            UNIQUE KEY meta_key_idx (agent_id, meta_key)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'agent_meta_id',
        'agent_id',
    ];
}

add_filter(
    'data_model_' . AgentMetaModel::TABLE,
    [ BaseDataModel::class, 'cast_attributes' ]
);
