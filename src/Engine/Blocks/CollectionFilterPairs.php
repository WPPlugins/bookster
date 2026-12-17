<?php
namespace Bookster\Engine\Blocks;

use Bookster\Features\Utils\SingletonTrait;

/**
 * What a Service Collection Filter needs from the Service Collection sharing its query id. The two are siblings, so
 * no block context links them, and the filter usually renders first. So the collections are noted before they render:
 * those inside each block about to render, those at the top of the post content, and those in a synced pattern.
 *
 * @method static CollectionFilterPairs get_instance()
 */
class CollectionFilterPairs {
    use SingletonTrait;

    /** @var array<string, bool> Query id → hand-picked. */
    private $hand_picked = [];

    protected function __construct() {
        add_filter( 'render_block_data', [ $this, 'note_collections' ] );
        // Before do_blocks() at 9: top-level blocks of the content have no parent block to scan.
        add_filter( 'the_content', [ $this, 'note_content_collections' ], 8 );
    }

    /**
     * @param array $parsed_block
     * @return array
     */
    public function note_collections( $parsed_block ) {
        if ( ! empty( $parsed_block['innerBlocks'] ) ) {
            $this->scan( $parsed_block['innerBlocks'] );
        }
        if ( 'core/block' === ( $parsed_block['blockName'] ?? '' ) && ! empty( $parsed_block['attrs']['ref'] ) ) {
            $this->scan_content( (string) get_post_field( 'post_content', (int) $parsed_block['attrs']['ref'] ) );
        }
        return $parsed_block;
    }

    /**
     * @param string $content
     * @return string
     */
    public function note_content_collections( $content ) {
        $this->scan_content( (string) $content );
        return $content;
    }

    private function scan_content( string $content ) {
        if ( false !== strpos( $content, 'wp:bookster/service-collection ' ) ) {
            $this->scan( parse_blocks( $content ) );
        }
    }

    /** @param array[] $blocks */
    private function scan( array $blocks ) {
        foreach ( $blocks as $block ) {
            if ( 'bookster/service-collection' === ( $block['blockName'] ?? '' ) ) {
                $attrs = $block['attrs'] ?? [];
                // Same rule as QueryCacheService::get_services(): picked ids override every other filter.
                $this->hand_picked[ (string) ( $attrs['queryId'] ?? 'services-0' ) ] = ! empty( $attrs['serviceIds'] );
            }
            if ( ! empty( $block['innerBlocks'] ) ) {
                $this->scan( $block['innerBlocks'] );
            }
        }
    }

    /**
     * The query id the filter's pills should drive. A filter added in the editor before it learned to copy its
     * collection's id keeps the default `services-0`, while the collection got its own; with one collection on the
     * page, that one is meant.
     *
     * @param string $query_id
     */
    public function paired_query_id( string $query_id ): string {
        if ( isset( $this->hand_picked[ $query_id ] ) || 1 !== count( $this->hand_picked ) ) {
            return $query_id;
        }
        return (string) array_key_first( $this->hand_picked );
    }

    /**
     * A hand-picked collection ignores the category, so its pills would do nothing.
     *
     * @param string $query_id
     */
    public function is_hand_picked( string $query_id ): bool {
        return $this->hand_picked[ $query_id ] ?? false;
    }
}
