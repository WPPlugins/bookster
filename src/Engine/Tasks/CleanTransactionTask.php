<?php
namespace Bookster\Engine\Tasks;

use Bookster\Features\Tasks\BaseTask;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\TransactionModel;
use Bookster\Features\Tasks\Dispatcher\IntervalDispatcher;
use Bookster\Features\Enums\CronEnum;

/**
 * Clean Orphaned Transactions Task
 *
 * @method static CleanTransactionTask get_instance()
 */
class CleanTransactionTask extends BaseTask {
    use SingletonTrait;

    protected $task_name = 'bookster_task_clean_transaction';

    protected function __construct() {
        parent::init_hooks();
    }

    public function task_callback( $args ) {
        if ( function_exists( 'is_multisite' ) && is_multisite() ) {
            $blogs = get_sites();

            foreach ( $blogs as $blog ) {
                switch_to_blog( (int) $blog->blog_id );
                $this->clean_transaction();
                restore_current_blog();
            }
        } else {
            $this->clean_transaction();
        }
    }

    private function clean_transaction() {
        global $wpdb;
        $table = $wpdb->prefix . TransactionModel::TABLE;
        $wpdb->query( "DELETE FROM {$table} WHERE appointment_id IS NULL and transaction_status = 'created' AND created_at < DATE_SUB( NOW(), INTERVAL 1 MONTH )" ); // phpcs:ignore
    }


    protected function create_dispatcher() {
        return new IntervalDispatcher( $this->task_name, CronEnum::MONTHLY );
    }
}
