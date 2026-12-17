<?php
namespace Bookster\Models\Runs;

use Bookster\Models\Database\DataModel;

/**
 * Append-only history of a record: what happened, who did it, and notes. Rows are never updated. Times are UTC.
 *
 * @property int         $activity_id
 * @property string      $subject_type
 * @property int         $subject_id
 * @property string      $actor_type
 * @property int|null    $actor_id
 * @property string      $event
 * @property mixed       $detail
 * @property int|null    $run_id
 * @property string      $created_at
 */
class ActivityModel extends DataModel {

    const TABLE = 'bookster_activity';

    protected $primary_key = 'activity_id';
    protected $properties  = [
        'activity_id',
        'subject_type',
        'subject_id',
        'actor_type',
        'actor_id',
        'event',
        'detail',
        'run_id',
        'created_at',
    ];

    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $tablename       = static::get_tablename();

        return "CREATE TABLE $tablename (
            activity_id bigint(20) unsigned NOT NULL auto_increment,
            subject_type varchar(32) NOT NULL,
            subject_id bigint(20) unsigned NOT NULL,
            actor_type varchar(32) NOT NULL,
            actor_id bigint(20) unsigned,
            event varchar(64) NOT NULL,
            detail longtext,
            run_id bigint(20) unsigned,
            created_at datetime NOT NULL,
            PRIMARY KEY  (activity_id),
            KEY subject_idx (subject_type, subject_id, created_at),
            KEY actor_idx (actor_type, actor_id),
            KEY run_idx (run_id)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'activity_id',
        'subject_id',
        'actor_id',
        'run_id',
    ];

    protected static $jsonarr_attributes = [
        'detail',
    ];
}
