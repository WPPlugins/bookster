<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Format\FieldFormat;
use Bookster\Features\Payment\PaymentGateway;
use Bookster\Features\Payment\Gateways\FreeGateway;
use Bookster\Features\Payment\Gateways\PayLaterGateway;

/**
 * Payment Service
 *
 * @method static PaymentService get_instance()
 */
class PaymentService extends BaseService {
    use SingletonTrait;

    /** @var SettingsService */
    private $settings_service;
    /** @var array<string, PaymentGateway>|null */
    private $gateways = null;

    protected function __construct() {
        $this->settings_service = SettingsService::get_instance();
    }

    public function get_currency() {
        $public_data = $this->settings_service->get_public_data();
        $currency    = $public_data['paymentSettings']['currency'];

        return $currency;
    }


    /**
     * Same output as `formatPrice` in the admin and the booking form.
     *
     * @param string $price A raw number such as `Decimal::to_string()` or a price column, not formatted text.
     */
    public function format_price( string $price ): string {
        return FieldFormat::price( $price, $this->settings_service->get_public_data()['paymentSettings'] );
    }

    /**
     * Every registered gateway, enabled or not, by id.
     *
     * @return array<string, PaymentGateway>
     */
    public function get_gateways(): array {
        if ( null !== $this->gateways ) {
            return $this->gateways;
        }

        /**
         * Payment gateways the checkout can use. A gateway add-on appends its PaymentGateway.
         *
         * @param PaymentGateway[] $gateways
         */
        $gateways = apply_filters( 'bookster_payment_gateways', [ new PayLaterGateway(), new FreeGateway() ] );

        $by_id = [];
        foreach ( is_array( $gateways ) ? $gateways : [] as $gateway ) {
            if ( $gateway instanceof PaymentGateway ) {
                $by_id[ $gateway->id() ] = $gateway;
            }
        }
        // Add-ons register while plugins load; a list read before `init` may miss one, so don't keep it.
        if ( did_action( 'init' ) ) {
            $this->gateways = $by_id;
        }
        return $by_id;
    }

    public function get_gateway( string $id ): ?PaymentGateway {
        return $this->get_gateways()[ $id ] ?? null;
    }

    /**
     * The checkout offers free, pay later, and one pay-now gateway: the one in `paymentGateway.now`
     * (when two are on, the add-on that sets it last wins).
     *
     * @param string $payment_gateway_key Gateway id from the booking request.
     */
    public function is_payment_gateway_enabled( string $payment_gateway_key ) {
        if ( PaymentGatewayEnum::FREE === $payment_gateway_key ) {
            return true;
        }

        $payment_gateway = $this->settings_service->get_public_data()['paymentGateway'];
        if ( $payment_gateway_key !== $payment_gateway['now'] && $payment_gateway_key !== $payment_gateway['later'] ) {
            return false;
        }

        $gateway = $this->get_gateway( $payment_gateway_key );
        return null !== $gateway && $gateway->is_enabled();
    }
}
