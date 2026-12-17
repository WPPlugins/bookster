<?php
namespace Bookster\Models\Runs;

use Bookster\Models\Database\DataModel;

/**
 * One try of one step of a run. A retry is a new row with the next `attempt`. Times are UTC.
 *
 * @property int         $run_step_id
 * @property int         $run_id
 * @property string      $step_id
 * @property int         $iteration
 * @property int         $attempt
 * @property string      $status
 * @property mixed       $input
 * @property mixed       $output
 * @property string|null $error
 * @property string|null $recipient
 * @property string      $created_at
 * @property string|null $started_at
 * @property string|null $finished_at
 */
class RunStepModel extends DataModel {

    const TABLE = 'bookster_run_steps';

    protected $primary_key = 'run_step_id';
    protected $properties  = [
        'run_step_id',
        'run_id',
        'step_id',
        'iteration',
        'attempt',
        'status',
        'input',
        'output',
        'error',
        'recipient',
        'created_at',
        'started_at',
        'finished_at',
    ];

    /**
     * `recipient` holds the address a step sent to, so a privacy export or erase finds it by index
     * instead of searching `output`.
     */
    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $tablename       = static::get_tablename();

        return "CREATE TABLE $tablename (
            run_step_id bigint(20) unsigned NOT NULL auto_increment,
            run_id bigint(20) unsigned NOT NULL,
            step_id varchar(64) NOT NULL,
            iteration int(10) unsigned NOT NULL default 0,
            attempt smallint(5) unsigned NOT NULL default 1,
            status varchar(20) NOT NULL,
            input longtext,
            output longtext,
            error text,
            recipient varchar(191),
            created_at datetime NOT NULL,
            started_at datetime,
            finished_at datetime,
            PRIMARY KEY  (run_step_id),
            UNIQUE KEY try_idx (run_id, step_id, iteration, attempt),
            KEY recipient_idx (recipient)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'run_step_id',
        'run_id',
        'iteration',
        'attempt',
    ];

    protected static $jsonarr_attributes = [
        'input',
        'output',
    ];
}
