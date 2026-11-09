<?php
namespace Bookster\Features\License;

use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Order\OrderWriteDiff;
use Bookster\Features\Slot\ServiceLength;
use Bookster\Models\AvailableAgentServiceModel;
use Bookster\Models\ServiceModel;

/**
 * Whether Pro settings take effect (All Day, Multi Day, advanced durations). Their runtime code
 * lives in Free, so this gate only decides what new bookings may use.
 *
 * Same check as `InitializePro` (and `isProPluginRunning()` on the client): the Pro code is loaded
 * and the license is active or expired. An expired license only stops updates; a deactivated or
 * deleted one turns Pro off.
 */
class ProFeatures {

    /** @var bool|null Per request: the license state does not change mid-request. */
    private static $on = null;

    /**
     * `BOOKSTER_FREE_MODE` (wp-config, for testing): the site behaves as Free everywhere, server
     * and admin UI, whatever plugins and licenses are present. The one switch for "act as Free".
     */
    public static function free_mode(): bool {
        return defined( 'BOOKSTER_FREE_MODE' ) && true === BOOKSTER_FREE_MODE;
    }

    public static function on(): bool {
        if ( null === self::$on ) {
            self::$on = class_exists( 'Bookster\Pro\InitializePro' )
                && ! self::free_mode()
                && LicenseHelper::is_license_valid( LicenseHelper::PRO_CORE_ITEM_ID );
        }
        return self::$on;
    }

    /** @var array<string, array{any: bool, agent_ids: int[]}> Per request, by booking unit. */
    private static $unit_reach = [];

    /**
     * Pro is on and customers can book whole days: an active, public day service exists, and
     * for an agent it is one that agent offers.
     *
     * @param int|null $agent_id Null for the site schedule.
     */
    public static function day_services_on( ?int $agent_id = null ): bool {
        return self::unit_on( ServiceLength::UNIT_DAY, $agent_id );
    }

    /**
     * An active, public time-based service exists; for an agent, one that agent offers.
     *
     * @param int|null $agent_id Null for the site schedule.
     */
    public static function slot_services_on( ?int $agent_id = null ): bool {
        return self::unit_on( ServiceLength::UNIT_SLOT, $agent_id );
    }

    /**
     * Agents that offer an active, public day service; empty while Pro is off.
     *
     * @return int[]
     */
    public static function day_service_agent_ids(): array {
        return self::unit_reach( ServiceLength::UNIT_DAY )['agent_ids'];
    }

    /**
     * Agents that offer an active, public time-based service.
     *
     * @return int[]
     */
    public static function slot_service_agent_ids(): array {
        return self::unit_reach( ServiceLength::UNIT_SLOT )['agent_ids'];
    }

    /**
     * The booking calendar's "Book by" mode in use: the saved choice when the schedule has both
     * kinds of services, else the only kind it has (time slots when it has none). Same rule as
     * the block's dayMode.ts.
     *
     * @param string   $saved    The block's saved `bookingUnit`.
     * @param int|null $agent_id Null for the site schedule.
     * @return string 'slot' or 'day'.
     */
    public static function calendar_booking_unit( string $saved, ?int $agent_id = null ): string {
        $has_day = self::day_services_on( $agent_id );
        if ( ! $has_day ) {
            return ServiceLength::UNIT_SLOT;
        }
        if ( ! self::slot_services_on( $agent_id ) ) {
            return ServiceLength::UNIT_DAY;
        }
        return ServiceLength::UNIT_DAY === $saved ? ServiceLength::UNIT_DAY : ServiceLength::UNIT_SLOT;
    }

    /**
     * @param string   $unit
     * @param int|null $agent_id
     */
    private static function unit_on( string $unit, ?int $agent_id ): bool {
        $reach = self::unit_reach( $unit );
        return null === $agent_id ? $reach['any'] : in_array( $agent_id, $reach['agent_ids'], true );
    }

    /**
     * Day services need Pro; time-based ones don't.
     *
     * @param string $unit
     * @return array{any: bool, agent_ids: int[]}
     */
    private static function unit_reach( string $unit ): array {
        if ( ! isset( self::$unit_reach[ $unit ] ) ) {
            self::$unit_reach[ $unit ] = [
                'any'       => false,
                'agent_ids' => [],
            ];
            if ( ServiceLength::UNIT_DAY !== $unit || self::on() ) {
                global $wpdb;
                $services = $wpdb->prefix . ServiceModel::TABLE;
                $links    = $wpdb->prefix . AvailableAgentServiceModel::TABLE;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from constants.
                $rows                      = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT s.service_id, l.agent_id FROM {$services} s
                        LEFT JOIN {$links} l ON l.service_id = s.service_id AND l.available = 1
                        WHERE s.booking_unit = %s AND s.activated = 1 AND s.visibility = 'public'",
                        $unit
                    ),
                    ARRAY_A
                );
                self::$unit_reach[ $unit ] = [
                    'any'       => ! empty( $rows ),
                    'agent_ids' => array_values( array_unique( array_map( 'intval', array_filter( array_column( $rows, 'agent_id' ) ) ) ) ),
                ];
            }
        }//end if
        return self::$unit_reach[ $unit ];
    }

    /**
     * New bookings of a service set up with a Pro booking unit need Pro. Existing bookings
     * of it keep working (edit, move, cancel), so only create paths call this.
     *
     * @param ServiceModel $service
     * @throws InvalidArgumentException When the service needs Pro and Pro is off.
     */
    public static function require_for_new_booking( ServiceModel $service ) {
        if ( ServiceLength::UNIT_DAY === ( $service->booking_unit ?? ServiceLength::UNIT_SLOT ) && ! self::on() ) {
            throw new InvalidArgumentException( esc_html__( 'Sorry. This service is not available for booking right now.', 'bookster' ) );
        }
    }

    /**
     * A valid booking unit always; Pro settings of a service (All Day unit, advanced durations)
     * change only with Pro on. Values left as stored pass, so editing other fields still works.
     *
     * @param array             $data    Service save payload.
     * @param ServiceModel|null $current Stored service; null on create.
     * @throws InvalidArgumentException On an invalid unit, or when a Pro setting changes and Pro is off.
     */
    public static function require_for_service_save( array $data, ?ServiceModel $current ) {
        if ( array_key_exists( 'booking_unit', $data ) && ! in_array( $data['booking_unit'], [ ServiceLength::UNIT_SLOT, ServiceLength::UNIT_DAY ], true ) ) {
            throw new InvalidArgumentException( esc_html__( 'The booking unit must be slot or day.', 'bookster' ) );
        }
        if ( self::on() ) {
            return;
        }

        $unit_now = $current ? ( $current->booking_unit ?? ServiceLength::UNIT_SLOT ) : ServiceLength::UNIT_SLOT;
        if ( isset( $data['booking_unit'] ) && $data['booking_unit'] !== $unit_now ) {
            throw new InvalidArgumentException( esc_html__( 'Full-day services need Bookster Pro.', 'bookster' ) );
        }
        if ( array_key_exists( 'advanced_duration', $data ) ) {
            $rows_now = $current ? $current->advanced_duration : null;
            if ( ! OrderWriteDiff::same( empty( $data['advanced_duration'] ) ? null : $data['advanced_duration'], empty( $rows_now ) ? null : $rows_now ) ) {
                throw new InvalidArgumentException( esc_html__( 'Advanced durations need Bookster Pro.', 'bookster' ) );
            }
        }
    }
}
