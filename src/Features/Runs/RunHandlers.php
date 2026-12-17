<?php
namespace Bookster\Features\Runs;

/**
 * Handlers by name, from `bookster_run_handlers`: name => RunHandler instance or class name. A name
 * `<prefix>:*` handles every name with that prefix that has no handler of its own.
 */
class RunHandlers {

    /** @var array|null The filter's map. */
    private static $registered;
    /** @var array<string, RunHandler> */
    private static $made = [];

    /**
     * Builds only the handler asked for, so one add-on's broken class fails only its own runs.
     *
     * @param string $name
     */
    public static function get( string $name ): ?RunHandler {
        if ( null === self::$registered ) {
            self::$registered = (array) apply_filters( 'bookster_run_handlers', [] );
        }
        if ( ! isset( self::$made[ $name ] ) ) {
            $prefix  = strstr( $name, ':', true );
            $handler = self::$registered[ $name ] ?? ( false === $prefix ? null : self::$registered[ $prefix . ':*' ] ?? null );
            if ( is_string( $handler ) && class_exists( $handler ) ) {
                $handler = new $handler();
            }
            if ( ! $handler instanceof RunHandler ) {
                return null;
            }
            self::$made[ $name ] = $handler;
        }
        return self::$made[ $name ];
    }
}
