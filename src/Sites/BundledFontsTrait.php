<?php

namespace Bookster\Sites;

/**
 * Template style.json fonts live in src/Sites/fonts/ and are written as `[bookster_sites_url]fonts/...`.
 * `file:./` would resolve against the theme, so the placeholder becomes this plugin's absolute URL
 * when Brandy loads the niche JSON.
 */
trait BundledFontsTrait {

    protected static function load_json_file( $file_path ) {
        $data = parent::load_json_file( $file_path );
        if ( static::JSON_FILE !== $file_path || empty( $data['settings']['typography']['fontFamilies'] ) ) {
            return $data;
        }

        $needle = '[bookster_sites_url]';
        foreach ( $data['settings']['typography']['fontFamilies'] as &$family ) {
            if ( empty( $family['fontFace'] ) ) {
                continue;
            }
            foreach ( $family['fontFace'] as &$face ) {
                foreach ( $face['src'] as &$src ) {
                    if ( str_starts_with( $src, $needle ) ) {
                        $src = BOOKSTER_PLUGIN_URL . 'src/Sites/' . substr( $src, strlen( $needle ) );
                    }
                }
                unset( $src );
            }
            unset( $face );
        }
        unset( $family );

        return $data;
    }
}
