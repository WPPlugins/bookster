<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\License\LicenseHelper;
use Bookster\Features\Enums\AddonStatusEnum;

/**
 * Admin Notice Service
 *
 * Handles license checking business logic for admin notices.
 *
 * @method static AdminNoticeService get_instance()
 */
class AdminNoticeService extends BaseService {
    use SingletonTrait;

    /** @var AddonsService */
    private $addons_service;

    protected function __construct() {
        $this->addons_service = AddonsService::get_instance();
    }

    /**
     * Get all license issues.
     *
     * @return array Array of license issue items.
     */
    public function get_license_issues(): array {
        $issues = [];

        // Check all-access license issues
        $all_access_issues = $this->check_all_access_license();
        $issues            = array_merge( $issues, $all_access_issues );

        // Check addon-specific license issues (only if no valid all-access)
        if ( ! $this->has_valid_all_access_license() ) {
            $addon_issues = $this->check_addon_licenses();
            $issues       = array_merge( $issues, $addon_issues );
        }

        return $issues;
    }

    /**
     * Check all-access license status.
     *
     * @return array Array of all-access license issues.
     */
    public function check_all_access_license(): array {
        $issues      = [];
        $license     = LicenseHelper::get_all_access_license();
        $manage_link = admin_url( 'admin.php?page=bookster-manager#/addons' );

        if ( null === $license ) {
            // No all-access license entered - this is not necessarily an issue
            // Only addons without individual licenses will show issues
            return $issues;
        }

        $status = $license['status'] ?? null;

        // Check if license is expiring soon (within 7 days)
        if ( 'active' === $status && ! empty( $license['expiry_date'] ) ) {
            $expiry_timestamp = strtotime( $license['expiry_date'] );
            $today            = strtotime( gmdate( 'Y-m-d' ) );
            $days_until       = (int) floor( ( $expiry_timestamp - $today ) / DAY_IN_SECONDS );

            if ( $days_until >= 0 && $days_until <= 7 ) {
                $issues[] = [
                    'type'    => 'license_expiring_soon',
                    'message' => sprintf(
                    /* translators: %s: expiry date */
                        __( 'Your Bookster All Access license will expire on %s.', 'bookster' ),
                        $license['expiry_date']
                    ),
                    'link'    => $manage_link,
                ];
                return $issues;
            }
        }

        switch ( $status ) {
            case 'expired':
                $issues[] = [
                    'type'    => 'license_expired',
                    'message' => sprintf(
                        /* translators: %s: expiry date */
                        __( 'Your Bookster All Access license expired on %s.', 'bookster' ),
                        $license['expiry_date'] ?? __( 'unknown date', 'bookster' )
                    ),
                    'link'    => $manage_link,
                ];
                break;

            case 'invalid':
                $issues[] = [
                    'type'    => 'license_invalid',
                    'message' => __( 'Your Bookster All Access license key is invalid.', 'bookster' ),
                    'link'    => $manage_link,
                ];
                break;

            case 'deactivated':
                $issues[] = [
                    'type'    => 'license_deactivated',
                    'message' => __( 'Your Bookster All Access license is deactivated on this site.', 'bookster' ),
                    'link'    => $manage_link,
                ];
                break;
        }//end switch

        return $issues;
    }

    /**
     * Check each activated premium addon for valid license.
     *
     * @return array Array of addon license issues.
     */
    public function check_addon_licenses(): array {
        $issues      = [];
        $addon_infos = $this->addons_service->get_addon_infos();
        $manage_link = admin_url( 'admin.php?page=bookster-manager#/addons' );

        foreach ( $addon_infos as $addon ) {
            // Skip if addon is not activated
            if ( AddonStatusEnum::ACTIVATED !== ( $addon['installStatus'] ?? null ) ) {
                continue;
            }

            // Skip free addons (no eddItemId means free)
            if ( ! isset( $addon['eddItemId'] ) ) {
                continue;
            }

            $addon_slug  = $addon['slug'] ?? '';
            $addon_title = $addon['title'] ?? $addon_slug;
            $edd_item_id = $addon['eddItemId'];

            // Check addon-specific license
            $addon_license = LicenseHelper::get_addon_license( $edd_item_id );

            if ( null === $addon_license ) {
                // No license at all for this addon
                $issues[] = [
                    'type'       => 'addon_unlicensed',
                    'addon_slug' => $addon_slug,
                    'message'    => sprintf(
                        /* translators: %s: addon name */
                        __( '%s is installed but no license is activated.', 'bookster' ),
                        $addon_title
                    ),
                    'link'       => $manage_link,
                ];
                continue;
            }

            $status = $addon_license['status'] ?? null;

            // Check if addon license is expiring soon (within 7 days)
            if ( 'active' === $status && ! empty( $addon_license['expiry_date'] ) ) {
                $expiry_timestamp = strtotime( $addon_license['expiry_date'] );
                $today            = strtotime( gmdate( 'Y-m-d' ) );
                $days_until       = (int) floor( ( $expiry_timestamp - $today ) / DAY_IN_SECONDS );

                if ( $days_until >= 0 && $days_until <= 7 ) {
                    $issues[] = [
                        'type'       => 'addon_license_expiring_soon',
                        'addon_slug' => $addon_slug,
                        'message'    => sprintf(
                            /* translators: 1: addon name, 2: expiry date */
                            __( '%1$s license will expire on %2$s.', 'bookster' ),
                            $addon_title,
                            $addon_license['expiry_date']
                        ),
                        'link'       => $manage_link,
                    ];
                    continue;
                }
            }

            switch ( $status ) {
                case 'expired':
                    $issues[] = [
                        'type'       => 'addon_license_expired',
                        'addon_slug' => $addon_slug,
                        'message'    => sprintf(
                            /* translators: 1: addon name, 2: expiry date */
                            __( '%1$s license expired on %2$s.', 'bookster' ),
                            $addon_title,
                            $addon_license['expiry_date'] ?? __( 'unknown date', 'bookster' )
                        ),
                        'link'       => $manage_link,
                    ];
                    break;

                case 'invalid':
                    $issues[] = [
                        'type'       => 'addon_license_invalid',
                        'addon_slug' => $addon_slug,
                        'message'    => sprintf(
                            /* translators: %s: addon name */
                            __( '%s license key is invalid.', 'bookster' ),
                            $addon_title
                        ),
                        'link'       => $manage_link,
                    ];
                    break;

                case 'deactivated':
                    $issues[] = [
                        'type'       => 'addon_license_deactivated',
                        'addon_slug' => $addon_slug,
                        'message'    => sprintf(
                            /* translators: %s: addon name */
                            __( '%s license is deactivated on this site.', 'bookster' ),
                            $addon_title
                        ),
                        'link'       => $manage_link,
                    ];
                    break;
            }//end switch
        }//end foreach

        return $issues;
    }

    /**
     * Check if there is a valid all-access license.
     *
     * @return bool True if all-access license is active.
     */
    public function has_valid_all_access_license(): bool {
        $license = LicenseHelper::get_all_access_license();

        if ( null === $license ) {
            return false;
        }

        return 'active' === ( $license['status'] ?? null );
    }
}
