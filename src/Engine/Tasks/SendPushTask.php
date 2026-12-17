<?php
namespace Bookster\Engine\Tasks;

use Bookster\Features\Enums\CronEnum;
use Bookster\Features\Errors\RelayException;
use Bookster\Features\Logger;
use Bookster\Features\Tasks\BaseTask;
use Bookster\Features\Tasks\Dispatcher\AsyncDispatcher;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\PushService;
use Bookster\Services\RelayService;

/**
 * Sends one batch of pushes to the relay, out of the request that created the notifications.
 * A failed send is logged and dropped: the in-app list still has the notification.
 * Also runs the cron that sends the pushes held through quiet hours: scheduled when a push is held, which needs
 * a site connected to the relay, and cleared once nothing is held or the site is no longer connected.
 *
 * @method static SendPushTask get_instance()
 */
class SendPushTask extends BaseTask {
    use SingletonTrait;

    public const TASK_NAME = 'bookster_task_send_push';

    // IntervalDispatcher's hook name, kept so events scheduled by older versions still run.
    public const RELEASE_HELD_HOOK = 'bookster_task_release_held_push_callback';

    /** @var RelayService */
    private $relay_service;

    protected function __construct() {
        $this->task_name     = static::TASK_NAME;
        $this->relay_service = RelayService::get_instance();

        parent::init_hooks();
        add_action( self::RELEASE_HELD_HOOK, [ $this, 'release_held' ] );
        // A disconnected site's release stopped with pushes still held; connecting again resumes it.
        add_action( 'add_option_' . RelayService::RELAY_ACCOUNT_OPTION, [ $this, 'resume_release' ] );
        add_action( 'update_option_' . RelayService::RELAY_ACCOUNT_OPTION, [ $this, 'resume_release' ] );
    }

    public function schedule_release() {
        if ( ! wp_next_scheduled( self::RELEASE_HELD_HOOK ) ) {
            wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, CronEnum::EVERY_5_MINS, self::RELEASE_HELD_HOOK );
        }
    }

    public function release_held() {
        if ( PushService::get_instance()->release_held() ) {
            return;
        }
        wp_clear_scheduled_hook( self::RELEASE_HELD_HOOK );
        // A push held during this run saw the event still scheduled and added none.
        $this->resume_release();
    }

    public function resume_release() {
        if ( PushService::get_instance()->has_held() ) {
            $this->schedule_release();
        }
    }

    public function task_callback( $args ) {
        if ( empty( $args['messages'] ) || ! is_array( $args['messages'] ) ) {
            Logger::log_error( 'Missing Push Arguments.', $args );
            return;
        }

        try {
            $this->relay_service->notify( $args['messages'] );
        } catch ( RelayException $e ) {
            // Already logged with its details by RelayService.
            return;
        }
    }

    protected function create_dispatcher() {
        return new AsyncDispatcher( $this->task_name );
    }

    /**
     * @param array[] $messages One relay request: see {@see \Bookster\Services\PushService::chunk()}.
     */
    public function dispatch_messages( array $messages ) {
        $this->dispatch( [ 'messages' => $messages ] );
    }
}
