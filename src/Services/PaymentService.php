<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Enums\PaymentGatewayEnum;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Utils\OptionUndo;
use Bookster\Features\Format\FieldFormat;
use Bookster\Features\Payment\PaymentGateway;
use Bookster\Features\Payment\Gateways\FreeGateway;
use Bookster\Features\Payment\Gateways\PayLaterGateway;
use Bookster\Services\Payments\PaymentSourcesService;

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
     * Runs a save of payment settings, and puts back every option it wrote when no way to pay is left
     * switched on, or when it throws. Checked on what was just saved, so every add-on's switch counts.
     *
     * @param callable $save Writes the settings.
     * @throws InvalidArgumentException When no way to pay is left.
     * @throws \Throwable What the save throws, after its options are put back.
     */
    public function save_keeping_a_way_to_pay( callable $save ): void {
        $undo = OptionUndo::record();
        try {
            $save();
            if ( empty( $this->checkout_choices( false ) ) ) {
                throw new InvalidArgumentException( esc_html__( 'Keep at least one way to pay switched on.', 'bookster' ) );
            }
        } catch ( \Throwable $ex ) {
            $undo->restore();
            throw $ex;
        }
        $undo->stop();
    }

    /**
     * The ways to pay the checkout offers, in display order: Stripe, PayPal, any other pay-now gateway in
     * registration order, then Pay later. Free is left out: the form books it on its own when nothing is due.
     *
     * @param bool $is_order Several dates in one checkout: gateways without `supports( 'series' )` are left out.
     * @return PaymentGateway[] Enabled gateways only.
     */
    public function checkout_choices( bool $is_order ): array {
        $gateways = $this->get_gateways();
        unset( $gateways[ PaymentGatewayEnum::FREE ], $gateways[ PaymentGatewayEnum::MANUAL ] );

        $first = [];
        foreach ( [ PaymentGatewayEnum::STRIPE, PaymentGatewayEnum::PAYPAL ] as $id ) {
            if ( isset( $gateways[ $id ] ) ) {
                $first[ $id ] = $gateways[ $id ];
            }
        }
        $later   = array_intersect_key( $gateways, [ PaymentGatewayEnum::LATER => true ] );
        $ordered = $first + array_diff_key( $gateways, $first, $later ) + $later;

        return array_values(
            array_filter(
                $ordered,
                static fn( PaymentGateway $gateway ) => $gateway->is_enabled() && ( ! $is_order || $gateway->supports( PaymentGateway::FEATURE_SERIES ) )
            )
        );
    }

    /**
     * One checkout choice as the form and the quote route read it.
     *
     * @param PaymentGateway $gateway
     * @return array{id: string, label: string, kind: string, series: bool} `kind` is `later` for Pay later, `now` otherwise.
     */
    public function choice_data( PaymentGateway $gateway ): array {
        return [
            'id'     => $gateway->id(),
            'label'  => $gateway->label(),
            'kind'   => PaymentGatewayEnum::LATER === $gateway->id() ? 'later' : 'now',
            'series' => $gateway->supports( PaymentGateway::FEATURE_SERIES ),
        ];
    }

    /**
     * `paymentGateway` of the public data: `choices` lists every enabled way to pay, each with `series`, so the form
     * leaves out what an order can't use; `now` is the first pay-now choice, which a booking form template
     * from 3.4 still reads. `sources` lists the payment source ids the form may opt into; the quote says which fit.
     *
     * @param array{later: string|null, now: string|null} $payment_gateway
     * @return array{later: string|null, now: string|null, choices: array[], sources: string[]}
     */
    public function public_gateway_data( array $payment_gateway ): array {
        $choices = array_map( [ $this, 'choice_data' ], $this->checkout_choices( false ) );
        $now     = null;
        foreach ( $choices as $choice ) {
            if ( 'now' === $choice['kind'] ) {
                $now = $choice['id'];
                break;
            }
        }
        $payment_gateway['now']     = $now;
        $payment_gateway['choices'] = $choices;
        $payment_gateway['sources'] = array_keys( PaymentSourcesService::get_instance()->registered() );
        return $payment_gateway;
    }

    /**
     * A request may pay with any enabled checkout choice, and with free. Whether an order may use it is
     * the booking request's check (`supports( 'series' )`).
     *
     * @param string $payment_gateway_key Gateway id from the booking request.
     */
    public function is_payment_gateway_enabled( string $payment_gateway_key ) {
        if ( PaymentGatewayEnum::FREE === $payment_gateway_key ) {
            return true;
        }
        foreach ( $this->checkout_choices( false ) as $gateway ) {
            if ( $gateway->id() === $payment_gateway_key ) {
                return true;
            }
        }
        return false;
    }
}
