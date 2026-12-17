<?php
namespace Bookster\Engine\Blocks;

/**
 * Shared logic of the `*-collection` / `*-template` blocks (service, agent, location).
 */
class CollectionTemplate {

    /**
     * Hand-picked ids win, in their order; otherwise the first `$per_page` records.
     *
     * @template T of object
     * @param T[]    $records
     * @param string $id_key   Record property holding the id, e.g. `agent_id`.
     * @param int    $per_page 0 = no limit.
     * @param int[]  $ids      Empty = no hand-picked filter.
     * @return T[]
     */
    public static function pick( array $records, string $id_key, int $per_page, array $ids ): array {
        if ( ! empty( $ids ) ) {
            $by_id = [];
            foreach ( $records as $record ) {
                $by_id[ $record->$id_key ] = $record;
            }
            $picked = [];
            foreach ( $ids as $id ) {
                if ( isset( $by_id[ $id ] ) ) {
                    $picked[] = $by_id[ $id ];
                }
            }
            return $picked;
        }

        return $per_page > 0 ? array_slice( $records, 0, $per_page ) : $records;
    }

    /**
     * @param \WP_Block $block         The `*-template` block.
     * @param object[]  $records
     * @param string    $id_key        Record property holding the id.
     * @param string    $context_key   e.g. `bookster/agentId`.
     * @param string    $query_id
     * @param array     $wrapper_attrs Extra attributes for the `<ul>`.
     */
    public static function render( \WP_Block $block, array $records, string $id_key, string $context_key, string $query_id, array $wrapper_attrs = [] ): string {
        $display_layout = $block->context['bookster/displayLayout'] ?? [];

        $layout_class           = ( $display_layout['layout'] ?? '' ) === 'grid'
            ? 'grid-views columns-' . (int) ( $display_layout['columns'] ?? 3 )
            : 'list-views';
        $wrapper_attrs['class'] = trim( $layout_class . ' ' . ( $wrapper_attrs['class'] ?? '' ) );

        $gap_style = self::gap_style( $block->context['bookster/collectionStyle']['spacing']['blockGap'] ?? null );
        if ( '' !== $gap_style ) {
            $wrapper_attrs['style'] = trim( $gap_style . ' ' . ( $wrapper_attrs['style'] ?? '' ) );
        }

        $block_instance              = $block->parsed_block;
        $block_instance['blockName'] = 'core/null';

        $items = '';
        foreach ( $records as $record ) {
            // The template's own context goes on, so a service card inside a Single Agent still books that agent.
            $item   = new \WP_Block(
                $block_instance,
                array_merge(
                    $block->context,
                    [
                        $context_key         => $record->$id_key,
                        'bookster/recordKey' => $context_key,
                        'bookster/queryId'   => $query_id,
                    ]
                )
            );
            $items .= '<li>' . $item->render( [ 'dynamic' => false ] ) . '</li>';
        }

        return sprintf( '<ul %1$s>%2$s</ul>', get_block_wrapper_attributes( $wrapper_attrs ), $items );
    }

    /**
     * The collection's Block spacing as the CSS vars the template's grid reads.
     * Mirrored in `common/collection/blockGap.ts`.
     *
     * @param mixed $block_gap A string for both axes, or `{top, left}` = row / column gap.
     */
    private static function gap_style( $block_gap ): string {
        $row    = self::gap_value( is_array( $block_gap ) ? ( $block_gap['top'] ?? null ) : $block_gap );
        $column = self::gap_value( is_array( $block_gap ) ? ( $block_gap['left'] ?? null ) : $block_gap );

        $style = '';
        if ( null !== $row ) {
            $style .= "--bookster-row-gap:{$row};";
        }
        if ( null !== $column ) {
            $style .= "--bookster-column-gap:{$column};";
        }
        return $style;
    }

    /**
     * `var:preset|spacing|50` or a plain CSS length; anything else is dropped, since it lands in a style attribute.
     *
     * @param mixed $value
     */
    private static function gap_value( $value ): ?string {
        if ( ! is_string( $value ) ) {
            return null;
        }
        if ( preg_match( '/^var:preset\|spacing\|([a-z0-9-]+)$/D', $value, $matches ) ) {
            return "var(--wp--preset--spacing--{$matches[1]})";
        }
        return preg_match( '/^(0|\d*\.?\d+(px|em|rem|%|vw|vh|vmin|vmax|ch|ex))$/D', $value ) ? $value : null;
    }
}
