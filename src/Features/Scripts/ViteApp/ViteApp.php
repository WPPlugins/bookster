<?php
namespace Bookster\Features\Scripts\ViteApp;

/** Vite App */
abstract class ViteApp {

    protected string $base_url;
    protected string $base_path;

    /** @var array script name as key, ViteEntry as value */
    protected $entries = [];

    /**
     * @param array  $entries
     * @param string $base_url
     * @param string $base_path
     */
    public function __construct( $entries, $base_url, $base_path ) {
        $this->entries   = $entries;
        $this->base_url  = $base_url;
        $this->base_path = $base_path;
    }

    abstract public function register_scripts( array $script_names );
    abstract public function enqueue_script( string $script_name );
}
