<?php
namespace Bookster\Features\Scripts;

/**
 * Translations of a domain in the shape `wp.i18n` reads.
 *
 * WordPress's own `$translations->entries` can't be used here. It lets the file loaded last win, while
 * `__()` lets the first win, and Loco Translate loads a site's custom file first: the plugin's copy would
 * replace the site's wording. It also keeps the plural source in each key, which `_n()` can't look up.
 */
class ScriptLocaleData {

    /**
     * @param  string $domain
     * @return array<string, string[]> Translation forms per key.
     */
    public static function for_domain( string $domain ): array {
        $per_file = self::entries_per_file( $domain );
        if ( null !== $per_file ) {
            $data = self::from_entries( $per_file );
        } else {
            $data = [];
            foreach ( get_translations_for_domain( $domain )->entries as $entry ) {
                $data[ $entry->singular ] = $entry->translations;
            }
        }
        return self::with_json( $data, self::pack_json( $domain, determine_locale() ) );
    }

    /**
     * A wordpress.org language pack puts JavaScript-only strings in `.json` files, one per built file,
     * named by a hash of that file's path. All of them are read: Bookster's chunks load lazily, so no
     * handle maps to one file.
     *
     * @param  string $domain
     * @param  string $locale
     * @return array<int, array<string, mixed>> Each file's Jed locale data.
     */
    private static function pack_json( string $domain, string $locale ): array {
        static $cache = [];
        $key          = $domain . '|' . $locale;
        if ( isset( $cache[ $key ] ) ) {
            return $cache[ $key ];
        }

        $per_file = [];
        $files    = glob( WP_LANG_DIR . "/plugins/{$domain}-{$locale}-*.json" );
        foreach ( false === $files ? [] : $files as $file ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
            $json = json_decode( (string) file_get_contents( $file ), true );
            $name = $json['domain'] ?? 'messages';
            if ( isset( $json['locale_data'][ $name ] ) && is_array( $json['locale_data'][ $name ] ) ) {
                $per_file[] = $json['locale_data'][ $name ];
            }
        }
        $cache[ $key ] = $per_file;
        return $per_file;
    }

    /**
     * @param  array<string, string[]>          $data     Translations already loaded; they win.
     * @param  array<int, array<string, mixed>> $per_json Jed locale data per `.json` file.
     * @return array<string, string[]>
     */
    public static function with_json( array $data, array $per_json ): array {
        foreach ( $per_json as $messages ) {
            foreach ( $messages as $key => $forms ) {
                $key = (string) $key;
                if ( '' === $key || isset( $data[ $key ] ) || ! is_array( $forms ) ) {
                    continue;
                }
                $data[ $key ] = array_map( 'strval', $forms );
            }
        }
        return $data;
    }

    /**
     * WordPress's controller is final with no public list of its files, so reflection is the only way in.
     *
     * @param  string $domain
     * @return array<int, array<string, string>>|null Entries per loaded file in lookup order. Null if a later WordPress removes the method.
     */
    private static function entries_per_file( string $domain ): ?array {
        try {
            $get_files = new \ReflectionMethod( \WP_Translation_Controller::class, 'get_files' );
        } catch ( \ReflectionException $e ) {
            return null;
        }
        $get_files->setAccessible( true );

        $per_file = [];
        foreach ( $get_files->invoke( \WP_Translation_Controller::get_instance(), $domain ) as $file ) {
            $per_file[] = $file->entries();
        }
        return $per_file;
    }

    /**
     * @param  array<int, array<string, string>> $per_file Original => translation, per file in lookup order.
     * @return array<string, string[]>
     */
    public static function from_entries( array $per_file ): array {
        $data = [];
        foreach ( $per_file as $entries ) {
            foreach ( $entries as $original => $translation ) {
                $key = explode( "\0", (string) $original )[0];
                if ( ! isset( $data[ $key ] ) ) {
                    $data[ $key ] = explode( "\0", (string) $translation );
                }
            }
        }
        return $data;
    }
}
