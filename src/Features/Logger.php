<?php
namespace Bookster\Features;

use Bookster\Features\Enums\LogLevelEnum;
use Bookster\Models\LogModel;
use Bookster\Features\Errors\Interfaces\LoggableException;

/**
 * Logger Logic
 */
class Logger {

    public const LOG_LEVEL_OPTION = 'bookster_log_level';
    public const LOG_LEVELS       = [
        LogLevelEnum::NONE    => 0,
        LogLevelEnum::ERROR   => 1,
        LogLevelEnum::WARNING => 2,
        LogLevelEnum::INFO    => 3,
        LogLevelEnum::DEBUG   => 4,
    ];

    public static function needs_to_log( string $log_level ): bool {
        $log_level_option = get_option( self::LOG_LEVEL_OPTION, LogLevelEnum::NONE );
        $rank             = self::LOG_LEVELS[ $log_level ] ?? 0;
        return $rank > 0 && $rank <= ( self::LOG_LEVELS[ $log_level_option ] ?? 0 );
    }

    public static function log( LogModel $log, bool $force = false ) {
        // Add-ons ship apart from core and may still build a LogModel without a level.
        if ( ! isset( self::LOG_LEVELS[ (string) $log->log_level ] ) ) {
            $log->log_level = LogLevelEnum::ERROR;
        }
        if ( false === $force && ! self::needs_to_log( $log->log_level ) ) {
            return;
        }

        $log->log_detail = wp_json_encode( self::without_trace_args( $log->log_detail ) );
        $log->save();
    }

    /**
     * Trace frames keep each call's arguments, which can hold secrets (an API key passed to a
     * payment client). File, line and function are enough to debug.
     *
     * @param mixed $detail
     * @return mixed
     */
    private static function without_trace_args( $detail ) {
        if ( ! is_array( $detail ) || ! isset( $detail['trace'] ) || ! is_array( $detail['trace'] ) ) {
            return $detail;
        }
        $detail['trace'] = array_map(
            static function ( $frame ) {
                if ( is_array( $frame ) ) {
                    unset( $frame['args'] );
                }
                return $frame;
            },
            $detail['trace']
        );
        return $detail;
    }

    public static function log_throwable( \Throwable $ex, bool $force = false ) {
        if ( $ex instanceof LoggableException ) {
            self::log( $ex->get_log_model(), $force );

        } else {
            $log                  = new LogModel();
            $log->log_object_id   = null;
            $log->log_object_type = null;
            $log->log_level       = LogLevelEnum::ERROR;
            $log->log_message     = $ex->getMessage();
            $log->log_detail      = [
                'trace' => $ex->getTrace(),
            ];

            self::log( $log, $force );
        }
    }

    public static function log_msg( string $message, $log_level = LogLevelEnum::ERROR, $detail = [], bool $force = false ) {
        $log                  = new LogModel();
        $log->log_object_id   = null;
        $log->log_object_type = null;
        $log->log_level       = $log_level;
        $log->log_message     = $message;
        $log->log_detail      = $detail;

        self::log( $log, $force );
    }

    public static function log_error( string $message, $detail = [], bool $force = false ) {
        self::log_msg( $message, LogLevelEnum::ERROR, $detail, $force );
    }

    public static function log_warning( string $message, $detail = [], bool $force = false ) {
        self::log_msg( $message, LogLevelEnum::WARNING, $detail, $force );
    }

    public static function log_info( string $message, $detail = [], bool $force = false ) {
        self::log_msg( $message, LogLevelEnum::INFO, $detail, $force );
    }

    public static function log_debug( string $message, $detail = [], bool $force = false ) {
        self::log_msg( $message, LogLevelEnum::DEBUG, $detail, $force );
    }
}
