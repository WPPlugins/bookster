<?php

namespace Bookster\Features\Slot;

use Bookster\Models\AgentModel;
use Bookster\Models\ServiceModel;
use Bookster\Services\SettingsService;

/**
 * PHP mirror of `getAgentSchedule()` / `getSchedule()` in
 * packages/booking/src/slot/agentSchedule.helper.ts,
 * building the AgentSchedule array `DaySchedule::compute()` expects. Unlike
 * that class, this one is WP-dependent (reads settings/models) and is not
 * plain-PHPUnit-tested — it is glue code, not calculation.
 *
 * @parity none
 */
class ScheduleResolver {

    public static function site(): array {
        $settings = SettingsService::get_instance()->get_public_data();

        return [
            'weekly'  => $settings['scheduleSettings']['weekly'],
            'holiday' => $settings['holidaysSettings'],
            'dayoff'  => [],
        ];
    }

    /**
     * Weekly hours from the first source that has its own: agent → service → add-on sources → site.
     * The weekly pattern comes from that same source. Same order as `getSchedule()`, so the booking
     * form, the move picker and the server check the same hours.
     *
     * @param AgentModel        $agent
     * @param ServiceModel|null $service     The service being placed; null when there is none (calendar block).
     * @param int|null          $location_id The placement's location, for add-on sources; null when there is none.
     */
    public static function agent( AgentModel $agent, ?ServiceModel $service = null, ?int $location_id = null ): array {
        $settings = SettingsService::get_instance()->get_public_data();

        $sources = [];
        if ( $agent->weekly_schedule_enabled && $agent->weekly_schedule ) {
            $sources[] = [
                'weekly'        => $agent->weekly_schedule['weekly'],
                'weeklyPattern' => ! empty( $agent->weekly_schedule['weeklyPatternEnabled'] ) ? $agent->weekly_schedule['weeklyPattern'] : null,
            ];
        }
        if ( $service && $service->weekly_schedule_enabled && $service->weekly_schedule ) {
            $sources[] = [ 'weekly' => $service->weekly_schedule ];
        }

        /**
         * Weekly-hours sources after the agent's and the service's own, before the site's. Each is
         * { weekly, weeklyPattern? }; its pattern is used only when its hours are. The location add-on
         * adds the location's own hours. TS counterpart: the `schedule.extraSources` hook.
         *
         * @param array             $sources     Add-on sources, in order.
         * @param AgentModel        $agent
         * @param ServiceModel|null $service
         * @param int|null          $location_id
         */
        $extra   = apply_filters( 'bookster_schedule_sources', [], $agent, $service, $location_id );
        $sources = array_merge( $sources, is_array( $extra ) ? array_values( $extra ) : [] );

        $sources[] = [ 'weekly' => $settings['scheduleSettings']['weekly'] ];
        $source    = $sources[0];

        $schedule = [
            'weekly'  => $source['weekly'],
            'holiday' => $settings['holidaysSettings'],
            'dayoff'  => ( $agent->dayoff_schedule_enabled && $agent->dayoff_schedule ) ? $agent->dayoff_schedule : [],
        ];
        if ( ! empty( $source['weeklyPattern'] ) ) {
            $schedule['weeklyPattern'] = $source['weeklyPattern'];
        }

        return $schedule;
    }
}
