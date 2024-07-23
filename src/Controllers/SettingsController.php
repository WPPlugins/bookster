<?php
namespace Bookster\Controllers;

use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\SettingsService;
use Bookster\Services\EmailsService;
use Bookster\Engine\BEPages\IntroPage;

/**
 * Settings Controller
 *
 * @method static SettingsController get_instance()
 */
class SettingsController extends BaseRestController {
    use SingletonTrait;

    /** @var SettingsService */
    private $settings_service;
    /** @var EmailsService */
    private $emails_service;

    protected function __construct() {
        $this->settings_service = SettingsService::get_instance();
        $this->emails_service   = EmailsService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        register_rest_route(
            self::REST_NAMESPACE,
            '/settings/general',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_general_settings' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/settings/schedule',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_schedule_settings' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/settings/holidays',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_holidays_settings' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/settings/permissions',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_permissions_settings' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/settings/payment',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_payment_settings' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/settings/notice',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_notice_settings' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/settings/notice/send-test-mail',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_notice_send_test_mail' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/settings/intro',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_intro_state' ],
                    'permission_callback' => [ IntroPage::class, 'require_caps_for_intro' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/settings/customize',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_patch_customize_settings' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );
    }

    public function patch_general_settings( \WP_REST_Request $request ) {
        $json_params = $request->get_json_params();
        $this->settings_service->update_general_settings( $json_params['general'] );
        do_action( 'bookster_update_general_settings', $json_params );
    }

    public function patch_schedule_settings( \WP_REST_Request $request ) {
        $json_params = $request->get_json_params();
        $this->settings_service->update_schedule_settings( $json_params['schedule'] );
        do_action( 'bookster_update_schedule_settings', $json_params );
    }

    public function patch_holidays_settings( \WP_REST_Request $request ) {
        $json_params = $request->get_json_params();
        $this->settings_service->update_holidays_settings( $json_params['holidays'] );
        do_action( 'bookster_update_holidays_settings', $json_params );
    }

    public function patch_permissions_settings( \WP_REST_Request $request ) {
        $json_params = $request->get_json_params();
        $this->settings_service->update_permissions_settings( $json_params['permissions'] );
        do_action( 'bookster_update_permissions_settings', $json_params );
    }

    public function patch_payment_settings( \WP_REST_Request $request ) {
        $json_params = $request->get_json_params();
        $this->settings_service->update_payment_settings( $json_params['payment'] );
        do_action( 'bookster_update_payment_settings', $json_params );
    }

    public function patch_notice_settings( \WP_REST_Request $request ) {
        $json_params = $request->get_json_params();
        $this->settings_service->update_notice_settings( $json_params );
        do_action( 'bookster_update_notice_settings', $json_params );
    }

    public function patch_notice_send_test_mail( \WP_REST_Request $request ) {
        $json_params = $request->get_json_params();

        if ( is_user_logged_in() ) {
            $current_user_id     = get_current_user_id();
            $bookster_email_test = get_user_meta( $current_user_id, 'bookster_email_test', true );

            if ( $json_params['email_to'] !== $bookster_email_test ) {
                update_user_meta( $current_user_id, 'bookster_email_test', $json_params['email_to'] );
            }
        }

        return $this->emails_service->send_mail( $json_params['email_to'], $json_params['subject'], $json_params['content'] );
    }

    public function patch_intro_state( \WP_REST_Request $request ) {
        $args = $request->get_json_params();
        $this->settings_service->update_intro_state( $args );
    }

    public function patch_customize_settings( \WP_REST_Request $request ) {
        $json_params = $request->get_json_params();
        $this->settings_service->update_customize_settings( $json_params );
        do_action( 'bookster_update_customize_settings', $json_params );
    }

    public function exec_patch_general_settings( $request ) {
        return $this->exec_write( [ $this, 'patch_general_settings' ], $request );
    }

    public function exec_patch_schedule_settings( $request ) {
        return $this->exec_write( [ $this, 'patch_schedule_settings' ], $request );
    }

    public function exec_patch_permissions_settings( $request ) {
        return $this->exec_write( [ $this, 'patch_permissions_settings' ], $request );
    }

    public function exec_patch_payment_settings( $request ) {
        return $this->exec_write( [ $this, 'patch_payment_settings' ], $request );
    }

    public function exec_patch_holidays_settings( $request ) {
        return $this->exec_write( [ $this, 'patch_holidays_settings' ], $request );
    }

    public function exec_patch_notice_settings( $request ) {
        return $this->exec_write( [ $this, 'patch_notice_settings' ], $request );
    }

    public function exec_patch_notice_send_test_mail( $request ) {
        return $this->exec_write( [ $this, 'patch_notice_send_test_mail' ], $request );
    }


    public function exec_patch_intro_state( $request ) {
        return $this->exec_write( [ $this, 'patch_intro_state' ], $request );
    }

    public function exec_patch_customize_settings( $request ) {
        return $this->exec_write( [ $this, 'patch_customize_settings' ], $request );
    }
}
