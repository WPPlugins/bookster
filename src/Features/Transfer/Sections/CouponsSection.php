<?php
namespace Bookster\Features\Transfer\Sections;

use Bookster\Features\Transfer\IdMap;
use Bookster\Features\Transfer\Rows;
use Bookster\Features\Transfer\SectionResult;
use Bookster\Features\Transfer\TransferSection;
use Bookster\Features\Utils\RandomUtils;
use Bookster\Services\CleanService;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Coupons (Discounts & Fees add-on). `conditions.services` / `conditions.agents` hold refs.
 *
 * `conditions.customers` is kept so the import can tell a customer-only coupon apart:
 * customers are not part of the export, and an empty list means "everyone".
 * Import disables a coupon whose customer, service or agent limit cannot be kept, rather than widen it.
 *
 * @method static CouponsSection get_instance()
 */
class CouponsSection implements TransferSection {
    use SingletonTrait;

    public const SERVICE_CLASS = 'Bookster_Discounts_Fees\Services\DiscountsFeesService';

    public function key(): string {
        return 'coupons';
    }

    public function is_available(): bool {
        return class_exists( self::SERVICE_CLASS );
    }

    public function export(): array {
        if ( ! $this->is_available() ) {
            return [];
        }

        $settings = call_user_func( [ self::SERVICE_CLASS, 'get_instance' ] )->get_settings();
        return self::shape( $settings['pricing'] ?? [] );
    }

    /**
     * @param  array[] $pricing Stored pricing items.
     * @return array[]
     */
    public static function shape( array $pricing ): array {
        return array_values(
            array_map(
                function ( $coupon ) {
                    unset( $coupon['pricing_id'], $coupon['usage_count'] );
                    return $coupon;
                },
                $pricing
            )
        );
    }

    public function import( array $data, IdMap $map, bool $as_demo_data ): SectionResult {
        $result = new SectionResult();
        if ( empty( $data ) ) {
            return $result;
        }
        if ( ! $this->is_available() ) {
            $result->skip( 'Coupons', 'The Discounts & Fees addon is not active.', count( $data ) );
            return $result;
        }

        $service  = call_user_func( [ self::SERVICE_CLASS, 'get_instance' ] );
        $settings = $service->get_settings();
        $pricing  = is_array( $settings['pricing'] ?? null ) ? $settings['pricing'] : [];
        $codes    = self::coupon_codes( $pricing );

        foreach ( array_values( $data ) as $i => $coupon_data ) {
            $label  = Rows::label( $coupon_data, 'Coupon', $i );
            $errors = self::validate_coupon( $coupon_data );
            if ( ! empty( $errors ) ) {
                $result->skip( $label, implode( ' ', $errors ) );
                continue;
            }

            $code = self::normalize_code( $coupon_data['coupon_code'] ?? '' );
            if ( isset( $codes[ $code ] ) ) {
                $result->skip( $label, 'A coupon with this code already exists.' );
                continue;
            }

            list( $coupon, $warnings ) = self::prepare_coupon( $coupon_data, RandomUtils::gen_unique_id(), $map );

            $pricing[]      = $coupon;
            $codes[ $code ] = true;
            $result->add_imported( 'coupon', $coupon['pricing_id'] );
            foreach ( $warnings as $warning ) {
                $result->warn( $label, $warning );
            }
        }//end foreach

        $created_ids = $result->created( 'coupon' );
        if ( ! empty( $created_ids ) ) {
            $service->patch_settings( [ 'pricing' => $pricing ] );
            if ( $as_demo_data ) {
                CleanService::get_instance()->mark_imported_coupons( $created_ids );
            }
        }

        return $result;
    }

    /**
     * The stored coupon: a new ID, unused, with service and agent limits pointed at the target's records.
     *
     * Disabled when a limit cannot be kept: an empty list means "everyone", so dropping every
     * linked record, or the customer list (customers are not imported), would widen the coupon.
     *
     * @param  array  $row        A valid coupon row.
     * @param  string $pricing_id New ID on the target.
     * @param  IdMap  $map
     * @return array{0: array, 1: string[]} The coupon, and warnings.
     */
    public static function prepare_coupon( array $row, string $pricing_id, IdMap $map ): array {
        $coupon                = $row;
        $coupon['pricing_id']  = $pricing_id;
        $coupon['usage_count'] = 0;
        $coupon['total']       = $coupon['total'] ?? 'unlimited';
        $coupon['limit']       = $coupon['limit'] ?? 'unlimited';
        $warnings              = [];
        $disable_reasons       = [];

        $conditions = is_array( $coupon['conditions'] ?? null ) ? $coupon['conditions'] : [];
        $links      = [
            'services' => IdMap::SERVICE,
            'agents'   => IdMap::AGENT,
        ];
        foreach ( $links as $key => $type ) {
            if ( empty( $conditions[ $key ] ) ) {
                continue;
            }
            list( $conditions[ $key ], $dropped ) = $map->map_list( $type, $conditions[ $key ] );
            if ( empty( $conditions[ $key ] ) ) {
                $disable_reasons[] = "none of its $key were imported.";
            } elseif ( $dropped > 0 ) {
                $warnings[] = sprintf( '%d of its %s were not imported and were removed from it.', $dropped, $key );
            }
        }
        if ( ! empty( $conditions['customers'] ) ) {
            $conditions['customers'] = [];
            $disable_reasons[]       = 'it was limited to customers, who are not imported.';
        }
        if ( isset( $coupon['conditions'] ) ) {
            $coupon['conditions'] = $conditions;
        }

        if ( ! empty( $disable_reasons ) && ! empty( $coupon['enabled'] ) ) {
            $coupon['enabled'] = false;
            $warnings[]        = 'Imported disabled: ' . implode( ' ', $disable_reasons );
        }
        return [ $coupon, $warnings ];
    }

    /**
     * @param  mixed $coupon
     * @return string[]
     */
    public static function validate_coupon( $coupon ): array {
        if ( ! is_array( $coupon ) ) {
            return [ 'must be an object.' ];
        }

        $errors = [];
        if ( empty( $coupon['name'] ) || ! is_string( $coupon['name'] ) ) {
            $errors[] = 'needs a name.';
        }
        if ( ! in_array( $coupon['formula'] ?? null, [ 'fixed', 'rate' ], true ) ) {
            $errors[] = 'formula must be fixed or rate.';
        }
        if ( ! isset( $coupon['operand'] ) || ! is_numeric( $coupon['operand'] ) ) {
            $errors[] = 'operand must be a number.';
        }
        if ( ! isset( $coupon['coupon_code'] ) || '' === $coupon['coupon_code'] ) {
            $errors[] = 'needs a coupon_code.';
        } elseif ( ! is_string( $coupon['coupon_code'] ) || mb_strlen( $coupon['coupon_code'] ) < 3 || mb_strlen( $coupon['coupon_code'] ) > 20 ) {
            $errors[] = 'coupon_code must be 3 to 20 characters.';
        }
        if ( ! is_bool( $coupon['enabled'] ?? null ) ) {
            $errors[] = 'enabled must be true or false.';
        }
        foreach ( [ 'total', 'limit' ] as $key ) {
            if ( isset( $coupon[ $key ] ) && 'unlimited' !== $coupon[ $key ] && ( ! is_int( $coupon[ $key ] ) || $coupon[ $key ] < 1 ) ) {
                $errors[] = "$key must be a positive whole number or unlimited.";
            }
        }
        if ( isset( $coupon['conditions'] ) && ! is_array( $coupon['conditions'] ) ) {
            $errors[] = 'conditions must be an object.';
        }
        foreach ( [ 'services', 'agents', 'customers' ] as $key ) {
            if ( isset( $coupon['conditions'][ $key ] ) && ! is_array( $coupon['conditions'][ $key ] ) ) {
                $errors[] = "conditions.$key must be a list.";
            }
        }
        return $errors;
    }

    /**
     * @param  array[] $pricing Stored pricing items.
     * @return array<string, true> Normalized codes in use.
     */
    public static function coupon_codes( array $pricing ): array {
        $codes = [];
        foreach ( $pricing as $item ) {
            $code = self::normalize_code( $item['coupon_code'] ?? '' );
            if ( '' !== $code ) {
                $codes[ $code ] = true;
            }
        }
        return $codes;
    }

    /**
     * @param  mixed $code
     * @return string
     */
    private static function normalize_code( $code ): string {
        return is_string( $code ) ? strtolower( trim( $code ) ) : '';
    }
}
