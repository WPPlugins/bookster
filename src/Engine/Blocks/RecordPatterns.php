<?php
namespace Bookster\Engine\Blocks;

use Bookster\Features\Utils\SingletonTrait;

/**
 * Shared record patterns (Card and Details per record type) in the `bookster` category, on every site. Core registers
 * `patterns/`; an add-on registers its own folder through register_dir().
 *
 * @method static RecordPatterns get_instance()
 */
class RecordPatterns {
    use SingletonTrait;

    private const HEADERS = [
        'title'         => 'Title',
        'slug'          => 'Slug',
        'description'   => 'Description',
        'categories'    => 'Categories',
        'keywords'      => 'Keywords',
        'blockTypes'    => 'Block Types',
        'viewportWidth' => 'Viewport Width',
    ];

    protected function __construct() {
        add_action( 'init', [ $this, 'register_category' ] );
        add_action( 'init', [ $this, 'register_block_styles' ] );
        add_filter( 'render_block_core/button', [ $this, 'text_link_markup' ], 10, 2 );
        add_filter( 'render_block_core/group', [ $this, 'hide_empty_agents_section' ], 10, 2 );
        // After every block type is registered, so register_dir() sees which ones exist.
        add_action( 'init', [ $this, 'register_core_patterns' ], 20 );
    }

    public function register_category() {
        register_block_pattern_category( 'bookster', [ 'label' => __( 'Bookster', 'bookster' ) ] );
    }

    /**
     * Card patterns put badges over the image; a record without an image leaves them in the flow, above the name.
     * Chips the merchant has not colored are white, so they read over a photo; themes without `base` / `contrast`
     * presets (most besides the Twenty Twenty-* family) get the fallback. The `.wp-block-group` prefix outweighs the
     * editor's `position:relative` on every block.
     */
    public function register_block_styles() {
        $badges = '.wp-block-group.is-style-bookster-media:has(>.wp-block-image)>.wp-block-bookster-badges';
        register_block_style(
            'core/group',
            [
                'name'         => 'bookster-media',
                'label'        => __( 'Badges over media', 'bookster' ),
                'inline_style' => '.wp-block-group.is-style-bookster-media{position:relative}'
                    . "$badges{position:absolute;z-index:1;top:var(--wp--preset--spacing--20,.5rem);inset-inline-start:var(--wp--preset--spacing--20,.5rem);margin:0}"
                    . "$badges:not(.has-background) .bookster-record-list__item{background:var(--wp--preset--color--base,#fff)}"
                    . "$badges:not(.has-text-color) .bookster-record-list__item{color:var(--wp--preset--color--contrast,#111)}",
            ]
        );

        wp_register_style( 'bookster-record-link', BOOKSTER_PLUGIN_URL . 'assets/css/record-link.css', [], BOOKSTER_VERSION );
        register_block_style(
            'core/button',
            [
                'name'         => 'bookster-link',
                'label'        => __( 'Text link', 'bookster' ),
                'style_handle' => 'bookster-record-link',
            ]
        );
    }

    /**
     * A section marked for it goes away, heading included, when its agent list rendered nothing.
     *
     * @param string $content
     * @param array  $block
     */
    public function hide_empty_agents_section( $content, $block ): string {
        $content = (string) $content;
        if ( false === strpos( $block['attrs']['className'] ?? '', 'bookster-service-agents' ) ) {
            return $content;
        }
        return false === strpos( $content, 'wp-block-bookster-agent-template' ) ? '' : $content;
    }

    /**
     * @param string $content
     * @param array  $block
     */
    public function text_link_markup( $content, $block ): string {
        $content = (string) $content;
        if ( false === strpos( $block['attrs']['className'] ?? '', 'is-style-bookster-link' ) ) {
            return $content;
        }
        $tags = new \WP_HTML_Tag_Processor( $content );
        if ( ! $tags->next_tag( 'a' ) ) {
            return $content;
        }
        $tags->remove_class( 'wp-block-button__link' );
        $tags->remove_class( 'wp-element-button' );
        $tags->add_class( 'bookster-link' );
        // Block themes render the template before `wp_enqueue_scripts`, where core hooks its on-render enqueue of
        // block style stylesheets, so that hook misses blocks in the template.
        wp_enqueue_style( 'bookster-record-link' );
        return $tags->get_updated_html();
    }

    public function register_core_patterns() {
        $this->register_dir( BOOKSTER_PLUGIN_PATH . 'patterns' );
    }

    /**
     * Registers each `*.php` file in `$dir`, read like a theme's `patterns/` file. A pattern whose `Block Types` names a
     * block this site lacks (Agent Collection on Free) is skipped. Call on `init` at priority 20 or later.
     *
     * @param string $dir
     */
    public function register_dir( string $dir ): void {
        $registry = \WP_Block_Type_Registry::get_instance();
        $files    = glob( trailingslashit( $dir ) . '*.php' );
        foreach ( $files ? $files : [] as $file ) {
            $data = get_file_data( $file, self::HEADERS );
            if ( empty( $data['slug'] ) || empty( $data['title'] ) ) {
                continue;
            }

            $block_types = self::list( $data['blockTypes'] );
            foreach ( $block_types as $block_type ) {
                if ( ! $registry->is_registered( $block_type ) ) {
                    continue 2;
                }
            }

            $content = self::render_file( $file );

            $pattern = [
                'title'       => $data['title'],
                'description' => $data['description'],
                'categories'  => self::list( $data['categories'] ),
                'keywords'    => self::list( $data['keywords'] ),
                'blockTypes'  => $block_types,
                'content'     => $content,
            ];
            if ( $data['viewportWidth'] ) {
                $pattern['viewportWidth'] = (int) $data['viewportWidth'];
            }
            register_block_pattern( $data['slug'], $pattern );
        }//end foreach
    }

    /**
     * Serialized `bookster/booking-button` with a translated label, matching the block's save() so the editor
     * accepts it. With `$label` the button shows the record's Booking label ("Book Haircut", or the name for a card
     * title); `$text` is what the editor shows before WordPress 6.9.
     *
     * @param string                      $text
     * @param array{0: string, 1: string} $label   Binding source and format, e.g. `[ 'bookster/service', 'book' ]`.
     * @param array                       $options `heading_level` (2–6) and `class_name`, e.g. `is-style-text`.
     */
    public static function booking_button( string $text, array $label = [], array $options = [] ): string {
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP;
        // Same classes as save.js: a Text-style button skips the theme's button classes.
        $is_text = (bool) preg_match( '/(^|\s)is-style-text(\s|$)/', (string) ( $options['class_name'] ?? '' ) );
        $class   = $is_text ? 'bookster-booking-button__text' : 'wp-block-button__link wp-element-button';
        $heading = (int) ( $options['heading_level'] ?? 0 );
        $heading = $heading >= 2 && $heading <= 6 ? $heading : 0;
        $props   = wp_json_encode(
            [
                'className' => $class,
                'style'     => new \stdClass(),
                'children'  => $text,
            ],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        $attrs = [ 'text' => $text ];
        if ( ! empty( $options['class_name'] ) ) {
            $attrs['className'] = $options['class_name'];
        }
        if ( $heading ) {
            $attrs['headingLevel'] = $heading;
        }
        if ( $label ) {
            $args              = [
                'key'    => 'book_label',
                'format' => $label[1],
            ];
            $attrs['metadata'] = [
                'bindings' => [
                    'text' => [
                        'source' => $label[0],
                        'args'   => $args,
                    ],
                ],
            ];
        }
        // Core's serializer escapes `--` too: it would end the block comment.
        $attrs = str_replace( '--', '\\u002d\\u002d', wp_json_encode( $attrs, $flags ) );

        $button = '<button type="button" class="' . $class . '">' . esc_html( $text ) . '</button>';
        if ( $heading ) {
            $button = sprintf( '<h%1$d class="bookster-booking-button__heading">%2$s</h%1$d>', $heading, $button );
        }
        $wrapper_class = trim( 'wp-block-bookster-booking-button wp-block-button ' . ( $options['class_name'] ?? '' ) );

        return '<!-- wp:bookster/booking-button ' . $attrs . ' -->'
            . '<div class="wp-block-buttons"><div class="' . esc_attr( $wrapper_class ) . '" data-button-props="' . esc_attr( $props ) . '"'
            . ( $heading ? ' data-heading-level="' . $heading . '"' : '' ) . '>'
            . $button . '</div></div>'
            . '<!-- /wp:bookster/booking-button -->';
    }

    /**
     * Own scope per file, so variables a pattern sets for its parts do not reach the next pattern.
     *
     * @param string $file
     */
    private static function render_file( string $file ): string {
        ob_start();
        include $file;
        return (string) ob_get_clean();
    }

    /**
     * @param string $header Comma-separated header value.
     * @return string[]
     */
    private static function list( string $header ): array {
        return array_values( array_filter( array_map( 'trim', explode( ',', $header ) ), 'strlen' ) );
    }
}
