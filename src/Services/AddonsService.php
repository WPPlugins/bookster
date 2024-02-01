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
        $addons_infos = apply_filters( 'bookster_addons_infos', $addons_infos );

        if ( is_admin() ) {
            $all_plugins = \get_plugins();

            $addons_infos = array_map(
                function( $addons_info ) use ( $all_plugins ) {

                    if ( AddonStatusEnum::NOT_INSTALLED === $addons_info['status'] ) {
                        $addon_id    = $addons_info['id'];
                        $plugin_name = $addon_id . '/' . $addon_id . '.php';

                        if ( is_plugin_active( $plugin_name ) ) {
                            $addons_info['status'] = AddonStatusEnum::ACTIVATED;
                        } elseif ( array_key_exists( $plugin_name, $all_plugins ) ) {
                            $addons_info['status'] = AddonStatusEnum::INSTALLED;
                        }
                    }

                    return $addons_info;
                },
                $addons_infos
            );
        }//end if

        $this->addons_infos = $addons_infos;
        return $this->addons_infos;
    }
}
