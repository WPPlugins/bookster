<?php
namespace Bookster\Models\Migrations;

/**
 * A release's upgrade as one slug in `Migrations` running a list of steps. Each done step is stored, so a
 * site that ran the slug on an earlier build of the release runs only the steps added since, and a fresh
 * install runs them all: a step must work on a site with no data. Append steps; never rename or reorder
 * one. Once the release ships its list is final, as a step added later would run after newer slugs.
 */
abstract class StepMigration {

    /** @return array<string, callable> */
    abstract public static function steps(): array;

    abstract protected static function done_option(): string;

    public static function pending(): bool {
        return (bool) array_diff( array_keys( static::steps() ), static::done() );
    }

    public static function run() {
        static::run_steps( static::steps() );
    }

    /**
     * Runs each step not done yet, in order, and stores it as done. A step that throws stops the rest and
     * runs again on the next upgrade attempt.
     *
     * @param array<string, callable> $steps
     */
    public static function run_steps( array $steps ) {
        $done = static::done();
        foreach ( $steps as $id => $step ) {
            if ( in_array( $id, $done, true ) ) {
                continue;
            }
            try {
                $step();
            } catch ( \Throwable $ex ) {
                throw new \RuntimeException( esc_html( static::done_option() . " step $id: " . $ex->getMessage() ), 0, $ex );
            }
            $done[] = $id;
            update_option( static::done_option(), $done, false );
        }
    }

    /** @return string[] */
    protected static function done(): array {
        return (array) get_option( static::done_option(), [] );
    }
}
