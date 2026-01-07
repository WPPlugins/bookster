<?php
namespace Bookster\Engine\Tasks;

use Bookster\Features\Tasks\BaseTask;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Tasks\Dispatcher\IntervalDispatcher;
use Bookster\Features\Enums\CronEnum;
use Bookster\Services\AddonsService;

/**
 * Clean Orphaned Transactions Task
 *
 * @method static CheckLicenseStatusTask get_instance()
 */
class CheckLicenseStatusTask extends BaseTask {
    use SingletonTrait;

    protected $task_name = 'bookster_task_check_license_status';

    /** @var AddonsService */
    protected $addons_service;

    protected function __construct() {
        parent::init_hooks();
        $this->addons_service = AddonsService::get_instance();
    }

    public function task_callback( $args ) {
        $this->addons_service->check_license();
    }

    protected function create_dispatcher() {
        return new IntervalDispatcher( $this->task_name, CronEnum::EVERY_5_MINS );
    }
}
