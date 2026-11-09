<?php
namespace Bookster\Engine\Blocks\Bindings;

use Bookster\Features\Utils\SingletonTrait;

/**
 * Block bindings for Bookster records. Core registers `bookster/service` and `bookster/agent`;
 * the Location add-on registers `bookster/location` through register().
 *
 * A source reads the record id from the context its collection, template or single block provides.
 *
 * @method static RecordBindings get_instance()
 */
class RecordBindings {
    use SingletonTrait;

    /** @var array<string, array{id_context: string, resolve: callable}> */
    private $sources = [];

    /**
     * Values core already resolved for a block, so the empty check below does not resolve them again.
     *
     * @var array<int, array<string, ?string>> spl_object_id( WP_Block ) => attribute => value
     */
    private $resolved = [];

    protected function __construct() {
        add_action( 'init', [ $this, 'register_core_sources' ] );
        add_action( 'init', [ $this, 'register_block_styles' ] );
        add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor_script' ] );
        add_filter( 'render_block', [ $this, 'hide_empty_bound_block' ], 10, 3 );
        add_filter( 'render_block_core/buttons', [ $this, 'hide_empty_buttons' ], 10, 2 );
        // WordPress 6.9+; older versions never call it, so the button keeps its typed label.
        add_filter( 'block_bindings_supported_attributes_bookster/booking-button', [ $this, 'booking_button_bindable_attributes' ] );
    }

    /**
     * The booking button's label can show a record field ("Book Haircut").
     *
     * @param string[] $attributes
     * @return string[]
     */
    public function booking_button_bindable_attributes( $attributes ) {
        return array_values( array_unique( array_merge( (array) $attributes, [ 'text' ] ) ) );
    }

    public function register_core_sources() {
        $this->register( 'bookster/service', __( 'Bookster Service', 'bookster' ), 'bookster/serviceId', [ RecordFields::class, 'service' ] );
        $this->register( 'bookster/agent', __( 'Bookster Agent', 'bookster' ), 'bookster/agentId', [ RecordFields::class, 'agent' ] );
    }

    /**
     * @param string   $name       Source name, e.g. `bookster/location`.
     * @param string   $label
     * @param string   $id_context Context key holding the record id, e.g. `bookster/locationId`.
     * @param callable $resolve    fn( string $key, array $args, int $id, ?string $query_id, string $attribute ): string. '' when there is
     *                             nothing to show. Text bound to `content` is HTML-escaped by the resolver; attributes such as `alt`
     *                             are escaped by core.
     */
    public function register( string $name, string $label, string $id_context, callable $resolve ): void {
        $this->sources[ $name ] = [
            'id_context' => $id_context,
            'resolve'    => $resolve,
        ];

        register_block_bindings_source(
            $name,
            [
                'label'              => $label,
                'uses_context'       => [ $id_context, 'bookster/queryId' ],
                'get_value_callback' => function ( array $args, \WP_Block $block, string $attribute ) use ( $name ) {
                    $value = $this->value( $name, $args, $block->context, $attribute );
                    $this->resolved[ spl_object_id( $block ) ][ $attribute ] = $value;
                    return $value;
                },
            ]
        );
    }

    /**
     * Null outside a Bookster record block, so the block keeps its saved content.
     *
     * @param string $name
     * @param array  $args
     * @param array  $context
     * @param string $attribute
     */
    private function value( string $name, array $args, array $context, string $attribute ): ?string {
        $source = $this->sources[ $name ];
        $id     = (int) ( $context[ $source['id_context'] ] ?? 0 );
        if ( ! $id || empty( $args['key'] ) ) {
            return null;
        }
        return (string) call_user_func( $source['resolve'], (string) $args['key'], $args, $id, $context['bookster/queryId'] ?? null, $attribute );
    }

    /**
     * Core leaves an empty `<p>`, `<h2>` or `<a>` when a bound value is empty; drop the block when its main bound value
     * (text for paragraph / heading, URL for image / button) is empty. An image keeps its `alt`, so `alt` alone never
     * keeps it.
     *
     * @param string         $content
     * @param array          $parsed_block
     * @param \WP_Block|null $instance
     */
    public function hide_empty_bound_block( $content, $parsed_block, $instance = null ) {
        $bindings = $parsed_block['attrs']['metadata']['bindings'] ?? [];
        if ( empty( $bindings ) || ! is_array( $bindings ) || ! $instance instanceof \WP_Block ) {
            return $content;
        }

        // Read and drop what core resolved first: a block that returns early below (a booking button binds only its
        // `text`) must not leave an entry a later block could inherit through a reused object id.
        $resolved = $this->resolved[ spl_object_id( $instance ) ] ?? [];
        unset( $this->resolved[ spl_object_id( $instance ) ] );

        $attribute = isset( $bindings['content'] ) ? 'content' : 'url';
        $binding   = $bindings[ $attribute ] ?? null;
        $name      = $binding['source'] ?? '';
        if ( ! isset( $this->sources[ $name ] ) ) {
            return $content;
        }
        $value = array_key_exists( $attribute, $resolved )
            ? $resolved[ $attribute ]
            : $this->value( $name, (array) ( $binding['args'] ?? [] ), $instance->context, $attribute );

        return null !== $value && '' === trim( $value ) ? '' : $content;
    }

    /**
     * A Buttons block whose Bookster-bound buttons all dropped out would stay as an empty wrapper, and in a flex card
     * it still takes a gap.
     *
     * @param string $content
     * @param array  $parsed_block
     */
    public function hide_empty_buttons( $content, $parsed_block ): string {
        $content = (string) $content;
        if ( preg_match( '/<(a|button)\b/i', $content ) ) {
            return $content;
        }
        foreach ( $parsed_block['innerBlocks'] ?? [] as $inner ) {
            foreach ( (array) ( $inner['attrs']['metadata']['bindings'] ?? [] ) as $binding ) {
                if ( isset( $this->sources[ $binding['source'] ?? '' ] ) ) {
                    return '';
                }
            }
        }
        return $content;
    }

    public function register_block_styles() {
        foreach ( [ 2, 3 ] as $lines ) {
            register_block_style(
                'core/paragraph',
                [
                    'name'         => "bookster-clamp-$lines",
                    /* translators: %d: number of lines */
                    'label'        => sprintf( __( 'Clamp %d lines', 'bookster' ), $lines ),
                    'inline_style' => "p.is-style-bookster-clamp-$lines{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:$lines;overflow:hidden}",
                ]
            );
        }
    }

    public function enqueue_editor_script() {
        $asset_path = BOOKSTER_PLUGIN_PATH . 'assets/dist/blocks/bindings/index.asset.php';
        if ( ! file_exists( $asset_path ) ) {
            return;
        }
        $asset = require $asset_path;
        wp_enqueue_script(
            'bookster-block-bindings',
            BOOKSTER_PLUGIN_URL . 'assets/dist/blocks/bindings/index.js',
            $asset['dependencies'],
            $asset['version'],
            true
        );
        wp_set_script_translations( 'bookster-block-bindings', 'bookster', BOOKSTER_PLUGIN_PATH . 'languages' );
    }
}
