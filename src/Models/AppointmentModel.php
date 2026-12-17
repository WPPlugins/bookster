<?php
namespace Bookster\Models;

use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Slot\PlacementCore;

use Bookster\Models\Database\DataModel;

/**
 * Appointment Model => save schedule
 *
 * @property int            $appointment_id
 * @property int            $service_id
 * @property ?string        $advanced_duration_id
 * @property ?int           $location_id
 * @property int            $capacity             Max non-canceled bookings. 1 = private (default).
 * @property string         $datetime_start
 * @property string         $datetime_end
 * @property string         $utc_datetime_start
 * @property int            $abs_min_start
 * @property int            $abs_min_end
 * @property string         $busy_datetime_start
 * @property string         $busy_datetime_end
 * @property int            $busy_abs_min_start
 * @property int            $busy_abs_min_end
 * @property int            $buffer_before
 * @property int            $buffer_after
 * @property ?string        $staff_note
 * @property int[]          $agent_ids
 * @property ServiceModel   $service
 * @property AgentModel[]   $agents
 * @property BookingModel[] $bookings
 * @property string         $created_at
 * @property string         $updated_at
 */
class AppointmentModel extends DataModel {

    const TABLE = 'bookster_appointments';

    /** @deprecated Use BookingModel::$book_status instead */
    public string $book_status = '';

    protected $primary_key          = 'appointment_id';
    protected $properties           = [
        'appointment_id',
        'service_id',
        'advanced_duration_id',
        'location_id',
        'capacity',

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

        'staff_note',

        'service',
        'agent_ids',
        'agents',
        'bookings',
        'created_at',
        'updated_at',
    ];
    protected $protected_properties = [
        'appointment_id',
        'created_at',
        'updated_at',

        '_service',
        'service',
        'agent_ids',
        '_agents',
        'agents',
        '_bookings',
        'bookings',
        'booking',
    ];

    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $tablename       = static::get_tablename();

        return "CREATE TABLE $tablename (
            appointment_id bigint(20) unsigned NOT NULL auto_increment,
            service_id bigint(20) unsigned NOT NULL,
            advanced_duration_id varchar(40),
            location_id bigint(20) unsigned default NULL,
            capacity smallint(6) unsigned NOT NULL default 1,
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
            KEY datetime_start_idx (datetime_start)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'appointment_id',
        'service_id',
        'location_id',
        'capacity',

        'abs_min_start',
        'abs_min_end',
        'buffer_before',
        'buffer_after',
        'busy_abs_min_start',
        'busy_abs_min_end',
    ];

    protected static $jsonarr_attributes = [
        '_service',
    ];

    protected function getServiceAlias() {
        if ( isset( $this->attributes['service'] ) ) {
            return $this->attributes['service'];
        }
        if ( ! $this->_service ) {
            return null;
        }

        $this->attributes['service'] = ServiceModel::init_from_data( $this->_service );
        return $this->attributes['service'];
    }

    protected function getAgentsAlias() {
        if ( isset( $this->attributes['agents'] ) ) {
            return $this->attributes['agents'];
        }
        if ( ! $this->_agents ) {
            return [];
        }

        $agent_infos = $this->_agents;
        $agent_infos = array_map(
            function( $agent_info ) {
                return AgentModel::init_from_data( $agent_info );
            },
            $agent_infos
        );

        $this->attributes['agents'] = $agent_infos;
        return $this->attributes['agents'];
    }

    protected function getBookingsAlias() {
        if ( isset( $this->attributes['bookings'] ) ) {
            return $this->attributes['bookings'];
        }
        if ( ! $this->_bookings ) {
            return [];
        }

        $booking_infos = $this->_bookings;
        $booking_infos = array_map(
            function( $booking_info ) {
                return BookingModel::init_from_data( $booking_info );
            },
            $booking_infos
        );

        $this->attributes['bookings'] = $booking_infos;
        return $this->attributes['bookings'];
    }

    /**
     * Hidden staff_note and bookings; `booking` is the one booking of this customer the caller means.
     *
     * A customer may hold a canceled booking beside a new one in the same appointment
     * (rejoining a group session), so with no id the latest active booking wins.
     *
     * @param int      $customer_id
     * @param int|null $booking_id  The booking to show; null picks the customer's latest active one, else their latest one.
     */
    public function to_array_for_customer_role( $customer_id, ?int $booking_id = null ) {
        $arr = $this->to_array();
        if ( isset( $arr['bookings'] ) && ! empty( $arr['bookings'] ) ) {
            $picked = self::pick_customer_booking( $arr['bookings'], (int) $customer_id, $booking_id );
            if ( null !== $picked ) {
                $arr['booking'] = $picked;
            }
        }

        $arr['booking_count']        = count( $arr['bookings'] );
        $arr['active_booking_count'] = count(
            array_filter( $arr['bookings'], static fn( $b ) => BookStatusEnum::CANCELED !== $b['book_status'] )
        );
        unset( $arr['bookings'] );
        unset( $arr['staff_note'] );

        return apply_filters( 'bookster_appointment_to_array_for_customer_role', $arr, $this, $customer_id );
    }

    /**
     * @param array<int,array<string,mixed>> $bookings
     * @param int                            $customer_id
     * @param int|null                       $booking_id
     * @return array<string,mixed>|null
     */
    public static function pick_customer_booking( array $bookings, int $customer_id, ?int $booking_id = null ): ?array {
        $own = array_values( array_filter( $bookings, static fn( $b ) => (int) $b['customer_id'] === $customer_id ) );
        if ( null !== $booking_id ) {
            foreach ( $own as $booking ) {
                if ( (int) $booking['booking_id'] === $booking_id ) {
                    return $booking;
                }
            }
        }
        if ( empty( $own ) ) {
            return null;
        }
        usort( $own, static fn( $a, $b ) => (int) $b['booking_id'] <=> (int) $a['booking_id'] );
        foreach ( $own as $booking ) {
            if ( BookStatusEnum::CANCELED !== $booking['book_status'] ) {
                return $booking;
            }
        }
        return $own[0];
    }

    /**
     * Its service or one of its agents is deactivated. Needs the `_service` and `_agents` relations
     * (`find_by_id_with_info`); without them nothing reads as deactivated.
     */
    public function has_inactive_part(): bool {
        if ( $this->service && false === $this->service->activated ) {
            return true;
        }
        foreach ( $this->agents as $agent ) {
            if ( false === $agent->activated ) {
                return true;
            }
        }
        return false;
    }

    /**
     * SQL condition for PlacementCore::is_all_day on an appointments table alias.
     *
     * @param string $alias
     */
    public static function sql_is_all_day( string $alias ): string {
        return "( $alias.abs_min_start = 0 AND $alias.abs_min_end = " . PlacementCore::DAY_MINUTES . ' )';
    }

    public function is_all_day(): bool {
        return PlacementCore::is_all_day(
            [
                'abs_min_start' => $this->abs_min_start,
                'abs_min_end'   => $this->abs_min_end,
            ]
        );
    }

    /** A customer sees it as upcoming until it starts; an all-day appointment until its date ends. */
    public function upcoming_until(): string {
        return $this->is_all_day() ? $this->datetime_end : $this->datetime_start;
    }
}
