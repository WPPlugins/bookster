<?php
namespace Bookster\Models;

use TenQuality\WP\Database\Traits\DataModelTrait;

/**
 * Appointment Model
 *
 * @property int $appointment_id
 * @property int $service_id
 * @property string $total_amount
 * @property string $paid_amount
 * @property string $book_status
 * @property string $payment_status
 * @property string $datetime_start
 * @property string $datetime_end
 * @property object $service
 * @property array $agents
 * @property array $customers
 */
class AppointmentModel extends BaseDataModel {

    use DataModelTrait;
    use BooksterDataModelTrait;

    const TABLE      = 'bookster_appointments';
    protected $table = self::TABLE;

    protected $primary_key = 'appointment_id';
    protected $properties  = [
        'appointment_id',
        'service_id',
        'location_id',

        'total_amount',
        'paid_amount',

        'book_status',
        'payment_status',

        'datetime_start',
        'abs_min_start',
        'utc_datetime_start',

        'datetime_end',
        'abs_min_end',

        'busy_datetime_start',
        'busy_abs_min_start',

        'busy_datetime_end',
        'busy_abs_min_end',

        'buffer_before',
        'buffer_after',

        'customer_note',
        'staff_note',

        'service',
        'agent_ids',
        'agents',
        'customer_ids',
        'customers',
        'bookingDetails',
        'created_at',
        'updated_at',
    ];

    /** Properties used for keyword search */
    protected static $keywords = [];

    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table           = $wpdb->prefix . self::TABLE;

        return "CREATE TABLE $table (
            appointment_id bigint(20) unsigned NOT NULL auto_increment,
            service_id bigint(20) unsigned NOT NULL,
            location_id bigint(20) unsigned default NULL,
            total_amount decimal(13,2) NOT NULL default 0,
            paid_amount decimal(13,2) NOT NULL default 0,
            book_status varchar(10) NOT NULL default 'pending',
            payment_status varchar(10) NOT NULL default 'incomplete',
            customer_note text,
            staff_note text,
            datetime_start datetime NOT NULL,
            datetime_end datetime NOT NULL,
            utc_datetime_start datetime NOT NULL,
            abs_min_start smallint(6) unsigned NOT NULL,
            abs_min_end smallint(6) unsigned NOT NULL,
            buffer_before smallint(6) NOT NULL default 0,
            buffer_after smallint(6) NOT NULL default 0,
            busy_abs_min_start smallint(6) unsigned NOT NULL,
            busy_abs_min_end smallint(6) unsigned NOT NULL,
            busy_datetime_start datetime NOT NULL,
            busy_datetime_end datetime NOT NULL,
            created_at timestamp NOT NULL default CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL default CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (appointment_id),
            KEY service_idx (service_id, datetime_start),
            KEY location_idx (location_id, datetime_start),
            KEY datetime_start_idx (datetime_start),
            KEY book_status_idx (book_status),
            KEY payment_status_idx (payment_status)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'appointment_id',
        'service_id',
        'location_id',

        'abs_min_start',
        'abs_min_end',
        'buffer_before',
        'buffer_after',
        'busy_abs_min_start',
        'busy_abs_min_end',
    ];

    protected static $json_attributes = [
        'service',
        'agent_ids',
        '_agents',
        'customer_ids',
        '_customers',
        'bookingDetails',
    ];

    protected function getAgentsAlias() {
        if ( isset( $this->attributes['agents'] ) ) {
            return $this->attributes['agents'];
        }
        if ( ! $this->_agents ) {
            return [];
        }

        $agent_infos = $this->attributes['_agents'];
        $agent_infos = array_filter(
            $agent_infos,
            function( $agent_info ) {
                return null !== $agent_info->agent_id;
            }
        );

        $agent_infos = array_map(
            function( $agent_info ) {
                return BaseDataModel::cast_attributes( new AgentModel( (array) $agent_info ) );
            },
            $agent_infos
        );

        $this->attributes['agents'] = $agent_infos;
        return $this->attributes['agents'];
    }

    protected function getCustomersAlias() {
        if ( isset( $this->attributes['customers'] ) ) {
            return $this->attributes['customers'];
        }
        if ( ! $this->_customers ) {
            return [];
        }

        $customer_infos = $this->attributes['_customers'];
        $customer_infos = array_filter(
            $customer_infos,
            function( $customer_info ) {
                return null !== $customer_info->customer_id;
            }
        );

        $customer_infos = array_map(
            function( $customer_info ) {
                return BaseDataModel::cast_attributes( new CustomerModel( (array) $customer_info ) );
            },
            $customer_infos
        );

        $this->attributes['customers'] = $customer_infos;
        return $this->attributes['customers'];
    }

    public function to_array_for_customer_role() {
        $arr = $this->toArray();
        unset( $arr['staff_note'] );
        return $arr;
    }
}

add_filter(
    'data_model_' . AppointmentModel::TABLE,
    [ BaseDataModel::class, 'cast_attributes' ]
);

add_filter(
    'data_model_' . AppointmentModel::TABLE . '_excluded_save_fields',
    function( $protected_properties ) {
        $protected_properties = array_merge(
            $protected_properties,
            [
                '_service',
                'service',

                'agent_ids',
                '_agents',
                'agents',

                'customer_ids',
                '_customers',
                'customers',
                'bookingDetails',
            ]
        );

        return $protected_properties;
    }
);
