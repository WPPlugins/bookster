<?php
namespace Bookster;

use Bookster\Features\Utils\SingletonTrait;

/**
 * Bookster Plugin Initializer
 */
class Initialize {

    use SingletonTrait;

    public bool $is_pro_activated = false;

    /**
     * The Constructor that load the engine classes
     */
    protected function __construct() {
        \Bookster\Engine\ActDeact::get_instance();
        \Bookster\Engine\RestAPI::get_instance();
        \Bookster\Controllers\AnalyticsController::watch_changes();
        \Bookster\Engine\Ajax::get_instance();
        \Bookster\Engine\Auth::get_instance();
        \Bookster\Engine\Admin::get_instance();
        \Bookster\Engine\AdminNotice::get_instance();

        \Bookster\Engine\Booking\CheckoutLogic::get_instance();
        \Bookster\Engine\Booking\RecordLogic::get_instance();
        \Bookster\Engine\Booking\LedgerHealth::get_instance();
        \Bookster\Engine\Tasks\RegisterTasks::get_instance();
        \Bookster\Features\Runs\RunWorker::get_instance();
        \Bookster\Engine\RecordRefs::get_instance();
        add_filter( 'bookster_run_handlers', [ \Bookster\Features\Booking\ContactBackfill::class, 'register' ] );
        \Bookster\Engine\Register\RegisterFacade::get_instance();

        \Bookster\Engine\BEPages\ManagerPage::get_instance();
        \Bookster\Engine\BEPages\AgentPage::get_instance();
        \Bookster\Engine\BEPages\SetupWizardPage::get_instance();
        \Bookster\Engine\BEPages\LogsPage::get_instance();

        \Bookster\Engine\RegisterBlocks::get_instance();
        \Bookster\Engine\Blocks\Bindings\RecordBindings::get_instance();
        \Bookster\Engine\Blocks\RecordPatterns::get_instance();
        \Bookster\Engine\Blocks\CollectionFilterPairs::get_instance();
        \Bookster\Engine\FEBlocks\BookingButtonBlock::get_instance();
        \Bookster\Engine\FEBlocks\CustomerDashboardBlock::get_instance();
        \Bookster\Engine\FEBlocks\BookingFormBlock::get_instance();

        \Bookster\Services\TriggerService::get_instance();
        \Bookster\Services\NoticeService::get_instance();
        \Bookster\Engine\Intergration\EmailNotification::get_instance();
        \Bookster\Engine\Intergration\InAppNotification::get_instance();
        \Bookster\Features\Activity\ActivityWriter::get_instance();
        \Bookster\Features\Activity\ActivityPrivacy::get_instance();
        \Bookster\Engine\Intergration\BrandyStarterTemplates::get_instance();

        \Bookster\Features\AgentBookingPage::get_instance();
        \Bookster\Features\AgentPageSync::get_instance();
        \Bookster\Features\RecordPages\ServicePage::get_instance();
        \Bookster\Features\RecordPages\ServicePageSync::get_instance();

        $this->load_pro_engine();

        add_action( 'init', [ \Bookster\Features\License\LicenseHandler::class, 'register_missing_updaters' ] );
    }

    /**
     * Engine that only run in the free version
     *
     * @return void
     */
    private function load_pro_engine() {
        $is_pro_activated = class_exists( 'Bookster\Pro\InitializePro' );
        if ( \Bookster\Features\License\ProFeatures::free_mode() ) {
            $is_pro_activated = false;
        }

        $this->is_pro_activated = $is_pro_activated;

        if ( $this->is_pro_activated === true ) {
            \Bookster\Pro\InitializePro::get_instance();
        }

        if ( $this->is_pro_activated === false ) {
            \Bookster\Engine\AdminNotice::get_instance()->marketing_notice_for_free_version();
        }
    }
}
