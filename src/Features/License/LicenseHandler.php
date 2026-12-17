<?php

namespace Bookster\Features\License;

use Bookster\Features\Constants\AddonData;
use Bookster\Features\License\LicenseHelper;

/**
 * LicenseHandler
 *
 * @package Bookster\License
 */
class LicenseHandler {

    /**
     * @var string
     */
    protected $slug;

    /**
     * @var int
     */
    protected $edd_item_id;

    /**
     * @var string
     */
    protected $plugin_file;

    /**
     * @var string
     */
    protected $version;

    /** @var array<string, true> Slugs that built a handler this request. */
    private static $registered = [];

    public function __construct( $slug, $plugin_file, $current_version ) {
        $this->slug = $slug;

        $supported_addon = current(
            array_filter(
                AddonData::SUPPORTED_ADDONS,
                fn( $addon ) => $this->slug === $addon['slug']
            )
        );

        $this->plugin_file = $plugin_file;
        $this->version     = $current_version;
        $this->edd_item_id = $supported_addon['eddItemId'] ?? null;
        if ( $this->slug === 'bookster-pro' ) {
            $this->edd_item_id = LicenseHelper::PRO_CORE_ITEM_ID;
        }
        self::$registered[ $this->slug ] = true;

        if ( isset( $this->edd_item_id ) ) {
            if ( did_action( 'init' ) ) {
                $this->init_plugin_updater();
            } else {
                add_action( 'init', [ $this, 'init_plugin_updater' ] );
            }
        }
    }

    /**
     * Initialize the updater. Hooked into `init` to work with the
     * wp_version_check cron job, which allows auto-updates.
     */
    public function init_plugin_updater() {
        $license_key = self::update_key( $this->edd_item_id );

        if ( empty( $license_key ) ) {
            return;
        }

        if ( ! self::can_offer_updates() ) {
            return;
        }

        new EDD_SL_Plugin_Updater(
            LicenseHelper::STORE_URL,
            $this->plugin_file,
            [
                'version' => $this->version,
                'license' => $license_key,
                'item_id' => $this->edd_item_id,
                'author'  => 'Bookster',
                'beta'    => false,
            ]
        );
    }



    /**
     * The key update checks send: the product's own valid key first, as installs do, so an All
     * Access key the store no longer honours doesn't block updates a valid single key would get.
     *
     * @param int|null $edd_item_id
     */
    public static function update_key( $edd_item_id ): ?string {
        $key = LicenseHelper::get_usable_addon_license_key( $edd_item_id );
        if ( empty( $key ) ) {
            $key = get_option( LicenseHelper::LICENSE_KEY_OPTION_NAME, '' );
        }
        if ( empty( $key ) ) {
            $key = LicenseHelper::get_raw_addon_license_key( $edd_item_id );
        }
        return empty( $key ) ? null : (string) $key;
    }

    public function is_license_valid() {
        if ( ! isset( $this->edd_item_id ) ) {
            return true;
        }
        return LicenseHelper::is_license_valid( $this->edd_item_id );
    }

    /** Update offers are built for admins and cron only, as WordPress checks updates there. */
    private static function can_offer_updates(): bool {
        return current_user_can( 'manage_options' ) || ( defined( 'DOING_CRON' ) && DOING_CRON );
    }

    /**
     * Update offers for active premium add-ons that never built their own handler: an add-on outside
     * the core version range returns before its Initialize, so without this it could never update
     * into range.
     */
    public static function register_missing_updaters(): void {
        if ( ! self::can_offer_updates() ) {
            return;
        }
        $active = (array) get_option( 'active_plugins', [] );
        foreach ( AddonData::SUPPORTED_ADDONS as $addon ) {
            $slug = $addon['slug'];
            if ( empty( $addon['eddItemId'] ) || isset( self::$registered[ $slug ] ) ) {
                continue;
            }
            // Any folder: a zip upload can unpack to `bookster-group-1/`.
            $file = current( array_filter( $active, fn( $plugin ) => basename( (string) $plugin ) === "{$slug}.php" ) );
            if ( ! $file ) {
                continue;
            }
            if ( ! function_exists( 'get_plugin_data' ) ) {
                require_once ABSPATH . 'wp-admin/includes/plugin.php';
            }
            $path = WP_PLUGIN_DIR . '/' . $file;
            new self( $slug, $path, (string) ( get_plugin_data( $path, false, false )['Version'] ?? '' ) );
        }
    }
}
