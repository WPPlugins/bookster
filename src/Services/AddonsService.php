<?php
namespace Bookster\Services;

use Bookster\Features\Constants\AddonData;
use Bookster\Services\SettingsService;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Enums\AddonStatusEnum;

/**
 * Addons Service
 *
 * @method static AddonsService get_instance()
 */
class AddonsService extends BaseService {
    use SingletonTrait;

    /** @var SettingsService */
    private $settings_service;

    private $addons_infos = null;

    protected function __construct() {
        $this->settings_service = SettingsService::get_instance();
    }

    public function get_addons_infos() {
        if ( null !== $this->addons_infos ) {
            return $this->addons_infos;
        }

        $addons_infos = AddonData::SUPPORTED_ADDONS;

        $installed_plugins = [];
        if ( function_exists( 'get_plugins' ) ) {
            $installed_plugins = get_plugins();
        }

        $activated_addons = [];
        $activated_addons = apply_filters( 'bookster_activated_addons', $activated_addons );

        $addons_infos = array_map(
            function( $addons_info ) use ( $activated_addons, $installed_plugins ) {

                if ( AddonStatusEnum::NOT_INSTALLED === $addons_info['status'] ) {
                    $addon_id    = $addons_info['id'];
                    $plugin_name = $addon_id . '/' . $addon_id . '.php';

                    if ( in_array( $addon_id, $activated_addons, true ) ) {
                        $addons_info['status'] = AddonStatusEnum::ACTIVATED;
                    } elseif ( array_key_exists( $plugin_name, $installed_plugins ) ) {
                        $addons_info['status'] = AddonStatusEnum::INSTALLED;
                    }
                }

                return $addons_info;
            },
            $addons_infos
        );

        $this->addons_infos = $addons_infos;
        return $this->addons_infos;
    }
}
