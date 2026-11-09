<?php
namespace Bookster\Engine\Tasks;

use Bookster\Features\Enums\CronEnum;
use Bookster\Features\Errors\RelayException;
use Bookster\Features\Logger;
use Bookster\Features\Tasks\BaseTask;
use Bookster\Features\Tasks\Dispatcher\AsyncDispatcher;
use Bookster\Features\Tasks\Dispatcher\IntervalDispatcher;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\PushService;
use Bookster\Services\RelayService;

/**
 * Sends one batch of pushes to the relay, out of the request that created the notifications.
 * A failed send is logged and dropped: the in-app list still has the notification.
 * Also runs the cron that sends the pushes held through quiet hours.
 *
 * @method static SendPushTask get_instance()
 */
class SendPushTask extends BaseTask {
    use SingletonTrait;

    public const TASK_NAME = 'bookster_task_send_push';

    private const RELEASE_HELD_CRON = 'bookster_task_release_held_push';

    /** @var RelayService */
    private $relay_service;

    protected function __construct() {
        $this->task_name     = static::TASK_NAME;
        $this->relay_service = RelayService::get_instance();

        parent::init_hooks();
        // Its own dispatcher: a task has one, and sending needs the async one to carry the messages.
        ( new IntervalDispatcher( self::RELEASE_HELD_CRON, CronEnum::EVERY_5_MINS ) )->listen( [ $this, 'release_held' ] );
    }

    public function release_held() {
        PushService::get_instance()->release_held();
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
