<?php
namespace Bookster\Features\Addons;

use Bookster\Features\Constants\AddonData;
use Bookster\Features\License\LicenseHelper;

/**
 * Which add-ons may run here, and which the mobile app may use. Rules: tools/docs/reference/api-generation.md.
 */
class AddonGate {

    /**
     * API generation: inside one, the routes the mobile app reads only gain fields. A removed field or
     * changed type starts the next one, as the app's route guard enforces.
     */
    const API_GEN = 2;

    /** The oldest generation whose routes this core still serves, for apps not yet updated. */
    const API_GEN_OLDEST = 1;

    /** First version of each generation after 1, for add-ons that don't report one. */
    const GEN_STARTS = [
        2 => '3.5',
        3 => '4.0',
    ];

    /**
     * The lowest add-on version this core runs. Raised in the same change that breaks a hook, filter or
     * script handle add-ons use; add-ons released before 3.5 don't ask.
     */
    const MIN_ADDON_VERSION = '3.4';

    /** @var array<string, string> Refused add-ons this request: slug => version. */
    private static $refused = [];

    /** @var array<string, int> The API generation each add-on that asked is built for. */
    private static $gens = [];

    /**
     * Asked by each add-on before it starts. A refused one is listed for the admin notice.
     *
     * @param string $slug    Add-on slug, e.g. bookster-location.
     * @param string $version The add-on's own version.
     * @param int    $api_gen The API generation the add-on is built for.
     */
    public static function allows( string $slug, string $version, int $api_gen = 1 ): bool {
        self::$gens[ $slug ] = $api_gen;
        if ( self::compare( $version, self::MIN_ADDON_VERSION ) >= 0 ) {
            return true;
        }
        self::$refused[ $slug ] = $version;
        return false;
    }

    /** @return array<string, string> slug => version */
    public static function refused(): array {
        return self::$refused;
    }

    /**
     * Add-ons that turn themselves off here: refused ones, and those of a later major than core's, which
     * need a core of their own major. The admin notice they print is hidden on Bookster's pages.
     *
     * @param array<string, string> $versions Slug => version of each active add-on.
     * @param string                $core     Core version.
     * @return array<string, string> slug => version
     */
    public static function stopped( array $versions, string $core ): array {
        $stopped = self::$refused;
        foreach ( $versions as $slug => $version ) {
            if ( (int) self::numeric( $version ) > (int) self::numeric( $core ) ) {
                $stopped[ $slug ] = $version;
            }
        }
        return $stopped;
    }

    /** @return array<string, string> slug => version of each active add-on, from its plugin header */
    public static function active_versions(): array {
        if ( ! function_exists( 'get_plugin_data' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $versions = [];
        foreach ( AddonData::SUPPORTED_ADDONS as $addon ) {
            $plugin_file = self::active_file( $addon['slug'] );
            if ( null !== $plugin_file ) {
                $data                       = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_file, false, false );
                $versions[ $addon['slug'] ] = (string) ( $data['Version'] ?? '0' );
            }
        }
        return $versions;
    }

    /**
     * @param array<string, string> $versions Slug => version.
     * @return string[] Plugin names with their versions.
     */
    public static function names( array $versions ): array {
        if ( empty( $versions ) ) {
            return [];
        }
        if ( ! function_exists( 'get_plugin_data' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $names = [];
        foreach ( $versions as $slug => $version ) {
            $plugin_file = self::active_file( $slug );
            $data        = null === $plugin_file ? [] : get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_file, false, false );
            $names[]     = ( empty( $data['Name'] ) ? $slug : $data['Name'] ) . ' ' . $version;
        }
        return $names;
    }

    /** @internal Tests only. */
    public static function reset(): void {
        self::$refused = [];
        self::$gens    = [];
    }

    /**
     * The generation an add-on is built for: the one it gave allows(), else the one its version falls in
     * (add-ons released before 3.5 don't ask).
     *
     * @param array $addon_info A `bookster_addon_infos` entry.
     */
    public static function gen_of( array $addon_info ): int {
        if ( isset( self::$gens[ $addon_info['slug'] ?? '' ] ) ) {
            return self::$gens[ $addon_info['slug'] ];
        }
        $version = (string) ( $addon_info['currentVersion'] ?? '' );
        $gen     = 1;
        foreach ( self::GEN_STARTS as $start_gen => $start_version ) {
            if ( null !== self::numeric( $version ) && self::compare( $version, $start_version ) >= 0 ) {
                $gen = $start_gen;
            }
        }
        return $gen;
    }

    /**
     * The add-on minimum a newer core states in its upgrade notice, as "Bookster addons need 3.6".
     *
     * @param mixed $upgrade_notice The update response's `upgrade_notice`.
     */
    public static function minimum_from_notice( $upgrade_notice ): ?string {
        if ( ! is_string( $upgrade_notice ) ) {
            return null;
        }
        return preg_match( '/Bookster addons need (\d+\.\d+(?:\.\d+)?)/i', $upgrade_notice, $match ) ? $match[1] : null;
    }

    /**
     * Whether the store would send this add-on an update: an active license of its own or All Access.
     *
     * @param string $slug Add-on slug.
     */
    public static function can_update( string $slug ): bool {
        $edd_item_id = LicenseHelper::get_edd_item_id_from_slug( $slug );
        if ( null === $edd_item_id ) {
            return true;
        }
        $all_access = LicenseHelper::get_all_access_license();
        $own        = LicenseHelper::get_addon_license( $edd_item_id );
        return 'active' === ( $all_access['status'] ?? null ) || 'active' === ( $own['status'] ?? null );
    }

    /**
     * Whether an add-on of this version asks allows(): those released before 3.5 don't, so a higher
     * minimum never stops them.
     *
     * @param string $version The add-on's version.
     */
    public static function asks_gate( string $version ): bool {
        return self::compare( $version, self::GEN_STARTS[2] ) >= 0;
    }

    /**
     * The active plugin file of an add-on, in any folder: a zip upload can unpack to `bookster-group-1/`.
     *
     * @param string $slug Add-on slug.
     */
    public static function active_file( string $slug ): ?string {
        foreach ( (array) get_option( 'active_plugins', [] ) as $plugin ) {
            if ( basename( (string) $plugin ) === "{$slug}.php" ) {
                return (string) $plugin;
            }
        }
        return null;
    }

    /**
     * Compares the numeric part only: `3.5.0-dev4` counts as 3.5.0.
     *
     * @param string $a Version.
     * @param string $b Version.
     */
    public static function compare( string $a, string $b ): int {
        return version_compare( self::numeric( $a ) ?? '0', self::numeric( $b ) ?? '0' );
    }

    private static function numeric( string $version ): ?string {
        return preg_match( '/^\s*v?(\d+(?:\.\d+)*)/', $version, $match ) ? $match[1] : null;
    }
}
