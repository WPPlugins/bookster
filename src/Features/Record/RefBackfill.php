<?php
namespace Bookster\Features\Record;

use Bookster\Features\Runs\Backfill;
use Bookster\Services\RecordRefsService;

/**
 * Gives the rows from before refs existed their ref.
 *
 * @parity none
 */
class RefBackfill extends Backfill {

    /** @var string */
    private $type;

    /** @param string $type */
    public function __construct( string $type ) {
        $this->type = $type;
    }

    /** @param string $type */
    public static function name( string $type ): string {
        return "backfill:$type-ref";
    }

    protected function table(): string {
        return RecordRefsService::get_instance()->table_of( $this->type );
    }

    protected function key(): string {
        return RecordRefsService::get_instance()->key_of( $this->type );
    }

    /** @param int[] $ids */
    protected function fill( array $ids ) {
        global $wpdb;
        $table = $this->table();
        $key   = $this->key();
        $list  = implode( ',', array_map( 'intval', $ids ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $missing = $wpdb->get_col( "SELECT `$key` FROM `$table` WHERE `$key` IN ( $list ) AND ref IS NULL" );
        foreach ( $missing as $id ) {
            RecordRefsService::get_instance()->assign( $this->type, (int) $id );
        }
    }
}
