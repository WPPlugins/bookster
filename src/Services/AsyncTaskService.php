<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Utils\RandomUtils;
use Bookster\Features\Enums\CronEnum;

/**
 * Central coordinator for all async task handlers.
 * Manages shutdown hooks and provides cross-handler queue visibility.
 *
 * @method static AsyncTaskService get_instance()
 */
class AsyncTaskService extends BaseService {
    use SingletonTrait;

    /**
     * The queue registered in the current request.
     *
     * @var array<string, array<string, array>>
     *   task_name => [ queue_item_id => args ]
     */
    protected array $dispatch_queue = [];

    /** @var string unique id for all queue in the current request */
    protected $queue_id;

    // Dispatch Region

    public function register_dispatch_queue_item( string $task_name, array $args ) {
        $queue_item_id = RandomUtils::gen_unique_id();

        if ( ! isset( $this->dispatch_queue[ $task_name ] ) ) {
            $this->dispatch_queue[ $task_name ] = [];
        }
        $this->dispatch_queue[ $task_name ][ $queue_item_id ] = $args;
    }

    /**
     * Items queued so far in this request, per task, for discard_since().
     *
     * @return array<string, int>
     */
    public function mark(): array {
        return array_map( 'count', $this->dispatch_queue );
    }

    /**
     * Drops the items queued since $mark: their write was rolled back, so their records are gone.
     *
     * @param array<string, int> $mark From mark().
     */
    public function discard_since( array $mark ) {
        foreach ( array_keys( $this->dispatch_queue ) as $task_name ) {
            $kept = array_slice( $this->dispatch_queue[ $task_name ], 0, $mark[ $task_name ] ?? 0, true );
            if ( empty( $kept ) ) {
                unset( $this->dispatch_queue[ $task_name ] );
            } else {
                $this->dispatch_queue[ $task_name ] = $kept;
            }
        }
    }

    public function dispatch_async_request( string $task_name ) {
        $this->schedule_healthcheck_event( $task_name, time() + 15 );

        $url = admin_url( 'admin-ajax.php' );
        $url = add_query_arg(
            [
                'action' => $task_name,
                'nonce'  => wp_create_nonce( $task_name ),
            ],
            $url
        );

        $async_request = apply_filters(
            'bookster_async_request',
            [
                'url'  => $url,
                'args' => [
                    'timeout'   => 0.01,
                    'blocking'  => false,
                    'cookies'   => $_COOKIE,
                    'sslverify' => apply_filters(
                        'https_local_ssl_verify',
                        false
                    ),
                ],
            ]
        );

        wp_remote_post(
            $async_request['url'],
            $async_request['args'],
        );
    }

    public function dispatch_awaiting_schedule( string $task_name ) {
        $this->schedule_healthcheck_event( $task_name, time() + MINUTE_IN_SECONDS * 1 );
    }

    public function schedule_healthcheck_event( string $task_name, int $timestamp ) {
        $hook = $task_name . '_process_healthcheck';
        $next = wp_next_scheduled( $hook );

        if ( ! $next ) {
            wp_schedule_event( $timestamp, CronEnum::EVERY_5_MINS, $hook );
        } else {
            wp_clear_scheduled_hook( $hook );
            wp_schedule_event( $timestamp, CronEnum::EVERY_5_MINS, $hook );
        }
    }

    public function clear_healthcheck_event( string $task_name ) {
        $hook = $task_name . '_process_healthcheck';

        // Re-read cron from DB to avoid race condition with other concurrent async requests
        // that may have scheduled new cron events after this process started.
        wp_cache_delete( 'alloptions', 'options' );
        wp_cache_delete( 'cron', 'options' );

        wp_clear_scheduled_hook( $hook );
    }

    // Queue Region

    public function add_queue( string $task_name, string $queue_id, array $queue_items, array $await_for_option_names = [] ) {
        update_option(
            $this->get_queue_option_name( $task_name, $queue_id ),
            [
                'task_name'              => $task_name,
                'queue_id'               => $queue_id,
                'queue_items'            => $queue_items,
                'trigger_at'             => time(),
                'await_for_option_names' => $await_for_option_names,
            ],
            false
        );
    }

    public function update_queue( string $task_name, string $queue_id, array $queue_items ) {
        $option_value                = get_option( $this->get_queue_option_name( $task_name, $queue_id ) );
        $option_value['queue_items'] = $queue_items;

        update_option(
            $this->get_queue_option_name( $task_name, $queue_id ),
            $option_value,
            false
        );
    }

    public function delete_queue( string $task_name, string $queue_id ) {
        delete_option( $this->get_queue_option_name( $task_name, $queue_id ) );
    }

    public function count_task_queue( string $task_name ) {
        global $wpdb;
        $option_name_pattern = $this->get_queue_option_name( $task_name, '%' );
        $count_str           = $wpdb->get_var( // @codingStandardsIgnoreLine
            $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $option_name_pattern )
        );

        return intval( $count_str );
    }

    public function get_queues( string $task_name, int $limit = 10 ) {
        global $wpdb;
        $option_name_pattern = $this->get_queue_option_name( $task_name, '%' );
        $rows                 = $wpdb->get_results( // @codingStandardsIgnoreLine
            $wpdb->prepare( "SELECT * FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id ASC LIMIT %d", $option_name_pattern, $limit ),
            ARRAY_A
        );
        if ( empty( $rows ) ) {
            return [];
        }
        return array_map(
            function ( $row ) {
                $option_value = maybe_unserialize( $row['option_value'] );
                return $option_value;
            },
            $rows
        );
    }

    public function get_queue_option_name( string $task_name, string $queue_id ) {
        return 'bookster_task_v3_' . $task_name . '_queue_' . $queue_id;
    }

    public function get_current_request_dispatch_queue() {
        return $this->dispatch_queue;
    }

    public function get_current_request_queue_id() {
        if ( empty( $this->queue_id ) ) {
            $this->queue_id = RandomUtils::gen_unique_id();
        }
        return $this->queue_id;
    }
}
