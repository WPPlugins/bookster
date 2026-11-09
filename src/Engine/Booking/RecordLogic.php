<?php
namespace Bookster\Engine\Booking;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\Records\AgentRecordsService;
use Bookster\Services\Records\ServiceRecordsService;
use Bookster\Models\AgentModel;
use Bookster\Models\ServiceModel;
use Bookster\Models\ServiceCategoryModel;

/**
 * Invalidate the Agent / Service Records transient caches on any write.
 *
 * @method static RecordLogic get_instance()
 */
class RecordLogic {
    use SingletonTrait;

    protected function __construct() {
        add_action( 'bookster_data_model_' . AgentModel::TABLE . '_saved', [ $this, 'invalidate_all' ], 10, 0 );
        add_action( 'bookster_data_model_' . AgentModel::TABLE . '_deleted', [ $this, 'invalidate_all' ], 10, 0 );
        add_action( 'bookster_data_model_' . ServiceCategoryModel::TABLE . '_saved', [ $this, 'invalidate_all' ], 10, 0 );
        add_action( 'bookster_data_model_' . ServiceCategoryModel::TABLE . '_deleted', [ $this, 'invalidate_all' ], 10, 0 );
        add_action( 'bookster_data_model_' . ServiceModel::TABLE . '_saved', [ $this, 'invalidate_all' ], 10, 0 );
        add_action( 'bookster_data_model_' . ServiceModel::TABLE . '_deleted', [ $this, 'invalidate_all' ], 10, 0 );

        add_action( 'bookster_records_changed', [ $this, 'invalidate_all' ], 10, 0 );
    }

    public function invalidate_all() {
        AgentRecordsService::invalidate_cache();
        ServiceRecordsService::invalidate_cache();
    }
}
