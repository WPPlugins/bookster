<?php
namespace Bookster\Features\Utils;

/**
 * Serializes writes that place appointments for the same agents, with one MySQL session lock
 * per agent (`bookster_agent_<id>`) held for the whole write, so two writers can't both pass
 * the slot check before either commits. Locks are taken in agent id order: two writers that
 * share agents never wait on each other in a cycle.
 */
class AgentLock {

    /** Seconds to wait for each lock. */
    public const TIMEOUT = 5;

    /**
     * @param int[]    $agent_ids Agents the write touches; duplicates and non-positive ids are ignored.
     * @param callable $callback  The write, run while every lock is held.
     * @return mixed The callback's result, or a 409 `agent_locked` WP_Error when a lock is busy.
     */
    public static function run( array $agent_ids, callable $callback ) {
        global $wpdb;

        $agent_ids = array_values( array_unique( array_filter( array_map( 'intval', $agent_ids ), static fn( $id ) => $id > 0 ) ) );
        sort( $agent_ids );

        $held = [];
        try {
            foreach ( $agent_ids as $agent_id ) {
                $lock_name = 'bookster_agent_' . $agent_id;
                $acquired  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock_name, self::TIMEOUT ) ); // phpcs:ignore WordPress.DB
                if ( 1 !== $acquired ) {
                    return new \WP_Error( 'agent_locked', __( "Sorry, we're processing another request for this time. Please try again.", 'bookster' ), [ 'status' => 409 ] );
                }
                $held[] = $lock_name;
            }

            return $callback();
        } finally {
            foreach ( array_reverse( $held ) as $lock_name ) {
                $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) ); // phpcs:ignore WordPress.DB
            }
        }
    }
}
