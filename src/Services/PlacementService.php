<?php
namespace Bookster\Services;

use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Slot\DayPlacement;
use Bookster\Features\Slot\PlacementCore;
use Bookster\Features\Slot\PlacementRequestBuilder;
use Bookster\Features\Slot\ScheduleResolver;
use Bookster\Features\Slot\SlotPlacement;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AgentModel;
use Bookster\Models\AppointmentModel;
use Bookster\Models\DTOs\BookedAppointmentDTO;

/**
 * Server side of the placement engine: loads settings, schedule and occupants for one date,
 * builds the request and runs SlotPlacement::place_slot(). Shared by the booking request,
 * customer reschedule and staff moves.
 *
 * @method static PlacementService get_instance()
 */
class PlacementService {
    use SingletonTrait;

    /** @var AppointmentsService */
    private $appointments_service;
    /** @var SettingsService */
    private $settings_service;

    protected function __construct() {
        $this->appointments_service = AppointmentsService::get_instance();
        $this->settings_service     = SettingsService::get_instance();
    }

    /**
     * The agent a move places for: the given one, or the appointment's current agent.
     *
     * @param AppointmentModel $appointment
     * @param int|null         $agent_id
     * @return AgentModel
     * @throws InvalidArgumentException When the appointment has no agent.
     */
    public function move_agent( AppointmentModel $appointment, ?int $agent_id ): AgentModel {
        $resolved = $agent_id ?? ( isset( $appointment->agent_ids[0] ) ? (int) $appointment->agent_ids[0] : null );
        if ( null === $resolved ) {
            throw new InvalidArgumentException( 'No agent found for appointment' );
        }
        return AgentsService::get_instance()->find_by_id( $resolved );
    }

    /**
     * Minutes between the stored start and end; a move keeps the stored length.
     *
     * @param AppointmentModel $appointment
     * @return int
     */
    public static function stored_duration( AppointmentModel $appointment ): int {
        return (int) ( ( strtotime( $appointment->datetime_end ) - strtotime( $appointment->datetime_start ) ) / 60 );
    }

    /**
     * 'Y-m-d H:i:s' in site time → { date, minute }.
     *
     * @param string $datetime
     * @return array{date: string, minute: int}
     * @throws InvalidArgumentException On an invalid format.
     */
    public static function day_minute( string $datetime ): array {
        return PlacementRequestBuilder::day_minute_of( self::parse( $datetime ) );
    }

    /**
     * @param string $datetime 'Y-m-d H:i:s' in site time.
     * @return \DateTimeImmutable
     * @throws InvalidArgumentException On an invalid format.
     */
    private static function parse( string $datetime ): \DateTimeImmutable {
        $parsed = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $datetime, wp_timezone() );
        if ( false === $parsed || $parsed->format( 'Y-m-d H:i:s' ) !== $datetime ) {
            throw new InvalidArgumentException( __( 'Sorry. Invalid datetime format!', 'bookster' ) );
        }
        return $parsed;
    }

    /**
     * Place one start for one agent.
     *
     * Args: datetime_start, duration, buffer_before, buffer_after, service, agent (AgentModel),
     * location_id (?int), audience ('customer'|'staff'), seats, customer_ids, and optionally
     * moving_booking_ids, allow_join (default true) and context (for addon filters).
     *
     * @param array $args See above.
     * @return array{request: array, result: array, policy: array}
     */
    public function place( array $args ): array {
        $start       = self::day_minute( $args['datetime_start'] );
        $public_data = $this->settings_service->get_public_data();
        $booking     = $public_data['featuresSettings']['booking'] ?? [];
        $audience    = 'staff' === $args['audience'] ? 'staff' : 'customer';
        $now         = PlacementRequestBuilder::now();

        // Placements that never join (moves) keep the defaults; addons only shape joins and new groups.
        $overrides = false === ( $args['allow_join'] ?? true )
            ? array_merge( PlacementRequestBuilder::DEFAULTS, [ 'seats' => max( 1, (int) $args['seats'] ) ] )
            : PlacementRequestBuilder::overrides( $args['service'], (int) $args['seats'], $args['context'] ?? [] );

        $customer_ids = array_values( array_unique( array_map( 'intval', $args['customer_ids'] ) ) );
        $occupants    = PlacementRequestBuilder::occupants(
            $this->booked_rows( $start['date'], [ 'agent_id' => (int) $args['agent']->agent_id ] ),
            empty( $customer_ids ) ? [] : $this->booked_rows( $start['date'], [ 'customer_ids' => $customer_ids ] )
        );

        $request = [
            'date'               => $start['date'],
            'start'              => $start['minute'],
            'audience'           => $audience,
            'duration'           => (int) $args['duration'],
            'buffer_before'      => (int) $args['buffer_before'],
            'buffer_after'       => (int) $args['buffer_after'],
            'schedule'           => ScheduleResolver::agent(
                $args['agent'],
                $args['service'] ?? null,
                isset( $args['location_id'] ) ? (int) $args['location_id'] : null
            ),
            // Off the grid, any minute is a start.
            'step'               => $overrides['on_grid'] ? (int) ( $public_data['generalSettings']['time_slot_step'] ?? 0 ) : 1,
            'window'             => 'customer' === $audience ? PlacementRequestBuilder::customer_window( $now, $public_data ) : null,
            'now'                => $now,
            'service_id'         => (int) $args['service']->service_id,
            'location_id'        => isset( $args['location_id'] ) ? (int) $args['location_id'] : null,
            'agent_id'           => (int) $args['agent']->agent_id,
            'seats'              => $overrides['seats'],
            'customer_ids'       => $customer_ids,
            'moving_booking_ids' => array_map( 'intval', $args['moving_booking_ids'] ?? [] ),
            'join'               => $overrides['join'],
            'new_capacity'       => $overrides['new_capacity'],
            'agent_occupants'    => $occupants['agent_occupants'],
            'customer_occupants' => $occupants['customer_occupants'],
            'busy_condition'     => $booking['timeSlotBusyCondition'] ?? 'approved',
        ];

        // The length picks the engine (the service's unit sets the length; a move keeps the stored
        // one), so what is checked is what time_fields() writes. A whole day starts at 00:00.
        $is_day = PlacementCore::DAY_MINUTES === (int) $args['duration'];
        if ( $is_day ) {
            $request['start'] = 0;
        }
        $result = $is_day ? DayPlacement::place_date( $request ) : SlotPlacement::place_slot( $request );
        $policy = PlacementCore::placement_policy(
            $result['conflicts'],
            $audience,
            $booking['bufferPolicy'] ?? 'customer-only',
            'staff' === $audience
        );

        return [
            'request' => $request,
            'result'  => $result,
            'policy'  => $policy,
        ];
    }

    /**
     * Stored time columns for a placement, plus the UTC start.
     *
     * @param string $datetime_start 'Y-m-d H:i:s' in site time.
     * @param int    $duration
     * @param int    $buffer_before
     * @param int    $buffer_after
     * @return array Appointment time fields.
     * @throws InvalidArgumentException When the appointment would cross midnight.
     */
    public function time_fields( string $datetime_start, int $duration, int $buffer_before, int $buffer_after ): array {
        $parsed = self::parse( $datetime_start );
        $start  = PlacementRequestBuilder::day_minute_of( $parsed );
        if ( PlacementCore::DAY_MINUTES === $duration ) {
            // A whole day starts at minute 0 of its date. Built from the date, not the wall clock:
            // where a DST switch skips midnight, 00:00 does not exist.
            $start['minute'] = 0;
            $parsed          = new \DateTimeImmutable( $start['date'] . ' 00:00:00', wp_timezone() );
        }
        $fields = PlacementCore::appt_time_fields( $start['date'], $start['minute'], $duration, $buffer_before, $buffer_after );
        if ( null === $fields ) {
            throw new InvalidArgumentException( __( 'Sorry. An appointment must end by midnight.', 'bookster' ) );
        }

        $fields['utc_datetime_start'] = $parsed->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );

        return $fields;
    }

    /**
     * Booked appointments on one date, with customer IDs.
     *
     * @param string                                      $date   'Y-m-d'.
     * @param array{agent_id?: int, customer_ids?: int[]} $filter Exactly one key.
     * @return array Rows for PlacementRequestBuilder::occupants().
     */
    private function booked_rows( string $date, array $filter ): array {
        $in_args = [
            'book_status' => [
                'values'      => [ BookStatusEnum::PENDING, BookStatusEnum::APPROVED ],
                'placeholder' => '%s',
                'alias'       => 'booking',
            ],
        ];
        if ( isset( $filter['agent_id'] ) ) {
            $in_args['agent_id'] = [
                'values'      => [ $filter['agent_id'] ],
                'placeholder' => '%d',
                'alias'       => 'assignment',
            ];
        }
        if ( isset( $filter['customer_ids'] ) ) {
            $in_args['customer_id'] = [
                'values'      => $filter['customer_ids'],
                'placeholder' => '%d',
                'alias'       => 'booking',
            ];
        }

        $day_before   = ( new \DateTimeImmutable( $date ) )->modify( '-1 day' )->format( 'Y-m-d' );
        $appointments = $this->appointments_service->query_booked_appts_with_info(
            [
                'datetime_start'    => [
                    'operator' => 'BETWEEN',
                    'min'      => "{$day_before} 00:00:00",
                    'max'      => "{$date} 23:59:59",
                ],
                'busy_datetime_end' => [
                    'operator' => '>',
                    'value'    => "{$date} 00:00:00",
                ],
                'in_args'           => $in_args,
            ],
            true
        );

        return self::rows_on_date( array_map( static fn( BookedAppointmentDTO $appointment ) => $appointment->to_array(), $appointments ), $date );
    }

    /**
     * The part of each booked row that falls on one date. Before 3.4 a staff write could store an
     * appointment past midnight, with minute columns that wrap or collapse to an empty range; the
     * datetime columns stay right, so the split reads them. The part on the next date gets
     * capacity 1: its 00:00 start is not the appointment's, so nobody may join it there.
     *
     * @param array  $rows BookedAppointmentDTO::to_array() rows starting on $date or the date before.
     * @param string $date 'Y-m-d'.
     * @return array Rows for PlacementRequestBuilder::occupants().
     */
    public static function rows_on_date( array $rows, string $date ): array {
        $on_date = [];
        foreach ( $rows as $row ) {
            if ( substr( (string) $row['datetime_start'], 0, 10 ) === $date ) {
                if ( substr( (string) $row['datetime_end'], 0, 10 ) > $date ) {
                    $row['abs_min_end'] = PlacementCore::DAY_MINUTES;
                }
                if ( substr( (string) $row['busy_datetime_end'], 0, 10 ) > $date ) {
                    $row['busy_abs_min_end'] = PlacementCore::DAY_MINUTES;
                }
                if ( substr( (string) $row['busy_datetime_start'], 0, 10 ) < $date ) {
                    $row['busy_abs_min_start'] = 0;
                }
                $on_date[] = $row;
                continue;
            }

            $busy_end = self::minute_on( (string) $row['busy_datetime_end'], $date );
            if ( $busy_end <= 0 ) {
                continue;
            }
            $on_date[] = array_merge(
                $row,
                [
                    'abs_min_start'      => 0,
                    'abs_min_end'        => self::minute_on( (string) $row['datetime_end'], $date ),
                    'busy_abs_min_start' => 0,
                    'busy_abs_min_end'   => $busy_end,
                    'capacity'           => 1,
                ]
            );
        }//end foreach
        return $on_date;
    }

    /**
     * @param string $datetime 'Y-m-d H:i:s'.
     * @param string $date     'Y-m-d'.
     * @return int Minutes past $date's midnight; 0 when $datetime is on another date.
     */
    private static function minute_on( string $datetime, string $date ): int {
        if ( substr( $datetime, 0, 10 ) !== $date ) {
            return 0;
        }
        return (int) substr( $datetime, 11, 2 ) * 60 + (int) substr( $datetime, 14, 2 );
    }
}
