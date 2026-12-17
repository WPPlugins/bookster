<?php
namespace Bookster\Models\Runs;

use Bookster\Models\Database\DataModel;

/**
 * One run: a notice, task, webhook, workflow or assistant job. The row is the job; the runner claims it
 * by status (`Features/Runs/RunStore.php`). Times are UTC.
 *
 * @property int         $run_id
 * @property string      $kind
 * @property string      $workflow_key
 * @property int|null    $version_id
 * @property string      $trigger_event
 * @property string|null $subject_type
 * @property int|null    $subject_id
 * @property string      $actor_type
 * @property int|null    $actor_id
 * @property int|null    $customer_id
 * @property string      $status
 * @property mixed       $position
 * @property mixed       $scope
 * @property string      $wait_until
 * @property string|null $claim_token
 * @property string|null $claimed_at
 * @property string|null $error
 * @property int|null    $parent_run_id
 * @property int|null    $root_run_id
 * @property int         $depth
 * @property string      $created_at
 * @property string|null $started_at
 * @property string|null $finished_at
 */
class RunModel extends DataModel {

    const TABLE = 'bookster_runs';

    protected $primary_key = 'run_id';
    protected $properties  = [
        'run_id',
        'kind',
        'workflow_key',
        'version_id',
        'trigger_event',
        'subject_type',
        'subject_id',
        'actor_type',
        'actor_id',
        'customer_id',
        'status',
        'position',
        'scope',
        'wait_until',
        'claim_token',
        'claimed_at',
        'error',
        'parent_run_id',
        'root_run_id',
        'depth',
        'created_at',
        'started_at',
        'finished_at',
    ];

    /**
     * `trigger` is a MySQL reserved word, so the column is `trigger_event`. `wait_until` is never null: a run
     * is due once it has passed, and `due_idx` gives due runs of one status and kind in order. `claim_token`
     * names the process that holds a running run, from `claimed_at`; a run recovered from a dead process
     * gets a new one, so the old process's writes match nothing.
     */
    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $tablename       = static::get_tablename();

        return "CREATE TABLE $tablename (
            run_id bigint(20) unsigned NOT NULL auto_increment,
            kind varchar(20) NOT NULL,
            workflow_key varchar(100) NOT NULL default '',
            version_id bigint(20) unsigned,
            trigger_event varchar(64) NOT NULL default '',
            subject_type varchar(32),
            subject_id bigint(20) unsigned,
            actor_type varchar(32) NOT NULL default 'system',
            actor_id bigint(20) unsigned,
            customer_id bigint(20) unsigned,
            status varchar(20) NOT NULL default 'queued',
            position longtext,
            scope longtext,
            wait_until datetime NOT NULL,
            claim_token char(32),
            claimed_at datetime,
            error text,
            parent_run_id bigint(20) unsigned,
            root_run_id bigint(20) unsigned,
            depth tinyint(3) unsigned NOT NULL default 0,
            created_at datetime NOT NULL,
            started_at datetime,
            finished_at datetime,
            PRIMARY KEY  (run_id),
            KEY due_idx (status, kind, wait_until),
            KEY subject_idx (subject_type, subject_id, status),
            KEY finished_idx (status, finished_at),
            KEY customer_idx (customer_id),
            KEY workflow_idx (workflow_key, created_at),
            KEY kind_created_idx (kind, created_at),
            KEY root_run_idx (root_run_id)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'run_id',
        'version_id',
        'subject_id',
        'actor_id',
        'customer_id',
        'parent_run_id',
        'root_run_id',
        'depth',
    ];

    protected static $jsonarr_attributes = [
        'position',
        'scope',
    ];
}
