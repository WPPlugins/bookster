<?php
namespace Bookster\Engine;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\SettingsService;
use Bookster\Services\Tools\HealthcheckService;

/**
 * Admin enqueue logic
 *
 * @method static Admin get_instance()
 */
class Admin {
    use SingletonTrait;

    /** @var SettingsService */
    private $settings_service;

    protected function __construct() {
        $this->settings_service = SettingsService::get_instance();

        add_filter( 'display_post_states', [ $this, 'add_display_post_states' ], 10, 2 );
        add_action( 'admin_init', [ $this, 'add_privacy_policy_content' ] );
        add_filter( 'debug_information', [ $this, 'add_site_health_info' ] );
    }

    public function add_site_health_info( $info ) {
        return HealthcheckService::get_instance()->add_site_health_info( $info );
    }

    public function add_privacy_policy_content() {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
            return;
        }

        $relay_host = (string) wp_parse_url( BOOKSTER_RELAY_SERVER_URL, PHP_URL_HOST );
        $content    = sprintf(
            '<p class="privacy-policy-tutorial">%s</p><strong class="privacy-policy-tutorial">%s</strong> %s',
            __( 'This applies only if your staff use the Bookster mobile app with push notifications.', 'bookster' ),
            __( 'Suggested text:', 'bookster' ),
            sprintf(
                /* translators: %s: relay server host name */
                __( 'When an appointment is booked, changed, canceled or deleted, we send a notification to the mobile devices of our staff. The notification can contain the customer\'s name and email address and the appointment date and time. It is sent through the Bookster relay service (%s), which passes it through the Expo push service to Apple Push Notification service or Google Firebase Cloud Messaging for delivery. The relay keeps the notification until it is delivered, for about an hour at most, and keeps a device token linked to each staff account while that staff member is signed in to the app. Apple and Google may hold a notification for a device that is offline. Notifications go only to staff members who are signed in to the app and have notifications turned on.', 'bookster' ),
                $relay_host
            )
        );

        wp_add_privacy_policy_content( 'Bookster', wp_kses_post( wpautop( $content, false ) ) );
    }

    public function add_display_post_states( $post_states, $post ) {
        if ( 'page' !== $post->post_type ) {
            return $post_states;
        }

        $customer_dashboard_page_id = $this->settings_service->get_permissions_settings()['customer_dashboard_page_id'];
        if ( $customer_dashboard_page_id === $post->ID ) {
            $post_states['bookster_customer_dashboard'] = __( 'Bookster Customer Dashboard Page', 'bookster' );
        }

        return $post_states;
    }
}
