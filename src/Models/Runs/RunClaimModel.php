<?php
namespace Bookster\Models\Runs;

use Bookster\Models\Database\DataModel;

/**
 * "This happens once": a unique `claim_key` taken before a run starts work. Kept apart from runs so
 * pruning old runs never frees a key; a claim goes only once `expires_at` passes. Keys are ASCII and
 * compared byte for byte, so case or accents never make two keys one. Times are UTC.
 *
 * @property int         $run_claim_id
 * @property string      $claim_key
 * @property string      $workflow_key
 * @property string|null $subject_type
 * @property int|null    $subject_id
 * @property int|null    $run_id
 * @property string      $claimed_at
 * @property string|null $expires_at
 */
class RunClaimModel extends DataModel {

    const TABLE = 'bookster_run_claims';

    protected $primary_key = 'run_claim_id';
    protected $properties  = [
        'run_claim_id',
        'claim_key',
        'workflow_key',
        'subject_type',
        'subject_id',
        'run_id',
        'claimed_at',
        'expires_at',
    ];

    public static function get_schema() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $tablename       = static::get_tablename();

        return "CREATE TABLE $tablename (
            run_claim_id bigint(20) unsigned NOT NULL auto_increment,
            claim_key varchar(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            workflow_key varchar(100) NOT NULL default '',
            subject_type varchar(32),
            subject_id bigint(20) unsigned,
            run_id bigint(20) unsigned,
            claimed_at datetime NOT NULL,
            expires_at datetime,
            PRIMARY KEY  (run_claim_id),
            UNIQUE KEY claim_key_idx (claim_key),
            KEY expires_idx (expires_at)
        ) $charset_collate;";
    }

    protected static $integer_attributes = [
        'run_claim_id',
        'subject_id',
        'run_id',
    ];
}
