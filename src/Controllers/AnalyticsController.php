<?php
namespace Bookster\Controllers;

use Bookster\Features\Analytics\AnalyticsArgs;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\TransactionLineModel;
use Bookster\Models\TransactionModel;
use Bookster\Services\AgentsService;
use Bookster\Services\AnalyticsService;
use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Utils\SingletonTrait;

/**
 * AnalyticsController Controller
 *
 * @method static AnalyticsController get_instance()
 */
class AnalyticsController extends BaseRestController {
    use SingletonTrait;

    /** Renamed when the report's shape changes, so a report cached by the previous version is never served. */
    const PERFORMANCE_CACHE = 'bookster_performance_v3_';
    /** When a booking, appointment or payment last changed; a cached report built before it is never served. */
    const CHANGED_OPTION = 'bookster_analytics_changed';

    /** Runs on every request: money also moves outside the REST API (gateway returns, WooCommerce, cron). */
    public static function watch_changes(): void {
        foreach ( [ BookingModel::TABLE, AppointmentModel::TABLE, TransactionModel::TABLE, TransactionLineModel::TABLE ] as $table ) {
            add_action( "bookster_data_model_{$table}_saved", [ self::class, 'mark_changed' ] );
            add_action( "bookster_data_model_{$table}_deleted", [ self::class, 'mark_changed' ] );
        }
        add_action( 'bookster_bookings_deleted', [ self::class, 'mark_changed' ] );
    }

    /**
     * Writes nothing during the save: `_saved` also fires on a failed insert, whose caller then reads
     * `$wpdb->last_error`, and an option write would clear it. A REST change is written before its
     * response goes out, as a server may send it before shutdown runs; shutdown covers the rest.
     */
    public static function mark_changed(): void {
        if ( ! has_action( 'shutdown', [ self::class, 'write_changed' ] ) ) {
            add_filter( 'rest_post_dispatch', [ self::class, 'write_before_response' ] );
            add_action( 'shutdown', [ self::class, 'write_changed' ] );
        }
    }

    /**
     * @param mixed $response The REST response, passed through.
     * @return mixed
     */
    public static function write_before_response( $response ) {
        self::write_changed();
        return $response;
    }

    public static function write_changed(): void {
        update_option( self::CHANGED_OPTION, uniqid( '', true ), false );
    }

    private static function changed_stamp(): string {
        return (string) get_option( self::CHANGED_OPTION, '' );
    }

    /** @var AnalyticsService */
    private $analytics_service;
    /** @var AgentsService */
    private $agents_service;

    protected function __construct() {
        $this->analytics_service = AnalyticsService::get_instance();
        $this->agents_service    = AgentsService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        register_rest_route(
            self::REST_NAMESPACE,
            'analytics/overview',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_query_overview' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            'analytics/performance',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_query_performance' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            'analytics/leaderboards/agents',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_query_leaderboard_agents' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            'analytics/leaderboards/services',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_query_leaderboard_services' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_records_cap' ],
                ],
            ]
        );

        $agent_id_args = [
            'agent_id' => [
                'type'              => 'number',
                'required'          => true,
                'sanitize_callback' => 'absint',
            ],
        ];
        register_rest_route(
            self::REST_NAMESPACE,
            'analytics/as-agent/(?P<agent_id>\d+)/overview',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_query_overview_by_agent' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => $agent_id_args,
                ],
            ]
        );
        register_rest_route(
            self::REST_NAMESPACE,
            'analytics/as-agent/(?P<agent_id>\d+)/performance',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_query_performance_by_agent' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_agent_records_cap' ],
                    'args'                => $agent_id_args,
                ],
            ]
        );
    }

    public function query_overview( \WP_REST_Request $request ) {
        $args               = AnalyticsArgs::overview( $request->get_json_params() );
        $performance_report = $this->cached_performance_report( $args['performance'], null, true );

        return [
            'performance'        => $performance_report,
            'serviceLeaderboard' => $this->cached_leaderboard( 'services', $args['serviceLeaderboard'], true ),
            'agentLeaderboard'   => $this->cached_leaderboard( 'agents', $args['agentLeaderboard'], true ),
        ];
    }

    public function query_performance( \WP_REST_Request $request ) {
        return $this->cached_performance_report( AnalyticsArgs::performance( $request->get_json_params() ), null, false );
    }

    public function query_leaderboard_agents( \WP_REST_Request $request ) {
        return $this->cached_leaderboard( 'agents', AnalyticsArgs::leaderboard( $request->get_json_params() ), false );
    }

    public function query_leaderboard_services( \WP_REST_Request $request ) {
        return $this->cached_leaderboard( 'services', AnalyticsArgs::leaderboard( $request->get_json_params() ), false );
    }

    /**
     * Like cached_performance_report(): one entry per kind, served only for the filter it was built with.
     *
     * @param string $kind       `agents` or `services`.
     * @param array  $args       AnalyticsArgs::leaderboard().
     * @param bool   $read_cache
     * @return array{rows: array}
     */
    private function cached_leaderboard( string $kind, array $args, bool $read_cache ): array {
        $cache_key = 'bookster_leaderboard_' . $kind;

        $cached = $read_cache ? get_transient( $cache_key ) : false;
        if ( self::is_fresh( $cached, $args['filter'] ) ) {
            return $cached['report'];
        }

        [ $current_from, $current_to ]   = $args['filter']['currentRange'];
        [ $previous_from, $previous_to ] = $args['filter']['previousRange'];
        $rows                            = 'agents' === $kind
            ? $this->analytics_service->query_leaderboard_agents( $current_from, $current_to, $previous_from, $previous_to )
            : $this->analytics_service->query_leaderboard_services( $current_from, $current_to, $previous_from, $previous_to );
        $report                          = [ 'rows' => $rows ];

        if ( $read_cache || $args['saveTransient'] ) {
            $entry = [
                'filter' => $args['filter'],
                'report' => $report,
                'stamp'  => self::changed_stamp(),
            ];
            set_transient( $cache_key, $entry, MINUTE_IN_SECONDS * 10 );
        }
        return $report;
    }

    public function query_overview_by_agent( \WP_REST_Request $request ) {
        $agent_id = $this->require_own_agent( (int) $request->get_param( 'agent_id' ) );
        $args     = AnalyticsArgs::overview( $request->get_json_params(), false );

        return [ 'performance' => $this->cached_performance_report( $args['performance'], $agent_id, true ) ];
    }

    public function query_performance_by_agent( \WP_REST_Request $request ) {
        $agent_id = $this->require_own_agent( (int) $request->get_param( 'agent_id' ) );
        return $this->cached_performance_report( AnalyticsArgs::performance( $request->get_json_params() ), $agent_id, false );
    }

    /**
     * One cached report per range in AnalyticsArgs::INTERVAL_RANGES (and agent); any other range is never cached.
     * The entry keeps its filter and serves only the same filter, so a request for other dates can't replace
     * what every dashboard reads.
     *
     * @param array    $args       AnalyticsArgs::performance().
     * @param int|null $agent_id
     * @param bool     $read_cache The overview serves a cached report; the range picker always recomputes.
     */
    private function cached_performance_report( array $args, $agent_id, bool $read_cache ): array {
        $cache_key = null === $args['intervalRange'] ? null : self::PERFORMANCE_CACHE . $args['intervalRange'] . ( null === $agent_id ? '' : '_agent_' . $agent_id );

        $cached = null !== $cache_key && $read_cache ? get_transient( $cache_key ) : false;
        if ( self::is_fresh( $cached, $args['filter'] ) ) {
            return $cached['report'];
        }
        $report = $this->performance_report( $args, $agent_id );
        if ( null !== $cache_key && ( $read_cache || $args['saveTransient'] ) ) {
            $entry = [
                'filter' => $args['filter'],
                'report' => $report,
                'stamp'  => self::changed_stamp(),
            ];
            set_transient( $cache_key, $entry, MINUTE_IN_SECONDS * 10 );
        }
        return $report;
    }

    /**
     * @param mixed $cached A transient entry, or false.
     * @param array $filter The filter the request asks for.
     */
    private static function is_fresh( $cached, array $filter ): bool {
        return is_array( $cached ) && isset( $cached['report'] )
            && ( $cached['filter'] ?? null ) === $filter
            && ( $cached['stamp'] ?? null ) === self::changed_stamp();
    }

    /**
     * @param array    $args     `filter`, `intervalStep`.
     * @param int|null $agent_id
     */
    private function performance_report( array $args, $agent_id ): array {
        [ $current_from, $current_to ]   = $args['filter']['currentRange'];
        [ $previous_from, $previous_to ] = $args['filter']['previousRange'];
        $step                            = $args['intervalStep'];

        return [
            'intervals'         => $this->analytics_service->query_performance_intervals( $current_from, $current_to, $step, $agent_id ),
            'previousIntervals' => $this->analytics_service->query_performance_intervals( $previous_from, $previous_to, $step, $agent_id ),
            'totals'            => [
                'current'  => $this->analytics_service->query_performance_report( $current_from, $current_to, $agent_id ),
                'previous' => $this->analytics_service->query_performance_report( $previous_from, $previous_to, $agent_id ),
            ],
        ];
    }

    /** @param int $agent_id */
    private function require_own_agent( int $agent_id ): int {
        $this->agents_service->require_current_user_agent( $agent_id );
        return $agent_id;
    }

    public function exec_query_overview( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'query_overview' ], $request );
    }
    public function exec_query_performance( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'query_performance' ], $request );
    }
    public function exec_query_leaderboard_agents( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'query_leaderboard_agents' ], $request );
    }
    public function exec_query_leaderboard_services( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'query_leaderboard_services' ], $request );
    }

    public function exec_query_overview_by_agent( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'query_overview_by_agent' ], $request );
    }
    public function exec_query_performance_by_agent( \WP_REST_Request $request ) {
        return $this->exec_read( [ $this, 'query_performance_by_agent' ], $request );
    }
}
