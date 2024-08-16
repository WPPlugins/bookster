<?php
namespace Bookster\Engine\Tasks;

use Bookster\Features\Tasks\BaseTask;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Tasks\Dispatcher\AsyncDispatcher;
use Bookster\Services\EmailService;
use Bookster\Features\Errors\InvalidArgumentException;

/**
 * Sending Emails for a specific Appointment.
 * This is the new version which address more options.
 *
 * @method static SendApptNoticeEmailsTask get_instance()
 */
class SendApptNoticeEmailsTask extends BaseTask {
    use SingletonTrait;

    protected $task_name = 'bookster_task_send_appt_notice_emails';

    /** @var EmailService */
    private $email_service;

    protected function __construct() {
        parent::init_hooks();

        $this->email_service = EmailService::get_instance();
    }

    public function task_callback( $args ) {
        if ( empty( $args ) || ! isset( $args['appt_id'], $args['notice_event'] ) ) {
            throw new InvalidArgumentException( 'Missing Email Arguments.' );
        }

        $appt_id      = $args['appt_id'];
        $notice_event = $args['notice_event'];

        $this->email_service->send_appt_notice_email( $appt_id, $notice_event );
    }

    /**
     * Dispatch Email
     *
     * @param int    $appt_id
     * @param string $notice_event
     */
    public function dispatch_email( $appt_id, $notice_event ) {
        $args = [
            'appt_id'      => $appt_id,
            'notice_event' => $notice_event,
        ];

        $this->dispatch( $args );
    }

    protected function create_dispatcher() {
        return new AsyncDispatcher( $this->task_name );
    }
}
