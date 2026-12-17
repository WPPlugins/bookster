<?php
namespace Bookster\Services;

use Bookster\Features\Addons\AddonGate;
use Bookster\Features\Constants\AddonData;
use Bookster\Features\Logger;
use Bookster\Models\ServiceModel;
use Bookster\Models\ServiceMetaModel;
use Bookster\Services\SettingsService;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Enums\AddonStatusEnum;
use Bookster\Features\License\LicenseHelper;
use Bookster\Services\Addons\AddonLicenseTrait;
use Bookster\Services\Addons\AddonInstallerTrait;
use Bookster\Features\Errors\InvalidArgumentException;

/**
 * Addons Service
 *
 * @method static AddonsService get_instance()
 */
class AddonsService extends BaseService {
    use SingletonTrait;
    use AddonLicenseTrait;
    use AddonInstallerTrait;

    const ADDON_VERSIONS_TRANSIENT = 'bookster_addon_versions';
    const ADDON_VERSIONS_TTL       = 12 * HOUR_IN_SECONDS;

    const GATEWAY_ADDONS = [ 'bookster-stripe', 'bookster-paypal' ];

    /** @var SettingsService */
    private $settings_service;

    private $addon_infos = null;

    protected function __construct() {
        $this->settings_service = SettingsService::get_instance();
    }

    public function get_addon_infos() {
        if ( null !== $this->addon_infos ) {
            return $this->addon_infos;
        }

        $addon_infos   = AddonData::SUPPORTED_ADDONS;
        $descriptions  = AddonData::descriptions();
        $update_cache  = get_site_transient( 'update_plugins' );
        $version_cache = get_site_transient( self::ADDON_VERSIONS_TRANSIENT );
        if ( ! is_array( $version_cache ) ) {
            $version_cache = [];
        }

        foreach ( $addon_infos as &$addon ) {
            $addon['description'] = $descriptions[ $addon['slug'] ] ?? '';
            if ( AddonStatusEnum::COMING_SOON === $addon['releaseStatus'] ) {
                continue;
            }
            $plugin_file             = $addon['slug'] . '/' . $addon['slug'] . '.php';
            $addon['newVersion']     = $update_cache->response[ $plugin_file ]->new_version ?? null;
            $addon['currentVersion'] = $update_cache->checked[ $plugin_file ] ?? null;

            if ( null !== $addon['currentVersion'] ) {
                $version_cache[ $addon['slug'] ] = $addon['currentVersion'];
            } elseif ( isset( $version_cache[ $addon['slug'] ] ) ) {
                $addon['currentVersion'] = $version_cache[ $addon['slug'] ];
            }
        }
        unset( $addon );

        // Fetch versions for any addon still missing currentVersion.
        foreach ( $addon_infos as &$addon ) {
            if ( AddonStatusEnum::COMING_SOON === $addon['releaseStatus'] ) {
                continue;
            }
            if ( null !== $addon['currentVersion'] ) {
                continue;
            }

            $version = isset( $addon['eddItemId'] )
                ? $this->fetch_edd_version( $addon['eddItemId'] )
                : $this->fetch_wp_version( $addon['slug'] );

            if ( null !== $version ) {
                $addon['currentVersion']         = $version;
                $version_cache[ $addon['slug'] ] = $version;
            }
        }
        unset( $addon );

        set_site_transient( self::ADDON_VERSIONS_TRANSIENT, $version_cache, self::ADDON_VERSIONS_TTL );

        $installed_plugins = [];
        if ( function_exists( 'get_plugins' ) ) {
            $installed_plugins = get_plugins();
        }
        $addon_infos = array_map(
            function( $addon_info ) use ( $installed_plugins ) {
                $addon_info['link']          = $addon_info['link'] ?? null;
                $addon_info['category']      = AddonData::DIRECTORY[ $addon_info['slug'] ]['category'] ?? null;
                $addon_info['installStatus'] = AddonStatusEnum::NOT_INSTALLED;

                $plugin_name = $addon_info['slug'] . '/' . $addon_info['slug'] . '.php';
                if ( array_key_exists( $plugin_name, $installed_plugins ) ) {
                    $addon_info['installStatus'] = AddonStatusEnum::INSTALLED;
                }

                return $addon_info;
            },
            $addon_infos
        );

        $addon_infos       = apply_filters( 'bookster_addon_infos', $addon_infos );
        $this->addon_infos = $addon_infos;
        return $this->addon_infos;
    }

    /**
     * Slugs of the loaded add-ons, as each add-on reports itself through `bookster_addon_infos`.
     * Starts from the slugs alone, unlike get_addon_infos(), which looks up versions over HTTP.
     *
     * @return string[]
     */
    public function get_active_addon_slugs() {
        return array_column( $this->get_active_addon_infos(), 'slug' );
    }

    /**
     * Active add-ons the mobile app may use: those built for this core's API generation. One behind keeps
     * running on the site; the app treats it as inactive.
     *
     * @return string[]
     */
    public function get_app_addon_slugs() {
        $current = array_filter(
            $this->get_active_addon_infos(),
            static fn( $addon ) => AddonGate::gen_of( $addon ) >= AddonGate::API_GEN
        );
        return array_column( $current, 'slug' );
    }

    private function get_active_addon_infos(): array {
        $addon_infos = array_map(
            static fn( $addon ) => [
                'slug'          => $addon['slug'],
                'installStatus' => AddonStatusEnum::NOT_INSTALLED,
            ],
            AddonData::SUPPORTED_ADDONS
        );
        $addon_infos = apply_filters( 'bookster_addon_infos', $addon_infos );

        return array_values(
            array_filter( $addon_infos, static fn( $addon ) => AddonStatusEnum::ACTIVATED === ( $addon['installStatus'] ?? null ) && self::is_addon_licensed( $addon['slug'] ) )
        );
    }

    /**
     * Active add-ons built before 3.3, whose scripts need handles core no longer registers
     * (EnqueueLogic::without_broken_deps() drops them).
     *
     * @return string[] Plugin names with their versions.
     */
    public function get_legacy_addon_names(): array {
        if ( ! function_exists( 'get_plugin_data' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $names = [];
        foreach ( AddonData::SUPPORTED_ADDONS as $addon ) {
            $plugin_file = $addon['slug'] . '/' . $addon['slug'] . '.php';
            if ( ! is_plugin_active( $plugin_file ) ) {
                continue;
            }
            $data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_file, false, false );
            if ( version_compare( $data['Version'] ?? '0', '3.3', '<' ) ) {
                $names[] = $data['Name'] . ' ' . $data['Version'];
            }
        }
        return $names;
    }

    /**
     * @param  string $slug
     * @return bool
     */
    private static function is_addon_licensed( $slug ) {
        $edd_item_id = LicenseHelper::get_edd_item_id_from_slug( $slug );
        return null === $edd_item_id || LicenseHelper::is_license_valid( $edd_item_id );
    }

    /**
     * The Addons page's per-card data: category, control and page text, plus setup state from each
     * running addon. Kept off `booksterAddons`, which public pages print too.
     *
     * @return array{addons: array<string, array>, proPage: array, proAdds: array[], hints: array<string, array>}
     */
    public function get_directory() {
        $pages = AddonData::pages();

        $addons = [];
        foreach ( AddonData::DIRECTORY as $slug => $card ) {
            $addons[ $slug ] = array_merge(
                $card,
                [
                    'enabled'    => null,
                    'setupState' => null,
                    'usage'      => null,
                    'page'       => $pages[ $slug ],
                ]
            );
        }

        /**
         * A running add-on reports on its own card: `enabled` (bool, for a `switch` control), `setupState`
         * ('ready' | 'needs_setup' | 'error') and `usage` ({count: int, text: string}, what it holds in its
         * own words, such as "3 coupons" or "No coupon yet").
         *
         * @param array<string, array> $addons Cards by add-on slug.
         */
        $addons = apply_filters( 'bookster_addon_directory', $addons );

        foreach ( $addons as $slug => $card ) {
            if ( 'per_service' !== ( $card['control'] ?? null ) || null !== ( $card['usage'] ?? null ) ) {
                continue;
            }
            // A failed count leaves plain Active rather than failing the whole Addons page.
            try {
                $addons[ $slug ]['usage'] = $this->get_service_usage( $slug );
            } catch ( \Throwable $ex ) {
                Logger::log_throwable( $ex );
            }
        }

        return [
            'addons'  => $addons,
            'proPage' => $pages[ AddonData::PRO['slug'] ],
            'proAdds' => AddonData::pro_adds(),
            'hints'   => AddonData::hints(),
        ];
    }

    /**
     * Turns a `switch` addon on or off from its Addons page. The running addon writes the flag its own settings
     * page writes, through `bookster_addon_switch_<slug>`; a gateway can't turn off the last way to pay.
     *
     * @param  string $slug
     * @param  bool   $enabled
     * @return array The addon's card, read again.
     * @throws InvalidArgumentException When the addon can't switch, isn't set up, or is the last way to pay.
     */
    public function set_enabled( $slug, $enabled ) {
        $card = $this->get_directory()['addons'][ $slug ] ?? null;
        if ( null === $card || 'switch' !== $card['control'] ) {
            throw new InvalidArgumentException( esc_html__( 'This addon has no on/off switch.', 'bookster' ) );
        }
        // An addon older than its card's switch doesn't report `enabled`, and has no handler either.
        if ( null === $card['enabled'] ) {
            throw new InvalidArgumentException( esc_html__( 'Update this addon to turn it on or off here.', 'bookster' ) );
        }
        if ( $enabled && 'needs_setup' === $card['setupState'] ) {
            throw new InvalidArgumentException( esc_html__( 'Connect the addon’s account first.', 'bookster' ) );
        }

        $switch = function () use ( $slug, $enabled ) {
            /**
             * Writes the addon's own on/off flag. Return true once written.
             *
             * @param bool|null $handled
             * @param bool      $enabled
             */
            if ( true !== apply_filters( 'bookster_addon_switch_' . $slug, null, $enabled ) ) {
                throw new InvalidArgumentException( esc_html__( 'Update this addon to turn it on or off here.', 'bookster' ) );
            }
        };
        if ( in_array( $slug, self::GATEWAY_ADDONS, true ) ) {
            PaymentService::get_instance()->save_keeping_a_way_to_pay( $switch );
        } else {
            $switch();
        }

        return $this->get_directory()['addons'][ $slug ];
    }

    /**
     * How many active services use a per-service add-on, for its card. Null when the add-on declares no list:
     * it isn't running, or is too old to.
     *
     * @param  string $slug
     * @return array{count: int, text: string}|null
     */
    private function get_service_usage( $slug ) {
        // Asked first so an add-on that isn't running costs no query.
        if ( ! apply_filters( 'bookster_addon_used_by_' . $slug, [] ) ) {
            return null;
        }
        $lists = $this->get_used_by( $slug )['lists'];
        if ( ! $lists ) {
            return null;
        }
        // An add-on's lists don't overlap (Recurring: Repeat booking for slot services, Stays for day ones).
        $count = array_sum( array_column( $lists, 'count' ) );
        return [
            'count' => $count,
            /* translators: %d: number of services */
            'text'  => $count ? sprintf( _n( 'Used by %d service', 'Used by %d services', $count, 'bookster' ), $count ) : __( 'No service uses it yet', 'bookster' ),
        ];
    }

    /**
     * Active services that use a per-service add-on, from the lists the add-on declares.
     *
     * @param  string $slug Add-on slug.
     * @return array{total: int, lists: array<int, array{label: string, count: int, services: array<int, array{id: int, name: string}>}>}
     */
    public function get_used_by( $slug ) {
        /**
         * One list per way the add-on is used. `uses( $setting, $service )` gets the decoded service
         * meta under `metaKey` and the service row (`service_id`, `name`, `booking_unit`).
         *
         * @param array<int, array{label: string, metaKey: string, uses: callable}> $lists
         */
        $lists = apply_filters( 'bookster_addon_used_by_' . $slug, [] );

        global $wpdb;
        $services = ServiceModel::get_tablename();
        $metas    = ServiceMetaModel::get_tablename();
        $total    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$services} WHERE activated = 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

        $rows_by_key = [];
        $out         = [];
        foreach ( $lists as $list ) {
            if ( empty( $list['metaKey'] ) || ! is_callable( $list['uses'] ?? null ) ) {
                continue;
            }
            $key = (string) $list['metaKey'];
            if ( ! isset( $rows_by_key[ $key ] ) ) {
                $rows_by_key[ $key ] = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                    $wpdb->prepare(
                        "SELECT s.service_id, s.name, s.booking_unit, m.meta_value FROM {$metas} m JOIN {$services} s ON s.service_id = m.service_id WHERE m.meta_key = %s AND s.activated = 1 ORDER BY s.position, s.service_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                        $key
                    ),
                    ARRAY_A
                );
            }
            $using = array_values(
                array_filter(
                    $rows_by_key[ $key ],
                    static fn( $row ) => (bool) call_user_func( $list['uses'], json_decode( (string) $row['meta_value'], true ), $row )
                )
            );
            $out[] = [
                'label'    => (string) $list['label'],
                'count'    => count( $using ),
                'services' => array_map(
                    static fn( $row ) => [
                        'id'   => (int) $row['service_id'],
                        'name' => (string) $row['name'],
                    ],
                    array_slice( $using, 0, 3 )
                ),
            ];
        }//end foreach

        return [
            'total' => $total,
            'lists' => $out,
        ];
    }

    public function get_bookster_pro_info() {
        $info = [
            'installStatus'  => AddonStatusEnum::NOT_INSTALLED,
            'currentVersion' => null,
            'newVersion'     => null,
        ];

        $plugin_file       = 'bookster-pro/bookster-pro.php';
        $installed_plugins = [];
        if ( function_exists( 'get_plugins' ) ) {
            $installed_plugins = get_plugins();
        }
        if ( array_key_exists( $plugin_file, $installed_plugins ) ) {
            $info['installStatus'] = AddonStatusEnum::INSTALLED;
        }

        $is_pro_activated = \Bookster\Initialize::get_instance()->is_pro_activated;
        if ( $is_pro_activated ) {
            $info['installStatus']  = AddonStatusEnum::ACTIVATED;
            $info['currentVersion'] = BOOKSTER_VERSION;
        }

        $update_cache       = get_site_transient( 'update_plugins' );
        $info['newVersion'] = $update_cache->response[ $plugin_file ]->new_version ?? null;
        $info['eddItemId']  = LicenseHelper::PRO_CORE_ITEM_ID;

        return array_merge(
            AddonData::PRO,
            [ 'description' => AddonData::descriptions()[ AddonData::PRO['slug'] ] ],
            $info
        );
    }
}
