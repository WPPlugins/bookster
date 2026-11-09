<?php
namespace Bookster\Services;

use Bookster\Features\Errors\SlotUnavailableException;
use Bookster\Features\License\ProFeatures;
use Bookster\Features\Slot\PlacementCore;
use Bookster\Features\Slot\PlacementRequestBuilder;
use Bookster\Features\Slot\ServiceLength;
use Bookster\Features\Slot\StaffWriteCheck;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AgentModel;
use Bookster\Models\AppointmentModel;
use Bookster\Models\ServiceModel;

/**
 * The slot check of a staff write that skips the move routes (external API, staff series):
 * the engine per agent, plus the appointment's own capacity.
 *
 * @parity none — WP-dependent (DB + settings reads).
 * @method static StaffSlotCheckService get_instance()
 */
class StaffSlotCheckService extends BaseService {
    use SingletonTrait;

    /** @var PlacementService */
    private $placement_service;
    /** @var AgentsService */
    private $agents_service;
    /** @var SettingsService */
    private $settings_service;
    /** @var array<int, AgentModel> */
    private $agents = [];

    protected function __construct() {
        $this->placement_service = PlacementService::get_instance();
        $this->agents_service    = AgentsService::get_instance();
        $this->settings_service  = SettingsService::get_instance();
    }

    /**
     * @param ServiceModel $service
     * @return int Capacity of a new appointment of this service.
     */
    public static function service_capacity( ServiceModel $service ): int {
        return (int) PlacementRequestBuilder::overrides( $service, 1 )['new_capacity'];
    }

    /**
     * @param AppointmentModel $appointment
     * @return array Stored fields StaffWriteCheck::time_plan() reads.
     */
    public static function stored_time( AppointmentModel $appointment ): array {
        return [
            'datetime_start'       => $appointment->datetime_start,
            'datetime_end'         => $appointment->datetime_end,
            'buffer_before'        => (int) $appointment->buffer_before,
            'buffer_after'         => (int) $appointment->buffer_after,
            'service_id'           => (int) $appointment->service_id,
            'advanced_duration_id' => $appointment->advanced_duration_id,
        ];
    }

    /**
     * Drops the derived time columns the caller sent and recomputes them, the way create_new()
     * does, whenever a time key is sent.
     *
     * @param array        $appt_input
     * @param array|null   $stored     StaffWriteCheck::time_plan() stored fields; null for a new appointment.
     * @param ServiceModel $service    The service the appointment ends up with.
     * @return array{0: array, 1: array|null} The input and the StaffWriteCheck::time_plan() result.
     */
    public function with_time_fields( array $appt_input, ?array $stored, ServiceModel $service ): array {
        $appt_input = array_diff_key( $appt_input, array_flip( StaffWriteCheck::DERIVED_KEYS ) );
        $advanced   = array_key_exists( 'advanced_duration_id', $appt_input ) ? $appt_input['advanced_duration_id'] : ( $stored['advanced_duration_id'] ?? null );
        $length     = ServiceLength::for_service( $service, $advanced, ProFeatures::on() )['length'];
        $plan       = StaffWriteCheck::time_plan( $appt_input, $stored, $length );
        if ( null === $plan ) {
            return [ $appt_input, null ];
        }

        if ( $plan['length_changed'] ) {
            $appt_input['advanced_duration_id'] = $length['advanced_duration_id'];
        }
        $appt_input['buffer_before'] = $plan['buffer_before'];
        $appt_input['buffer_after']  = $plan['buffer_after'];
        $appt_input                  = array_merge(
            $appt_input,
            $this->placement_service->time_fields( $plan['datetime_start'], $plan['duration'], $plan['buffer_before'], $plan['buffer_after'] )
        );
        return [ $appt_input, $plan ];
    }

    /**
     * @param array        $target                   agent_ids (validated), datetime_start, abs_min_start, abs_min_end,
     *                                               buffer_before, buffer_after, location_id.
     * @param ServiceModel $service
     * @param array        $occupancy                StaffWriteCheck::active_occupancy() of the bookings after the write.
     * @param int[]        $moving_ids               Bookings of the appointment being written, which never block it.
     * @param int          $capacity
     * @param bool         $occupancy_only           Keep only conflicts with other bookings.
     * @param bool         $customer_busy_as_warning As PlacementCore::placement_policy().
     * @return array{conflicts: array, policy: array}
     */
    public function check( array $target, ServiceModel $service, array $occupancy, array $moving_ids, int $capacity, bool $occupancy_only, bool $customer_busy_as_warning ): array {
        $conflicts = [];
        foreach ( $target['agent_ids'] as $agent_id ) {
            $placement = $this->placement_service->place(
                [
                    'datetime_start'     => $target['datetime_start'],
                    'duration'           => (int) $target['abs_min_end'] - (int) $target['abs_min_start'],
                    'buffer_before'      => (int) $target['buffer_before'],
                    'buffer_after'       => (int) $target['buffer_after'],
                    'service'            => $service,
                    'agent'              => $this->agent( (int) $agent_id ),
                    'location_id'        => $target['location_id'] ?? null,
                    'audience'           => 'staff',
                    'seats'              => max( 1, $occupancy['seats'] ),
                    'customer_ids'       => $occupancy['customer_ids'],
                    'moving_booking_ids' => $moving_ids,
                    'allow_join'         => false,
                ]
            );
            $conflicts = array_merge( $conflicts, $placement['result']['conflicts'] );
        }
        if ( $occupancy_only ) {
            $conflicts = StaffWriteCheck::occupancy_only( $conflicts );
        }
        $seats_conflict = StaffWriteCheck::seats_conflict( $occupancy['seats'], $capacity );
        if ( null !== $seats_conflict ) {
            $conflicts[] = $seats_conflict;
        }

        return [
            'conflicts' => $conflicts,
            'policy'    => $this->policy( $conflicts, $customer_busy_as_warning ),
        ];
    }

    /**
     * Refuses a staff write that the placement policy rejects, for callers with no step to acknowledge a
     * warning. Buffers follow the buffer policy for staff.
     *
     * @param array        $target                   Appointment after the write, as for check().
     * @param ServiceModel $service
     * @param array        $bookings                 StaffWriteCheck::resulting_bookings() bookings.
     * @param int[]        $moving_ids               The appointment's own bookings, which never block it.
     * @param int          $capacity
     * @param bool         $occupancy_only           Time, agent and service are unchanged: only other bookings can conflict.
     * @param bool         $customer_busy_as_warning As PlacementCore::placement_policy().
     * @param string       $trigger_by               Who writes, for the log.
     * @throws SlotUnavailableException When a conflict is enforced.
     */
    public function reject_unavailable( array $target, ServiceModel $service, array $bookings, array $moving_ids, int $capacity, bool $occupancy_only, bool $customer_busy_as_warning, string $trigger_by ): void {
        $occupancy = StaffWriteCheck::active_occupancy( $bookings );
        if ( 0 === $occupancy['count'] ) {
            return;
        }

        $check = $this->check( $target, $service, $occupancy, $moving_ids, $capacity, $occupancy_only, $customer_busy_as_warning );
        if ( ! SlotEnforcementService::must_reject(
            [
                'result' => [ 'conflicts' => $check['conflicts'] ],
                'policy' => $check['policy'],
            ]
        ) ) {
            return;
        }

        throw SlotUnavailableException::conflict(
            __( 'This time is not available.', 'bookster' ),
            array_column( $check['conflicts'], 'code' ),
            [
                'service_id'     => (int) $service->service_id,
                'agent_ids'      => $target['agent_ids'],
                'datetime_start' => $target['datetime_start'],
                'trigger_by'     => $trigger_by,
            ]
        );
    }

    /**
     * The staff placement policy of these conflicts.
     *
     * @param array $conflicts
     * @param bool  $customer_busy_as_warning As PlacementCore::placement_policy().
     * @return array
     */
    public function policy( array $conflicts, bool $customer_busy_as_warning ): array {
        $booking_settings = $this->settings_service->get_public_data()['featuresSettings']['booking'] ?? [];
        return PlacementCore::placement_policy( $conflicts, 'staff', $booking_settings['bufferPolicy'] ?? 'customer-only', $customer_busy_as_warning );
    }

    /**
     * @param int $agent_id
     * @return AgentModel Loaded once per request: a series checks one agent many times.
     */
    private function agent( int $agent_id ): AgentModel {
        if ( ! isset( $this->agents[ $agent_id ] ) ) {
            $this->agents[ $agent_id ] = $this->agents_service->find_by_id( $agent_id );
        }
        return $this->agents[ $agent_id ];
    }
}
