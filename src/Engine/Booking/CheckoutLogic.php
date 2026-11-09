<?php
namespace Bookster\Engine\Booking;

use Bookster\Features\Auth\Caps;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\CheckoutService;
use Bookster\Services\PaymentService;
use Bookster\Services\SettingsService;

/**
 * Checkout hooks: the booking form offers only gateways on the checkout contract, and admins hear
 * about a gateway add-on that needs an update and about refunds that failed.
 *
 * @method static CheckoutLogic get_instance()
 */
class CheckoutLogic {
    use SingletonTrait;

    private const CLEAR_REFUND_FAILURES_ACTION = 'bookster_clear_refund_failures';

    /** Gateways Bookster's own add-ons provide, named in the update notice. */
    private const ADDON_GATEWAYS = [
        PaymentGatewayEnum::STRIPE => 'Bookster Stripe',
        PaymentGatewayEnum::PAYPAL => 'Bookster PayPal',
    ];

    /** @var PaymentService */
    private $payment_service;
    /** @var CheckoutService */
    private $checkout_service;
    /** @var string[] Pay-now gateways an add-on offers without registering a PaymentGateway. */
    private $outdated = [];

    protected function __construct() {
        $this->payment_service  = PaymentService::get_instance();
        $this->checkout_service = CheckoutService::get_instance();

        add_filter( 'bookster_public_data', [ $this, 'drop_unregistered_gateway' ], PHP_INT_MAX );
        add_action( 'admin_notices', [ $this, 'render_outdated_gateway_notice' ] );
        add_action( 'admin_notices', [ $this, 'render_refund_failures_notice' ] );
        add_action( 'admin_post_' . self::CLEAR_REFUND_FAILURES_ACTION, [ $this, 'clear_refund_failures' ] );
    }

    /**
     * A gateway add-on built before the checkout contract still names itself the pay-now gateway.
     * Its charge runs outside the contract (charged before the slot is reserved, never refunded), so
     * the form must not offer it.
     *
     * @param array $public_data
     */
    public function drop_unregistered_gateway( $public_data ) {
        $now = $public_data['paymentGateway']['now'] ?? null;
        if ( null !== $now && ! array_key_exists( $now, $this->payment_service->get_gateways() ) ) {
            $this->outdated[]                     = $now;
            $public_data['paymentGateway']['now'] = null;
        }
        return $public_data;
    }

    /** Not dismissible: until the add-on is updated, the booking form silently lacks it. */
    public function render_outdated_gateway_notice() {
        if ( ! current_user_can( Caps::MANAGE_SHOP_SETTINGS_CAP ) ) {
            return;
        }
        $names = $this->outdated_gateway_names();
        if ( empty( $names ) ) {
            return;
        }
        ?>
        <div class="notice notice-warning">
            <?php foreach ( $names as $name ) : ?>
                <p>
                    <?php
                    /* translators: %s: add-on name, e.g. Bookster Stripe */
                    echo esc_html( sprintf( __( '%s needs an update to take payments with this version of Bookster. Until then, the booking form does not offer it.', 'bookster' ), $name ) );
                    ?>
                    <a href="<?php echo esc_url( admin_url( 'plugins.php?plugin_status=upgrade' ) ); ?>"><?php esc_html_e( 'Update now', 'bookster' ); ?></a>
                </p>
            <?php endforeach; ?>
        </div>
        <?php
    }

    /** @return string[] Add-on names of the pay-now gateways dropped from the booking form. */
    public function outdated_gateway_names(): array {
        // Public data is built lazily; build it so drop_unregistered_gateway() has run.
        SettingsService::get_instance()->get_public_data();

        return array_map(
            static fn( $gateway_id ) => self::ADDON_GATEWAYS[ $gateway_id ] ?? $gateway_id,
            array_values( array_unique( $this->outdated ) )
        );
    }

    public function render_refund_failures_notice() {
        if ( ! current_user_can( Caps::MANAGE_SHOP_SETTINGS_CAP ) ) {
            return;
        }
        $failures = $this->checkout_service->get_refund_failures();
        if ( empty( $failures ) ) {
            return;
        }

        $clear_url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::CLEAR_REFUND_FAILURES_ACTION ), self::CLEAR_REFUND_FAILURES_ACTION );
        ?>
        <div class="notice notice-error">
            <p><strong><?php esc_html_e( 'Bookster: refund these payments by hand', 'bookster' ); ?></strong></p>
            <p><?php esc_html_e( 'These bookings failed after the customer paid, and the automatic refund did not go through. Refund each payment in your payment provider\'s dashboard.', 'bookster' ); ?></p>
            <ul style="list-style-type: disc; margin-left: 20px;">
                <?php foreach ( $failures as $failure ) : ?>
                    <li>
                        <?php
                        echo esc_html(
                            sprintf(
                                /* translators: 1: amount, 2: gateway name, 3: payment reference, 4: date */
                                __( '%1$s via %2$s, payment %3$s, on %4$s', 'bookster' ),
                                $this->payment_service->format_price( (string) $failure['amount'] ),
                                $this->gateway_label( (string) $failure['gateway'] ),
                                $failure['reference'] ?? '—',
                                $failure['at']
                            )
                        );
                        ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p><a href="<?php echo esc_url( $clear_url ); ?>" class="button"><?php esc_html_e( 'I have refunded these', 'bookster' ); ?></a></p>
        </div>
        <?php
    }

    private function gateway_label( string $gateway_id ): string {
        $gateway = $this->payment_service->get_gateway( $gateway_id );
        return null === $gateway ? $gateway_id : $gateway->label();
    }

    public function clear_refund_failures() {
        check_admin_referer( self::CLEAR_REFUND_FAILURES_ACTION );
        if ( ! current_user_can( Caps::MANAGE_SHOP_SETTINGS_CAP ) ) {
            wp_die( esc_html__( 'Permission denied', 'bookster' ), 403 );
        }
        $this->checkout_service->clear_refund_failures();
        wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
        exit;
    }
}
