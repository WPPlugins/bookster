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
            return self::from_entries( $per_file );
        }

        $data = [];
        foreach ( get_translations_for_domain( $domain )->entries as $entry ) {
            $data[ $entry->singular ] = $entry->translations;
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
