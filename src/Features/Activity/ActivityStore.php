<?php
namespace Bookster\Features\Activity;

use Bookster\Features\Gates\Gates;
use Bookster\Features\Record\RecordSubjects;
use Bookster\Models\Runs\ActivityModel;
use Bookster\Services\NoticeService;

/**
 * `bookster_activity` reads and writes. Rows are added and deleted; only refile() changes one, by its subject.
 *
 * @parity none — reads the database.
 */
class ActivityStore {

    /** The table exists: the runs tables came with it. */
    public static function table_ready(): bool {
        return NoticeService::runs_ready();
    }

    /** Writers and the History tab run. */
    public static function ready(): bool {
        return self::table_ready() && Gates::on( Gates::ACTIVITY );
    }

    /**
     * @param string   $subject_type
     * @param int      $subject_id
     * @param string   $actor_type ActorType.
     * @param int|null $actor_id
     * @param string   $event
     * @param array    $detail
     * @return int The new row's id.
     */
    public static function insert( string $subject_type, int $subject_id, string $actor_type, ?int $actor_id, string $event, array $detail ): int {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->insert(
            ActivityModel::get_tablename(),
            [
                'subject_type' => $subject_type,
                'subject_id'   => $subject_id,
                'actor_type'   => $actor_type,
                'actor_id'     => $actor_id,
                'event'        => $event,
                'detail'       => wp_json_encode( $detail ),
                'created_at'   => gmdate( 'Y-m-d H:i:s' ),
            ]
        );
        return (int) $wpdb->insert_id;
    }

    /**
     * @param int $activity_id
     * @return array|null The row, detail decoded.
     */
    public static function get( int $activity_id ): ?array {
        global $wpdb;
        $table = ActivityModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE activity_id = %d", $activity_id ), ARRAY_A );
        return $row ? self::decoded( $row ) : null;
    }

    /**
     * Newest first.
     *
     * @param array<array{0: string, 1: int}> $subjects
     * @param int                             $limit
     * @return array{rows: array[], total: int}
     */
    public static function newest( array $subjects, int $limit ): array {
        global $wpdb;
        $table = ActivityModel::get_tablename();
        $where = RecordSubjects::where( $subjects, 'a' );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
        $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table a WHERE $where" );
        $rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table a WHERE $where ORDER BY a.created_at DESC, a.activity_id DESC LIMIT %d", $limit ), ARRAY_A );
        // phpcs:enable
        return [
            'rows'  => array_map( [ self::class, 'decoded' ], $rows ),
            'total' => $total,
        ];
    }

    /** @param int $activity_id */
    public static function delete( int $activity_id ): bool {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        return (bool) $wpdb->delete( ActivityModel::get_tablename(), [ 'activity_id' => $activity_id ], [ '%d' ] );
    }

    /**
     * @param string $subject_type
     * @param int    $subject_id
     */
    public static function delete_subject( string $subject_type, int $subject_id ): void {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->delete(
            ActivityModel::get_tablename(),
            [
                'subject_type' => $subject_type,
                'subject_id'   => $subject_id,
            ],
            [ '%s', '%d' ]
        );
    }

    /**
     * Files a record's rows under another record of its type.
     *
     * @param string $subject_type
     * @param int    $from
     * @param int    $to
     */
    public static function refile( string $subject_type, int $from, int $to ): void {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->update(
            ActivityModel::get_tablename(),
            [ 'subject_id' => $to ],
            [
                'subject_type' => $subject_type,
                'subject_id'   => $from,
            ],
            [ '%d' ],
            [ '%s', '%d' ]
        );
    }

    /**
     * Rows of a type whose record is gone, as after a raw delete of orders.
     *
     * @param string $subject_type
     * @param string $table  The record's table.
     * @param string $key    Its id column.
     */
    public static function delete_orphans( string $subject_type, string $table, string $key ): void {
        global $wpdb;
        $activity = ActivityModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query( $wpdb->prepare( "DELETE a FROM $activity a LEFT JOIN $table r ON r.$key = a.subject_id WHERE a.subject_type = %s AND r.$key IS NULL", $subject_type ) );
    }

    /**
     * Deletes comments on the subjects.
     *
     * @param array<array{0: string, 1: int}> $subjects
     * @return int Comments deleted.
     */
    public static function delete_comments( array $subjects ): int {
        global $wpdb;
        if ( ! $subjects ) {
            return 0;
        }
        $table = ActivityModel::get_tablename();
        $where = RecordSubjects::where( $subjects, 'a' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
        return (int) $wpdb->query( $wpdb->prepare( "DELETE a FROM $table a WHERE $where AND a.event = %s", ActivityEvents::COMMENT_ADDED ) );
    }

    /** @param array $row */
    private static function decoded( array $row ): array {
        $row['activity_id'] = (int) $row['activity_id'];
        $row['subject_id']  = (int) $row['subject_id'];
        $row['actor_id']    = null === $row['actor_id'] ? null : (int) $row['actor_id'];
        $row['detail']      = (array) json_decode( (string) $row['detail'], true );
        return $row;
    }
}
