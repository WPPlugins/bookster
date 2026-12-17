<?php
namespace Bookster\Features\RecordPages;

use Bookster\Features\Auth\Caps;
use Bookster\Features\Constants\SettingsData;
use Bookster\Services\SettingsService;

/**
 * Front-end page per record (agent, service, location): a hidden CPT post per record, a block template, a classic
 * theme fallback, and the record id injected as block context. Subclasses define the record type.
 */
abstract class RecordPage {

    /** @var array<string, RecordPage> */
    private static $instances = [];

    /** @var array<string, array<int, string>> Post status → record id → URL. */
    private $urls_cache = [];

    /** @return static */
    public static function get_instance() {
        if ( ! isset( self::$instances[ static::class ] ) ) {
            self::$instances[ static::class ] = new static();
        }
        return self::$instances[ static::class ];
    }

    /** `agent`, `service` or `location`; names the `<type>_page_enabled` and `<type>_page_slug` settings. */
    abstract public function type(): string;

    abstract public function post_type(): string;

    /** Post meta holding the record id. */
    abstract public function id_meta(): string;

    /** Block context key the record id is injected as, e.g. `bookster/agentId`. */
    abstract protected function context_key(): string;

    abstract protected function block_template_file(): string;

    abstract protected function classic_template_file(): string;

    /** @return array{name: string, singular_name: string, template_title: string, template_description: string} */
    abstract protected function labels(): array;

    protected function __construct() {
        add_action( 'init', [ $this, 'register_cpt' ] );
        add_action( 'init', [ $this, 'register_block_template' ] );
        add_action( 'init', [ $this, 'maybe_add_missing_rewrite_rules' ], 99 );
        add_filter( 'template_include', [ $this, 'maybe_load_fallback_template' ] );
        add_filter( 'render_block_context', [ $this, 'inject_record_context' ] );
        add_action( 'add_option_' . SettingsService::CORE_SETTINGS_GENERAL_OPTION, [ self::class, 'on_settings_added' ], 10, 2 );
        add_action( 'update_option_' . SettingsService::CORE_SETTINGS_GENERAL_OPTION, [ self::class, 'maybe_refresh_rewrite_rules' ], 10, 2 );
        // WP's usort() in block-template.php fails when our slug is absent from $slug_priorities.
        // Strip our template from queries that don't explicitly request it.
        add_filter( 'get_block_templates', [ $this, 'remove_template_from_unrelated_queries' ], 999, 3 );
        add_filter( 'get_block_templates', [ $this, 'drop_missing_parts_from_templates' ], 1000, 3 );
        add_filter( 'get_block_template', [ $this, 'drop_missing_parts' ], 10, 3 );
    }

    /** @return RecordPage[] Agent, service, location; add-ons load before core, so not in creation order. */
    public static function all(): array {
        $order = array_flip( RecordPageSettings::TYPES );
        $pages = array_values( self::$instances );
        usort( $pages, fn( $a, $b ) => ( $order[ $a->type() ] ?? 99 ) <=> ( $order[ $b->type() ] ?? 99 ) );
        return $pages;
    }

    /** Off: the pages stay and keep syncing, but have no URL, sitemap entry or link. */
    public function enabled(): bool {
        return (bool) self::general_setting( $this->type() . '_page_enabled', false );
    }

    /** URL base of the pages. */
    public function slug(): string {
        return sanitize_title( self::general_setting( $this->type() . '_page_slug', 'bookster-' . $this->type() ) );
    }

    protected function template_slug(): string {
        return 'single-' . $this->post_type();
    }

    /**
     * @param string $key
     * @param mixed  $fallback
     * @return mixed
     */
    protected static function general_setting( string $key, $fallback ) {
        $general = array_replace_recursive(
            SettingsData::DEFAULT_GENERAL_SETTINGS,
            get_option( SettingsService::CORE_SETTINGS_GENERAL_OPTION, [] )
        );
        return $general[ $key ] ?? $fallback;
    }

    public function register_cpt() {
        $labels  = $this->labels();
        $enabled = $this->enabled();
        register_post_type(
            $this->post_type(),
            [
                'public'            => $enabled,
                'has_archive'       => false,
                'show_in_rest'      => $enabled,
                'show_in_menu'      => false,
                'show_in_nav_menus' => $enabled,
                'supports'          => [ 'title', 'editor', 'custom-fields' ],
                // Pages follow their records, so only those who manage the records may touch them, through REST too.
                'capabilities'      => self::capabilities(),
                'map_meta_cap'      => true,
                'rewrite'           => $enabled ? [
                    'slug'       => $this->slug(),
                    'with_front' => false,
                ] : false,
                'labels'            => [
                    'name'          => $labels['name'],
                    'singular_name' => $labels['singular_name'],
                ],
            ]
        );
    }

    /** @return array<string, string> Every primitive post cap, mapped to Bookster's records cap. */
    private static function capabilities(): array {
        $keys = [ 'edit_posts', 'edit_others_posts', 'edit_private_posts', 'edit_published_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_others_posts', 'delete_private_posts', 'delete_published_posts', 'create_posts' ];
        return array_fill_keys( $keys, Caps::MANAGE_SHOP_RECORDS_CAP );
    }

    /**
     * The post types were registered on `init` from the old settings; re-register them from the saved ones before
     * flushing, or a new slug or switch would only apply after the next flush.
     *
     * @param mixed $old_value
     * @param mixed $new_value
     */
    public static function maybe_refresh_rewrite_rules( $old_value, $new_value ) {
        $page_settings = function ( $value ) {
            $value = array_replace( SettingsData::DEFAULT_GENERAL_SETTINGS, (array) $value );
            $value = array_filter( $value, fn( $key ) => (bool) preg_match( '/_page_(enabled|slug)$/', $key ), ARRAY_FILTER_USE_KEY );
            ksort( $value );
            return $value;
        };
        $old           = $page_settings( $old_value );
        $new           = $page_settings( $new_value );
        if ( $old === $new ) {
            return;
        }
        foreach ( self::$instances as $page ) {
            $page->urls_cache = [];
            unregister_post_type( $page->post_type() );
            $page->register_cpt();
            $key = $page->type() . '_page_enabled';
            if ( ! empty( $new[ $key ] ) && empty( $old[ $key ] ) ) {
                // Pages are made on save and on plugin update; this catches records an update never reached.
                do_action( 'bookster_record_page_enabled', $page->type() );
            }
        }
        flush_rewrite_rules();
    }

    /**
     * Rules are flushed on activation and on a page setting change, never on a plugin update: a site that updated into
     * a page type served its pages as 404s until permalinks were saved again.
     */
    public function maybe_add_missing_rewrite_rules() {
        // Only visitors' pages 404.
        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ! $this->enabled() ) {
            return;
        }
        $rules = get_option( 'rewrite_rules' );
        // Plain permalinks keep no rules; WordPress rebuilds an empty option itself.
        if ( ! is_array( $rules ) || empty( $rules ) ) {
            return;
        }
        // At the start, or after a language prefix (`(en|fr)/`, `(?:en/)?`); `sales-agents/` isn't `agents/`.
        $pattern = '#(^|[/)])' . preg_quote( $this->slug(), '#' ) . '/#';
        foreach ( array_keys( $rules ) as $regex ) {
            if ( preg_match( $pattern, (string) $regex ) ) {
                return;
            }
        }
        // A plugin that filters our rules out would otherwise rebuild them on every request.
        $tried = 'bookster_rewrite_flush_' . $this->type();
        if ( get_transient( $tried ) ) {
            return;
        }
        set_transient( $tried, 1, DAY_IN_SECONDS );
        // Rebuilt by WordPress when the request is parsed, after every plugin added its rules; a flush here would
        // save the rules without those added later on `init`.
        delete_option( 'rewrite_rules' );
    }

    /**
     * @param string $option
     * @param mixed  $value
     */
    public static function on_settings_added( $option, $value ) {
        self::maybe_refresh_rewrite_rules( [], $value );
    }

    public static function is_record_page(): bool {
        foreach ( self::$instances as $page ) {
            if ( is_singular( $page->post_type() ) ) {
                return true;
            }
        }
        return false;
    }

    public function inject_record_context( array $context ): array {
        if ( is_singular( $this->post_type() ) ) {
            $record_id = (int) get_post_meta( get_the_ID(), $this->id_meta(), true );
            // A collection inside the page gives each item its own id; keep it.
            if ( $record_id && empty( $context[ $this->context_key() ] ) ) {
                $context[ $this->context_key() ] = $record_id;
            }
        }
        return $context;
    }

    public function maybe_load_fallback_template( string $template ): string {
        if ( ! is_singular( $this->post_type() ) || wp_is_block_theme() ) {
            return $template;
        }
        if ( locate_template( $this->template_slug() . '.php' ) ) {
            return $template;
        }
        $plugin_template = $this->classic_template_file();
        return file_exists( $plugin_template ) ? $plugin_template : $template;
    }

    public function register_block_template() {
        $template_file = $this->block_template_file();
        if ( ! $this->enabled() || ! file_exists( $template_file ) ) {
            return;
        }
        $labels = $this->labels();
        \register_block_template(
            'bookster//' . $this->template_slug(),
            [
                'title'       => $labels['template_title'],
                'description' => $labels['template_description'],
                'content'     => (string) file_get_contents( $template_file ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
                'post_types'  => [ $this->post_type() ],
            ]
        );
    }

    /**
     * @param \WP_Block_Template[] $templates
     * @param array                $query
     * @param string               $template_type
     * @return \WP_Block_Template[]
     */
    public function remove_template_from_unrelated_queries( array $templates, array $query, string $template_type ): array {
        if ( 'wp_template' !== $template_type ) {
            return $templates;
        }
        $slug    = $this->template_slug();
        $slug_in = $query['slug__in'] ?? [];
        if ( empty( $slug_in ) || in_array( $slug, $slug_in, true ) ) {
            return $templates;
        }
        return array_values( array_filter( $templates, fn( $t ) => $slug !== $t->slug ) );
    }

    /**
     * @param \WP_Block_Template[] $templates
     * @param array                $query
     * @param string               $template_type
     * @return \WP_Block_Template[]
     */
    public function drop_missing_parts_from_templates( array $templates, array $query, string $template_type ): array {
        return array_map( fn( $t ) => $this->drop_missing_parts( $t, $t->id, $template_type ), $templates );
    }

    /**
     * Our template asks for the theme's `header` and `footer` parts; a theme without them (Brandy prints its own) would
     * show "Template part has been deleted or is unavailable" in debug mode, so those parts are dropped. Templates the
     * merchant saved are left as they are.
     *
     * @param \WP_Block_Template|null $template
     * @param string                  $id
     * @param string                  $template_type
     * @return \WP_Block_Template|null
     */
    public function drop_missing_parts( $template, $id, $template_type ) {
        if ( 'wp_template' !== $template_type || ! $template || $this->template_slug() !== $template->slug || 'custom' === $template->source ) {
            return $template;
        }
        static $theme_has = [];
        foreach ( [ 'header', 'footer' ] as $part ) {
            $part_id = get_stylesheet() . '//' . $part;
            if ( ! isset( $theme_has[ $part_id ] ) ) {
                $theme_has[ $part_id ] = (bool) get_block_template( $part_id, 'wp_template_part' );
            }
            if ( ! $theme_has[ $part_id ] ) {
                $template->content = (string) preg_replace( '/<!-- wp:template-part \{"slug":"' . $part . '"[^}]*\} \/-->\s*/', '', $template->content );
            }
        }
        return $template;
    }

    /**
     * Null if the record has no published or draft page.
     *
     * @param int $record_id
     */
    public function url( int $record_id ): ?string {
        if ( ! $this->enabled() ) {
            return null;
        }
        $posts = get_posts(
            [
                'post_type'      => $this->post_type(),
                'posts_per_page' => 1,
                'post_status'    => [ 'publish', 'draft' ],
                'meta_key'       => $this->id_meta(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value'     => $record_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            ]
        );
        return empty( $posts ) ? null : get_permalink( $posts[0]->ID );
    }

    public function first_url(): ?string {
        if ( ! $this->enabled() ) {
            return null;
        }
        $posts = get_posts(
            [
                'post_type'      => $this->post_type(),
                'posts_per_page' => 1,
                'post_status'    => 'publish',
            ]
        );
        return empty( $posts ) ? null : get_permalink( $posts[0]->ID );
    }

    /**
     * Record id → pretty URL. Builds URLs by hand so draft posts don't return ?p=ID.
     *
     * @param string $post_status `any` for the admin; `publish` for links visitors follow.
     * @return array<int, string>
     */
    public function urls( string $post_status = 'any' ): array {
        if ( ! $this->enabled() ) {
            return [];
        }
        if ( isset( $this->urls_cache[ $post_status ] ) ) {
            return $this->urls_cache[ $post_status ];
        }
        $slug  = $this->slug();
        $posts = get_posts(
            [
                'post_type'      => $this->post_type(),
                'posts_per_page' => -1,
                'post_status'    => $post_status,
            ]
        );

        $urls = [];
        foreach ( $posts as $post ) {
            $record_id = (int) get_post_meta( $post->ID, $this->id_meta(), true );
            if ( $record_id && $post->post_name ) {
                $urls[ $record_id ] = home_url( '/' . $slug . '/' . $post->post_name . '/' );
            }
        }
        $this->urls_cache[ $post_status ] = $urls;
        return $urls;
    }

    /**
     * Null when visitors can't open the record's page.
     *
     * @param int $record_id
     */
    public function public_url( int $record_id ): ?string {
        return $this->urls( 'publish' )[ $record_id ] ?? null;
    }

    /**
     * Drawers read the page link from the record, so it follows renames without a reload.
     *
     * @param array[] $records REST rows.
     * @param string  $id_key  `agent_id`, `service_id` or `location_id`.
     * @return array[]
     */
    public function with_page_urls( array $records, string $id_key ): array {
        return array_map(
            function ( $record ) use ( $id_key ) {
                $record['page_url'] = $this->public_url( (int) ( $record[ $id_key ] ?? 0 ) );
                return $record;
            },
            $records
        );
    }

    /**
     * Creates the record's page, or brings it in line with the record: title, slug and status, out of the trash.
     *
     * @param int    $record_id
     * @param string $title
     * @param string $post_status `publish` or `draft`.
     */
    public function sync_page( int $record_id, string $title, string $post_status ) {
        $this->urls_cache = [];
        $post             = $this->find_post( $record_id );
        if ( ! $post ) {
            $this->create_page( $record_id, $title, $post_status );
            return;
        }

        if ( 'trash' === $post->post_status ) {
            wp_untrash_post( $post->ID );
        }

        wp_update_post(
            [
                'ID'          => $post->ID,
                'post_title'  => $title,
                'post_name'   => $this->unique_slug( $title, $post->ID ),
                'post_status' => $post_status,
            ]
        );
    }

    /**
     * WordPress makes slugs unique for published posts only, and `urls()` links drafts by slug too.
     *
     * @param string $title
     * @param int    $post_id 0 for a new page.
     */
    private function unique_slug( string $title, int $post_id ): string {
        return wp_unique_post_slug( sanitize_title( $title ), $post_id, 'publish', $this->post_type(), 0 );
    }

    /**
     * @param int    $record_id
     * @param string $post_status
     */
    public function set_page_status( int $record_id, string $post_status ) {
        $this->urls_cache = [];
        $post             = $this->find_post( $record_id );
        if ( $post ) {
            wp_update_post(
                [
                    'ID'          => $post->ID,
                    'post_status' => $post_status,
                ]
            );
        }
    }

    public function delete_page( int $record_id ) {
        $this->urls_cache = [];
        $post             = $this->find_post( $record_id );
        if ( $post ) {
            wp_delete_post( $post->ID, true );
        }
    }

    /**
     * Creates missing pages; a page left as publish or draft by an older status rule gets the current one.
     *
     * @param array<int, array{title: string, post_status: string}> $records Record id → title and status.
     */
    public function backfill( array $records ) {
        $this->urls_cache = [];
        foreach ( $records as $record_id => $record ) {
            $post = $this->find_post( (int) $record_id );
            if ( ! $post ) {
                $this->create_page( (int) $record_id, $record['title'], $record['post_status'] );
            } elseif ( in_array( $post->post_status, [ 'publish', 'draft' ], true ) && $post->post_status !== $record['post_status'] ) {
                wp_update_post(
                    [
                        'ID'          => $post->ID,
                        'post_status' => $record['post_status'],
                    ]
                );
            }
        }
    }

    /**
     * @param int    $record_id
     * @param string $title
     * @param string $post_status
     */
    private function create_page( int $record_id, string $title, string $post_status ) {
        $post_id = wp_insert_post(
            [
                'post_type'      => $this->post_type(),
                'post_title'     => $title,
                'post_name'      => $this->unique_slug( $title, 0 ),
                'post_status'    => $post_status,
                'comment_status' => 'closed',
            ]
        );

        if ( $post_id && ! is_wp_error( $post_id ) ) {
            update_post_meta( $post_id, $this->id_meta(), $record_id );
        }
    }

    private function find_post( int $record_id ): ?\WP_Post {
        $posts = get_posts(
            [
                'post_type'      => $this->post_type(),
                'posts_per_page' => 1,
                // 'any' excludes trash; a trashed page must still be found or the next save duplicates it.
                'post_status'    => [ 'any', 'trash' ],
                'meta_key'       => $this->id_meta(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value'     => $record_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            ]
        );

        return $posts[0] ?? null;
    }
}
