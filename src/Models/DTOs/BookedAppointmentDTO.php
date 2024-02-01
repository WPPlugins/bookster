<?php
namespace Bookster\Models\DTOs;

use TenQuality\WP\Database\Traits\DataModelTrait;
use Bookster\Models\BaseDataModel;
use Bookster\Models\BooksterDataModelTrait;

/**
 * Booked Appointment DTO.
 * Hide several columns.
 */
class BookedAppointmentDTO extends BaseDataModel {

    use DataModelTrait;
    use BooksterDataModelTrait;

    const TABLE      = 'bookster_appointments';
    protected $table = self::TABLE;

    protected $primary_key = 'appointment_id';
    protected $properties  = [
        'appointment_id',
        'service_id',
        'location_id',

        'book_status',
        'payment_status',

        'customer_note',
        'staff_note',

        'datetime_start',
        'datetime_end',
        'abs_min_start',
        'abs_min_end',
        'buffer_before',
        'buffer_after',
        'busy_abs_min_start',
        'busy_abs_min_end',
        'busy_datetime_start',
        'busy_datetime_end',

        'agent_ids',
        'customer_ids',
    ];

    /** Properties used for keyword search */
    protected static $keywords = [];

    protected function protected_properties() {
        return [
            $this->primary_key,
            'created_at',
            'updated_at',

            '_service',
            'service',

            'agent_ids',
            '_agents',
            'agents',

            'customer_ids',
            '_customers',
            'customers',
        ];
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
        'agent_ids',
        'customer_ids',
    ];
}

add_filter(
    'data_model_' . BookedAppointmentDTO::TABLE,
    [ BaseDataModel::class, 'cast_attributes' ]
);
