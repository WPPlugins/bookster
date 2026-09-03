<?php
namespace Bookster\Engine\Tasks;

use Bookster\Features\Tasks\BaseTask;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Tasks\Dispatcher\AsyncDispatcher;
use Bookster\Features\Constants\AddonData;
use Bookster\Features\Enums\AddonStatusEnum;
use Bookster\Features\License\LicenseHelper;
use Bookster\Services\AddonsService;

/**
 * When any Bookster plugin updates to >= SYNC_VERSION, auto-update all others.
 *
 * @method static UpdateLatestAddonsTask get_instance()
 */
class UpdateLatestAddonsTask extends BaseTask {
    use SingletonTrait;

    protected $task_name = 'bookster_task_update_latest_addons';

    /** All plugins must stay in sync from this version onward */
    const SYNC_VERSION = '3.3';

    /** @var AddonsService */
    private $addons_service;

    protected function __construct() {
        parent::init_hooks();
        $this->addons_service = AddonsService::get_instance();
        add_action( 'upgrader_process_complete', [ $this, 'on_plugin_upgraded' ], 10, 2 );
    }

    /**
     * Fired after WordPress upgrades one or more plugins.
     * If any Bookster plugin reaches SYNC_VERSION, queue updates for all others.
     *
     * @param \WP_Upgrader $upgrader
     * @param array        $hook_extra
     */
    public function on_plugin_upgraded( $upgrader, $hook_extra ) {
        if ( ( $hook_extra['action'] ?? '' ) !== 'update' || ( $hook_extra['type'] ?? '' ) !== 'plugin' ) {
            return;
        }

        $updated_files  = $hook_extra['plugins'] ?? [];
        $bookster_slugs = array_column( $this->get_all_bookster_plugins(), 'slug' );

        $should_sync = false;
        foreach ( $updated_files as $plugin_file ) {
            $slug = explode( '/', $plugin_file )[0];
            if ( ! in_array( $slug, $bookster_slugs, true ) ) {
                continue;
            }

            if ( ! function_exists( 'get_plugin_data' ) ) {
                require_once ABSPATH . 'wp-admin/includes/plugin.php';
            }
            $plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_file, false, false );
            $new_version = $plugin_data['Version'] ?? '0.0.0';

            if ( version_compare( $new_version, self::SYNC_VERSION, '>=' ) ) {
                $should_sync = true;
                break;
            }
        }

        if ( ! $should_sync ) {
            return;
        }

        $this->dispatch_pending_updates( $updated_files );
    }

    /**
     * Queue an update for every installed Bookster plugin that has a pending update,
     * skipping the plugins that were just updated in this same request.
     *
     * @param array $just_updated_files Plugin files already updated this request.
     */
    private function dispatch_pending_updates( array $just_updated_files ) {
        if ( ! function_exists( 'wp_update_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/update.php';
        }

        delete_site_transient( 'update_plugins' );
        wp_update_plugins();

        $update_cache = get_site_transient( 'update_plugins' );

        foreach ( $this->get_all_bookster_plugins() as $plugin ) {
            $plugin_file = $plugin['slug'] . '/' . $plugin['slug'] . '.php';

            if ( in_array( $plugin_file, $just_updated_files, true ) ) {
                continue;
            }

            if ( isset( $update_cache->response[ $plugin_file ] ) ) {
                $this->dispatch(
                    [
                        'slug'        => $plugin['slug'],
                        'edd_item_id' => $plugin['edd_item_id'],
                    ]
                );
            }
        }
    }

    public function task_callback( $args ) {
        $slug        = $args['slug'] ?? null;
        $edd_item_id = $args['edd_item_id'] ?? null;

        if ( empty( $slug ) ) {
            return;
        }

        if ( isset( $edd_item_id ) ) {
            $this->addons_service->process_edd_plugin_updater( $slug, $edd_item_id );
        } else {
            $this->addons_service->process_plugin_updater( $slug );
        }
    }

    protected function create_dispatcher() {
        // 60s time limit per item — plugin downloads can be slow
        return new AsyncDispatcher( $this->task_name, 60 );
    }

    /**
     * All 13 addons + bookster core + bookster-pro, with their EDD item IDs.
     *
     * @return array<array{slug: string, edd_item_id: int|null}>
     */
    private function get_all_bookster_plugins(): array {
        $plugins = [
            [
                'slug'        => 'bookster',
                'edd_item_id' => null,
            ],
            [
                'slug'        => 'bookster-pro',
                'edd_item_id' => LicenseHelper::PRO_CORE_ITEM_ID,
            ],
        ];

        foreach ( AddonData::SUPPORTED_ADDONS as $addon ) {
            if ( AddonStatusEnum::COMING_SOON === $addon['releaseStatus'] ) {
                continue;
            }
            $plugins[] = [
                'slug'        => $addon['slug'],
                'edd_item_id' => $addon['eddItemId'] ?? null,
            ];
        }

        return $plugins;
    }
}
