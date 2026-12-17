<?php
namespace Bookster\Engine\Booking;

use Bookster\Features\Logger;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\Payments\LedgerCheckService;

/**
 * Tools › Site Health reports bookings whose paid amount doesn't match their payment record, and logs them.
 *
 * @method static LedgerHealth get_instance()
 */
class LedgerHealth {
    use SingletonTrait;

    private const LIMIT = 20;

    protected function __construct() {
        add_filter( 'site_status_tests', [ $this, 'register' ] );
        add_action( 'rest_api_init', [ $this, 'register_route' ] );
    }

    /**
     * Async: the check scans every booking since the upgrade, so it must not hold up the Site Health page.
     *
     * @param array $tests
     * @return array
     */
    public function register( $tests ) {
        $tests['async']['bookster_payment_record'] = [
            'label'             => __( 'Bookster payment record', 'bookster' ),
            'test'              => rest_url( 'bookster/v1/site-health/payment-record' ),
            'has_rest'          => true,
            'async_direct_test' => [ $this, 'run' ],
        ];
        return $tests;
    }

    public function register_route() {
        register_rest_route(
            'bookster/v1',
            '/site-health/payment-record',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [ $this, 'run' ],
                'permission_callback' => function () {
                    return current_user_can( 'view_site_health_checks' );
                },
            ]
        );
    }

    public function run(): array {
        $drift  = LedgerCheckService::get_instance()->drift( self::LIMIT );
        $result = [
            'label'       => __( 'Bookster paid amounts match their payments', 'bookster' ),
            'status'      => 'good',
            'badge'       => [
                'label' => __( 'Bookster', 'bookster' ),
                'color' => 'blue',
            ],
            'description' => '<p>' . esc_html__( 'Every booking’s paid amount is the sum of its recorded payments, refunds and adjustments.', 'bookster' ) . '</p>',
            'actions'     => '',
            'test'        => 'bookster_payment_record',
        ];
        if ( empty( $drift ) ) {
            return $result;
        }
        // Logged from the weekly scheduled check only, so page views don't repeat it.
        if ( wp_doing_cron() ) {
            Logger::log_warning( 'Paid amounts that do not match their payment lines', [ 'bookings' => $drift ] );
        }
        $result['label']          = __( 'Some Bookster paid amounts don’t match their payments', 'bookster' );
        $result['status']         = 'recommended';
        $result['badge']['color'] = 'orange';
        $template                 = count( $drift ) < self::LIMIT
            /* translators: %s: booking refs, e.g. BK-7F3K9Q */
            ? __( 'These bookings’ paid amounts were changed outside Bookster, for example by a database edit or a restore: %s. Nothing was changed; check each booking’s payments.', 'bookster' )
            /* translators: %s: booking refs, the first 20 */
            : __( 'Bookings whose paid amounts were changed outside Bookster, for example by a database edit or a restore, the first 20 of them: %s. Nothing was changed; check each booking’s payments.', 'bookster' );
        $result['description'] = '<p>' . esc_html( sprintf( $template, implode( ', ', array_column( $drift, 'ref' ) ) ) ) . '</p>';
        return $result;
    }
}
