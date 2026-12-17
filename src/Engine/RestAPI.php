<?php
namespace Bookster\Engine;

use Bookster\Controllers\AddonsController;
use Bookster\Features\Auth\BearerAuth;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Controllers\SettingsController;
use Bookster\Controllers\NoticeCatalogController;
use Bookster\Controllers\NoticeRemindersController;
use Bookster\Controllers\NoticeSentController;
use Bookster\Controllers\ActivityController;
use Bookster\Controllers\SetupWizardController;
use Bookster\Controllers\AgentsController;
use Bookster\Controllers\AsAgentController;
use Bookster\Controllers\CustomersController;
use Bookster\Controllers\AsCustomersController;
use Bookster\Controllers\ServicesController;
use Bookster\Controllers\ServicesCategoriesController;
use Bookster\Controllers\AppointmentsController;
use Bookster\Controllers\OrdersController;
use Bookster\Controllers\PaymentsController;
use Bookster\Controllers\AnalyticsController;
use Bookster\Controllers\AuthController;
use Bookster\Controllers\JwtController;
use Bookster\Controllers\AppointmentMoveController;
use Bookster\Controllers\AppointmentSeriesController;
use Bookster\Controllers\BookingMoveController;
use Bookster\Controllers\BookingRequestController;
use Bookster\Controllers\InAppNotificationController;
use Bookster\Controllers\RelayController;
use Bookster\Controllers\ToolsController;

/**
 * Bookster Rest API
 */
class RestAPI {
    use SingletonTrait;

    /** Hooks Initialization */
    protected function __construct() {
        add_action( 'rest_api_init', [ $this, 'add_bookster_endpoint' ] );
        add_filter( 'rest_pre_dispatch', [ BearerAuth::class, 'authenticate_request' ], 10, 3 );
    }

    /**
     * Add Bookster Endpoints
     */
    public function add_bookster_endpoint() {
        SettingsController::get_instance();
        NoticeCatalogController::get_instance();
        NoticeSentController::get_instance();
        ActivityController::get_instance();
        NoticeRemindersController::get_instance();
        SetupWizardController::get_instance();
        ServicesCategoriesController::get_instance();
        ServicesController::get_instance();
        AgentsController::get_instance();
        CustomersController::get_instance();
        AppointmentsController::get_instance();
        OrdersController::get_instance();
        PaymentsController::get_instance();

        BookingRequestController::get_instance();
        BookingMoveController::get_instance();
        AppointmentMoveController::get_instance();
        AppointmentSeriesController::get_instance();
        AnalyticsController::get_instance();
        AuthController::get_instance();
        JwtController::get_instance();
        AddonsController::get_instance();
        InAppNotificationController::get_instance();
        RelayController::get_instance();
        ToolsController::get_instance();

        AsAgentController::get_instance();
        AsCustomersController::get_instance();
    }
}
