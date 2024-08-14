<?php
namespace Bookster\Engine\Tasks;

use Bookster\Features\Tasks\BaseTask;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Tasks\Dispatcher\AsyncDispatcher;
use Bookster\Services\EmailsService;
use Bookster\Features\Errors\InvalidArgumentException;

/**
 * Sending Emails for a specific Appointment.
 *
 * @method static SendApptEmailsTask get_instance()
 */
class SendApptEmailsTask extends BaseTask {
    use SingletonTrait;

    protected $task_name = 'bookster_task_send_appt_emails';

    /** @var EmailsService */
    private $emails_service;

    protected function __construct() {
        parent::init_hooks();

        $this->emails_service = EmailsService::get_instance();
    }

    public function task_callback( $args ) {
        if ( empty( $args ) || ! isset( $args['appt_id'], $args['template_name'], $args['recipients'], $args['subject'] ) ) {
            throw new InvalidArgumentException( 'Missing Email Arguments.' );
        }

        $appt_id       = $args['appt_id'];
        $template_name = $args['template_name'];
        $recipients    = $args['recipients'];
        $subject       = $args['subject'];

        $this->emails_service->send_appt_email( $appt_id, $template_name, $recipients, $subject );
    }

    /**
     * Dispatch Email
     *
     * @param int          $appt_id
     * @param string       $template_name
     * @param array|string $recipients
     * @param string       $subject
     */
    public function dispatch_email( $appt_id, $template_name, $recipients, $subject ) {
        $args = [
            'appt_id'       => $appt_id,
            'template_name' => $template_name,
            'recipients'    => $recipients,
            'subject'       => $subject,
        ];

        $this->dispatch( $args );
    }

    protected function create_dispatcher() {
        return new AsyncDispatcher( $this->task_name );
    }
}
