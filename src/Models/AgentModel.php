<?php
namespace Bookster\Models;

use TenQuality\WP\Database\Traits\DataModelTrait;

/**
 * Agent Model
 */
class AgentModel extends BaseDataModel {

    use DataModelTrait;
    use BooksterDataModelTrait;

    const TABLE      = 'bookster_agents';
    protected $table = self::TABLE;

    protected $primary_key = 'agent_id';
    protected $properties  = [
        'agent_id',
        'wp_user_id',
        'first_name',
        'last_name',
        'email',
        'phone',
        'activated',
        'visibility',

        'avatar_id',
        'cover_id',
        'tags',
        'bio',
        'priority',

        'weekly_schedule_enabled',
        'weekly_schedule',
        'dayoff_schedule_enabled',
        'dayoff_schedule',

        'transient_avatar_url',
        'wp_user_display_name',

        'available_agent_services',
        'created_at',
        'updated_at',
    ];

    /** Properties used for keyword search */
    protected static $keywords = [ 'first_name', 'last_name', 'email', 'phone' ];

    protected function protected_properties() {
        return [
            $this->primary_key,
            'created_at',
            'updated_at',

            'transient_avatar_url',
            'wp_user_display_name',

            '_available_agent_services',
            'available_agent_services',
        ];
    }

    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table           = $wpdb->prefix . self::TABLE;

        return "CREATE TABLE $table (
            agent_id bigint(20) unsigned NOT NULL auto_increment,
            wp_user_id bigint(20) unsigned,
            first_name varchar(255) NOT NULL,
            last_name varchar(255) NOT NULL,
            email varchar(255) NOT NULL,
            phone varchar(255),
            activated tinyint(1) NOT NULL default true,
            visibility varchar(10) NOT NULL default 'public',
            weekly_schedule_enabled tinyint(1) NOT NULL default false,
            weekly_schedule longtext,
            dayoff_schedule_enabled tinyint(1) NOT NULL default false,
            dayoff_schedule longtext,
            avatar_id bigint(20) unsigned,
            cover_id bigint(20) unsigned,
            tags text,
            bio text,
            priority smallint(6) NOT NULL default 10,
            created_at timestamp NOT NULL default CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL default CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (agent_id),
            UNIQUE KEY email_idx (email),
            UNIQUE KEY wp_user_idx (wp_user_id),
            KEY activated_idx (activated, visibility, priority)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'agent_id',
        'wp_user_id',
        'avatar_id',
        'cover_id',
        'priority',
    ];

    protected static $boolean_attributes = [
        'activated',
        'weekly_schedule_enabled',
        'dayoff_schedule_enabled',
    ];

    protected static $json_attributes = [
        'weekly_schedule',
        'dayoff_schedule',
        'tags',
        '_available_agent_services',
    ];

    protected function getTransient_avatar_urlAlias() {
        if ( isset( $this->attributes['transient_avatar_url'] ) ) {
            return $this->attributes['transient_avatar_url'];
        }
        if ( ! $this->avatar_id ) {
            return '';
        }
        $this->attributes['transient_avatar_url'] = wp_get_attachment_image_url( $this->avatar_id, 'thumbnail' );
        return $this->attributes['transient_avatar_url'];
    }

    protected function getAvailable_agent_servicesAlias() {
        if ( isset( $this->attributes['available_agent_services'] ) ) {
            return $this->attributes['available_agent_services'];
        }
        if ( ! $this->_available_agent_services ) {
            return [];
        }

        $available_agent_service_infos = $this->attributes['_available_agent_services'];
        $available_agent_service_infos = array_filter(
            $available_agent_service_infos,
            function( $available_agent_service_info ) {
                return null !== $available_agent_service_info->available_agent_service_id;
            }
        );

        $available_agent_service_infos = array_map(
            function( $available_agent_service_info ) {
                return BaseDataModel::cast_attributes( new AvailableAgentServiceModel( (array) $available_agent_service_info ) );
            },
            $available_agent_service_infos
        );

        $this->attributes['available_agent_services'] = $available_agent_service_infos;
        return $this->attributes['available_agent_services'];
    }
}

add_filter(
    'data_model_' . AgentModel::TABLE,
    [ BaseDataModel::class, 'cast_attributes' ]
);
