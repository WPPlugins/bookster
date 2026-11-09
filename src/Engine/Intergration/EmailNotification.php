<?php
namespace Bookster\Engine\Intergration;

use Bookster\Engine\Tasks\SendApptNoticeEmailsTask;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\SettingsService;
use Bookster\Services\PaymentService;
use Bookster\Features\Email\EmailLoader\ApptNoticeEmailLoader;

/**
 * The email channel of the built-in notices (NoticeService decides who gets which notice).
 */
class EmailNotification {
    use SingletonTrait;

    /** @var SettingsService */
    private $settings_service;

    /** Hooks Initialization */
    protected function __construct() {
        $this->settings_service = SettingsService::get_instance();

        add_filter( 'bookster_notice_channels', [ $this, 'register_channel' ] );
        add_action( 'bookster_appt_notice_email_after_datetime', [ $this, 'print_booking_list' ] );
        add_action( 'bookster_appt_notice_email_after_booking_details', [ $this, 'print_order_total' ] );
    }

    /**
     * Under the date of a notice about several bookings: every booking, earliest first.
     *
     * @param ApptNoticeEmailLoader $loader
     */
    public function print_booking_list( $loader ) {
        if ( null === $loader->get_scope() || $loader->message_has_booking_list() ) {
            return;
        }
        ?>
        <p style="margin: 16px 0 4px; font-size: 14px; font-weight: 600; color: inherit;">
            <?php echo esc_html( $loader->get_scope_heading() ); ?> (<?php echo esc_html( (string) $loader->get_scope()->count() ); ?>)
        </p>
        <?php
        echo wp_kses_post( $loader->get_booking_list_html() );
    }

    /**
     * Under the booking details of a notice about several bookings: what they cost together. Not for agents.
     *
     * @param ApptNoticeEmailLoader $loader
     */
    public function print_order_total( $loader ) {
        $scope = $loader->get_scope();
        if ( null === $scope || null === $scope->order ) {
            return;
        }
        $payment_service = PaymentService::get_instance();
        $rows            = [
            /* translators: %d: number of bookings */
            sprintf( __( 'Total for all %d bookings', 'bookster' ), $scope->count() ) => $scope->order['total_amount'],
            __( 'Paid Amount', 'bookster' )       => $scope->order['paid_amount'],
            __( 'Remaining Balance', 'bookster' ) => $scope->order['due_amount'],
        ];
        ?>
        <table style="border: 0; border-spacing: 0; width: 100%; margin: 16px 0 0;">
            <?php foreach ( $rows as $label => $amount ) : ?>
                <tr>
                    <td style="padding: 4px 0 0; margin: 0; font-weight: 600;"><?php echo esc_html( $label ); ?></td>
                    <td style="padding: 4px 0 0; margin: 0; font-weight: 600; text-align: right;"><?php echo esc_html( $payment_service->format_price( (string) $amount ) ); ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php
    }

    /**
     * @param array $channels
     */
    public function register_channel( $channels ) {
        $channels['email'] = [
            'enabled' => [ $this, 'enabled_notices' ],
            'send'    => [ $this, 'send' ],
        ];
        return $channels;
    }

    /** @return string[] */
    public function enabled_notices(): array {
        $notifications = $this->settings_service->get_manager_data()['emailSettings']['notifications'];
        return array_keys(
            array_filter(
                $notifications,
                function ( $notification ) {
                    return true === ( $notification['enabled'] ?? false );
                }
            )
        );
    }

    /**
     * @param array $delivery See NoticeService.
     * @param array $trigger  See TriggerService::emit().
     */
    public function send( array $delivery, array $trigger ) {
        SendApptNoticeEmailsTask::get_instance()->dispatch_notice( $delivery );
    }
}
