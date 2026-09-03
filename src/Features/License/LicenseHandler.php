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

        if ( isset( $this->edd_item_id ) ) {
            add_action( 'init', [ $this, 'init_plugin_updater' ] );
        }
    }

    /**
     * Initialize the updater. Hooked into `init` to work with the
     * wp_version_check cron job, which allows auto-updates.
     */
    public function init_plugin_updater() {
        $license_key = get_option( LicenseHelper::LICENSE_KEY_OPTION_NAME, '' );

        if ( empty( $license_key ) ) {
            $license_key = LicenseHelper::get_raw_addon_license_key( $this->edd_item_id );
        }

        if ( empty( $license_key ) ) {
            return;
        }

        $doing_cron = defined( 'DOING_CRON' ) && DOING_CRON;
        if ( ! current_user_can( 'manage_options' ) && ! $doing_cron ) {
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



    public function is_license_valid() {
        if ( ! isset( $this->edd_item_id ) ) {
            return true;
        }
        return LicenseHelper::is_license_valid( $this->edd_item_id );
    }
}
