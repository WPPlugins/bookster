<?php
namespace Bookster\Features\Scripts\ViteApp;

/** Vite Entry DTO */
class ViteEntry {

    public string $script_name;
    public string $src;
    public array $deps;

    public function __construct( string $script_name, string $src, array $deps ) {
        $this->script_name = $script_name;
        $this->src         = $src;
        $this->deps        = $deps;
    }
}
