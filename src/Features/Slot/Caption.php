<?php

namespace Bookster\Features\Slot;

/**
 * PHP mirror of packages/booking/src/slot/caption.ts — keep both
 * in sync, they are proven identical by the paired fixtures under
 * packages/booking/src/slot/__fixtures__/caption.cases.json.
 */
class Caption {

    /**
     * Substitutes '{placeholder}' tokens in an editor-authored caption
     * template. Deliberately dumb (no conditionals/formatting) so PHP
     * (SSR) and JS (Interactivity store) render byte-identical captions
     * for the same vars.
     *
     * @param string                    $template Caption template with '{placeholder}' tokens.
     * @param array<string, string|int> $vars     Placeholder name => value.
     */
    public static function render( string $template, array $vars ): string {
        return (string) preg_replace_callback(
            '/\{(\w+)\}/',
            static function ( $matches ) use ( $vars ) {
                $key = $matches[1];

                return array_key_exists( $key, $vars ) ? (string) $vars[ $key ] : $matches[0];
            },
            $template
        );
    }
}
