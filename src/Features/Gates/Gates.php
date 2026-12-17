<?php
namespace Bookster\Features\Gates;

use Bookster\Features\Order\OrderKinds;
use Bookster\Services\OrdersService;

/**
 * Feature gates: ship unfinished features dark and turn them on by stage.
 *
 * - stable: always on.
 * - beta:   on in `-dev` versions or when BOOKSTER_IS_DEVELOPMENT is true. Off in release zips.
 * - dev:    on only when BOOKSTER_IS_DEVELOPMENT is true.
 *
 * Override per site with `define( 'BOOKSTER_GATES', [ 'name' => true|false ] )` in wp-config.
 * Addons register their own gates through the `bookster_gates` filter, as stable or dev: beta
 * follows core's version, which says nothing about an add-on's, so an add-on beta acts as dev.
 */
class Gates {
    const STABLE = 'stable';
    const BETA   = 'beta';
    const DEV    = 'dev';

    const ACTIVITY = 'activity';
    // Orders page, menu item and booking-details link. Data, REST and guard are ungated. Stable on any
    // site that can create or already has orders (with_orders()).
    const ORDERS = 'orders';

    /** Core gates: name => stage. Promote a feature by changing its stage to stable. */
    const REGISTRY = [
        self::ACTIVITY => self::STABLE,
        self::ORDERS   => self::DEV,
    ];

    public static function on( string $gate ): bool {
        $gates = self::all();
        return isset( $gates[ $gate ] ) && true === $gates[ $gate ];
    }

    /**
     * Resolved gate map for the current site.
     *
     * @return array<string, bool>
     */
    public static function all(): array {
        $has_orders = [] !== OrderKinds::registered() || (bool) get_option( OrdersService::HAS_ORDERS_OPTION );
        $core       = self::with_orders( self::REGISTRY, $has_orders );
        $registry   = apply_filters( 'bookster_gates', $core );

        return self::resolve(
            is_array( $registry ) ? self::close_addon_beta( $registry, $core ) : $core,
            BOOKSTER_VERSION,
            defined( 'BOOKSTER_IS_DEVELOPMENT' ) && true === BOOKSTER_IS_DEVELOPMENT,
            defined( 'BOOKSTER_GATES' ) && is_array( BOOKSTER_GATES ) ? BOOKSTER_GATES : []
        );
    }

    /**
     * A site that can create orders, or has some, gets a stable Orders page; `bookster_gates` and
     * overrides still win.
     *
     * @param array<string, string> $registry   name => stage.
     * @param bool                  $has_orders an add-on registers an order kind, or an order exists.
     * @return array<string, string>
     */
    public static function with_orders( array $registry, bool $has_orders ): array {
        if ( $has_orders ) {
            $registry[ self::ORDERS ] = self::STABLE;
        }
        return $registry;
    }

    /**
     * @param array<string, string> $registry name => stage, after the filter.
     * @param array<string, string> $core     core's own gates.
     * @return array<string, string>
     */
    public static function close_addon_beta( array $registry, array $core ): array {
        foreach ( $registry as $name => $stage ) {
            if ( self::BETA === $stage && ! array_key_exists( $name, $core ) ) {
                $registry[ $name ] = self::DEV;
            }
        }
        return $registry;
    }

    /**
     * @param array<string, string> $registry       name => stage.
     * @param string                $version        plugin version.
     * @param bool                  $is_development BOOKSTER_IS_DEVELOPMENT.
     * @param array<string, mixed>  $overrides      name => bool-like ('false', 0, 'off' are off), applied last. Invalid values are ignored.
     * @return array<string, bool>
     */
    public static function resolve( array $registry, string $version, bool $is_development, array $overrides ): array {
        $is_dev_version = false !== strpos( $version, '-dev' );

        $gates = [];
        foreach ( $registry as $name => $stage ) {
            $gates[ (string) $name ] = self::stage_on( $stage, $is_dev_version, $is_development );
        }
        foreach ( $overrides as $name => $value ) {
            // filter_var() reads null and '' as false, not as invalid.
            if ( null === $value || ( is_string( $value ) && '' === trim( $value ) ) ) {
                continue;
            }
            $on = filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
            if ( null !== $on ) {
                $gates[ (string) $name ] = $on;
            }
        }

        return $gates;
    }

    /**
     * @param mixed $stage          registered stage; unknown stages are off.
     * @param bool  $is_dev_version version contains `-dev`.
     * @param bool  $is_development BOOKSTER_IS_DEVELOPMENT.
     */
    private static function stage_on( $stage, bool $is_dev_version, bool $is_development ): bool {
        if ( self::STABLE === $stage ) {
            return true;
        }
        if ( self::BETA === $stage ) {
            return $is_dev_version || $is_development;
        }
        if ( self::DEV === $stage ) {
            return $is_development;
        }
        return false;
    }
}
