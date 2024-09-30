<?php
namespace Bookster\Features\Utils;

/**
 * Database Utils
 */
class DatabaseUtils {

    private static $group_concat_extended = false;

    /**
     * Extend group_concat max length to 1M
     */
    public static function extend_group_concat() {
        if ( ! self::$group_concat_extended ) {
            global $wpdb;
            $wpdb->query( 'SET SESSION group_concat_max_len = 1000000' );
            self::$group_concat_extended = true;
        }
    }
}
