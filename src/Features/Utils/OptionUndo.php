<?php
namespace Bookster\Features\Utils;

/**
 * Records the options written between `record()` and `stop()`, so a refused save can put them back. A ROLLBACK
 * restores the rows but not a persistent object cache, which would keep serving the refused values.
 */
class OptionUndo {

    /** @var array<string, array{0: bool, 1: mixed}> Option name => [ existed before, old value ], first write only. */
    private $before = [];
    /** @var bool */
    private $recording = true;

    public static function record(): self {
        $undo = new self();
        add_action( 'update_option', [ $undo, 'on_update' ], 10, 2 );
        add_action( 'add_option', [ $undo, 'on_add' ], 10, 1 );
        add_action( 'delete_option', [ $undo, 'on_delete' ], 10, 1 );
        return $undo;
    }

    /**
     * @param string $option
     * @param mixed  $old_value
     */
    public function on_update( $option, $old_value ): void {
        $this->remember( (string) $option, true, $old_value );
    }

    /** @param string $option */
    public function on_add( $option ): void {
        $this->remember( (string) $option, false, null );
    }

    /** @param string $option */
    public function on_delete( $option ): void {
        $this->remember( (string) $option, true, get_option( $option ) );
    }

    public function stop(): void {
        $this->recording = false;
        remove_action( 'update_option', [ $this, 'on_update' ], 10 );
        remove_action( 'add_option', [ $this, 'on_add' ], 10 );
        remove_action( 'delete_option', [ $this, 'on_delete' ], 10 );
    }

    public function restore(): void {
        $this->stop();
        foreach ( $this->before as $option => [ $existed, $value ] ) {
            if ( $existed ) {
                update_option( $option, $value );
            } else {
                delete_option( $option );
            }
        }
    }

    /**
     * @param string $option
     * @param bool   $existed
     * @param mixed  $value
     */
    private function remember( string $option, bool $existed, $value ): void {
        if ( $this->recording && ! array_key_exists( $option, $this->before ) ) {
            $this->before[ $option ] = [ $existed, $value ];
        }
    }
}
