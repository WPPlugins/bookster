<?php
namespace Bookster\Features\Gates;

use Bookster\Features\License\LicenseHelper;
use Bookster\Features\License\ProFeatures;

/**
 * Which plans include each paid feature: the one place that maps features to plans. Feature code
 * asks `can()`; only code about the plan itself (license dialogs, plans table) names a plan.
 * Mirrored in `packages/utils/src/helpers/entitlements.helper.ts`; both are pinned by
 * `packages/utils/src/helpers/__fixtures__/entitlements.cases.json`.
 */
class Entitlements {

    public const PLAN_FREE       = 'Free';
    public const PLAN_PRO        = 'Pro';
    public const PLAN_ALL_ACCESS = 'AllAccess';

    public const MULTIPLE_CATEGORIES     = 'multiple_categories';
    public const MULTIPLE_AGENTS         = 'multiple_agents';
    public const FULL_CUSTOMER_DASHBOARD = 'full_customer_dashboard';
    public const PREMIUM_ADDONS          = 'premium_addons';
    public const PRO_STARTER_SITES       = 'pro_starter_sites';
    public const PACKAGES                = 'packages';
    public const DEVELOPER_TOOLS         = 'developer_tools';

    /** What public pages (booking form, customer dashboard) ask about. */
    public const PUBLIC_FEATURES = [ self::MULTIPLE_AGENTS, self::FULL_CUSTOMER_DASHBOARD ];

    /** @var array<string, string[]> feature => plans that include it. */
    public const PLANS = [
        self::MULTIPLE_CATEGORIES     => [ self::PLAN_PRO, self::PLAN_ALL_ACCESS ],
        self::MULTIPLE_AGENTS         => [ self::PLAN_PRO, self::PLAN_ALL_ACCESS ],
        self::FULL_CUSTOMER_DASHBOARD => [ self::PLAN_PRO, self::PLAN_ALL_ACCESS ],
        self::PREMIUM_ADDONS          => [ self::PLAN_ALL_ACCESS ],
        self::PRO_STARTER_SITES       => [ self::PLAN_PRO, self::PLAN_ALL_ACCESS ],
        self::PACKAGES                => [ self::PLAN_ALL_ACCESS ],
        self::DEVELOPER_TOOLS         => [ self::PLAN_PRO, self::PLAN_ALL_ACCESS ],
    ];

    /**
     * Unknown features are off.
     *
     * @param string $feature One of the feature constants.
     */
    public static function can( string $feature ): bool {
        return self::plan_can( self::plan(), $feature );
    }

    public static function plan_can( string $plan, string $feature ): bool {
        return in_array( $plan, self::PLANS[ $feature ] ?? [], true );
    }

    /** @return 'AllAccess'|'Pro'|'Free' */
    public static function plan(): string {
        return ProFeatures::free_mode() ? self::PLAN_FREE : LicenseHelper::get_license_plan();
    }

    /** The site's plan as support reads it, e.g. "All Access". */
    public static function plan_label(): string {
        $labels = [
            self::PLAN_ALL_ACCESS => 'All Access',
            self::PLAN_PRO        => 'Pro',
            self::PLAN_FREE       => 'Free',
        ];
        $plan   = self::plan();
        return $labels[ $plan ] ?? $plan;
    }

    /**
     * Yes/no answers for the features a page needs; public pages get these, never the table.
     *
     * @param string[] $features
     * @return array<string, bool>
     */
    public static function answers( array $features ): array {
        $plan = self::plan();
        $out  = [];
        foreach ( $features as $feature ) {
            $out[ $feature ] = self::plan_can( $plan, $feature );
        }
        return $out;
    }
}
