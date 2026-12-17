<?php
namespace Bookster\Engine\Booking;

use Bookster\Features\Auth\Caps;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\Payments\RefundService;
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

    /** Gateways Bookster's own add-ons provide, named in the update notice. */
    private const ADDON_GATEWAYS = [
        PaymentGatewayEnum::STRIPE => 'Bookster Stripe',
        PaymentGatewayEnum::PAYPAL => 'Bookster PayPal',
    ];

    /** @var PaymentService */
    private $payment_service;
    /** @var string[] Pay-now gateways an add-on offers without registering a PaymentGateway. */
    private $outdated = [];

    protected function __construct() {
        $this->payment_service = PaymentService::get_instance();

        add_filter( 'bookster_public_data', [ $this, 'drop_unregistered_gateway' ], PHP_INT_MAX );
        add_action( 'admin_notices', [ $this, 'render_outdated_gateway_notice' ] );
        add_action( 'admin_notices', [ $this, 'render_outdated_template_notice' ] );
        add_action( 'admin_notices', [ $this, 'render_refund_failures_notice' ] );
    }

    /**
     * A gateway add-on built before the checkout contract still names itself the pay-now gateway.
     * Its charge runs outside the contract (charged before the slot is reserved, never refunded), so
     * the form must not offer it. Then core writes `now` and `choices` over whatever add-ons wrote, so a
     * 3.4 add-on that still sets `now` can't make it disagree with the choices.
     *
     * @param array $public_data
     */
    public function drop_unregistered_gateway( $public_data ) {
        $now = $public_data['paymentGateway']['now'] ?? null;
        if ( null !== $now && ! array_key_exists( $now, $this->payment_service->get_gateways() ) ) {
            $this->outdated[] = $now;
        }
        $public_data['paymentGateway'] = $this->payment_service->public_gateway_data( (array) ( $public_data['paymentGateway'] ?? [] ) + [ 'later' => null ] );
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

    /**
     * A Booking Template add-on from before the core checkout step draws its own, so the step's fixes skip it.
     * It still books, so this only asks for an update.
     */
    public static function template_needs_update(): bool {
        return defined( 'BOOKSTER_TEMPLATE_VERSION' ) && ! defined( 'BOOKSTER_TEMPLATE_CHECKOUT_SHELL' );
    }

    public function render_outdated_template_notice() {
        if ( ! current_user_can( Caps::MANAGE_SHOP_SETTINGS_CAP ) || ! self::template_needs_update() ) {
            return;
        }
        ?>
        <div class="notice notice-warning">
            <p>
                <?php esc_html_e( 'Bookster Booking Template needs an update for this version of Bookster. Its booking forms keep working, with the older payment step.', 'bookster' ); ?>
                <?php if ( current_user_can( 'update_plugins' ) ) : ?>
                    <a href="<?php echo esc_url( admin_url( 'plugins.php?plugin_status=upgrade' ) ); ?>"><?php esc_html_e( 'Update now', 'bookster' ); ?></a>
                <?php endif; ?>
            </p>
        </div>
        <?php
    }

    // The list itself is the Failed refunds page.
    public function render_refund_failures_notice() {
        if ( ! current_user_can( Caps::MANAGE_SHOP_RECORDS_CAP ) ) {
            return;
        }
        $count = RefundService::get_instance()->failed_count();
        if ( 0 === $count ) {
            return;
        }
        ?>
        <div class="notice notice-error">
            <p>
                <strong><?php esc_html_e( 'Bookster:', 'bookster' ); ?></strong>
                <?php
                echo esc_html(
                    sprintf(
                        /* translators: %d: how many refunds */
                        _n( '%d refund failed and needs you.', '%d refunds failed and need you.', $count, 'bookster' ),
                        $count
                    )
                );
                ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=bookster-manager#/refunds' ) ); ?>"><?php esc_html_e( 'Open Failed refunds', 'bookster' ); ?></a>
            </p>
        </div>
        <?php
    }
}
