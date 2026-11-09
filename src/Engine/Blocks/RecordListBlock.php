<?php
namespace Bookster\Engine\Blocks;

/**
 * Render of the list field blocks (`bookster/tags`, `bookster/badges`, `bookster/highlights`).
 * Mirrors `apps/blocks/src/common/record/RecordListEdit.tsx`.
 */
class RecordListBlock {

    /**
     * Chip and List styles are a `<ul>`; the Text style is one line joined by the separator.
     *
     * @param array     $attributes
     * @param \WP_Block $block
     * @param string    $field
     * @param string    $default_style `chip`, `text` or `list`: the style when none is chosen (it adds no class).
     */
    public static function render( array $attributes, \WP_Block $block, string $field, string $default_style = 'chip' ): string {
        $items = RecordContext::items( $block, $field );
        if ( empty( $items ) ) {
            return '';
        }

        $max  = (int) ( $attributes['maxItems'] ?? 0 );
        $more = $max > 0 && count( $items ) > $max ? count( $items ) - $max : 0;
        if ( $more ) {
            $items = array_slice( $items, 0, $max );
        }

        $style = preg_match( '/\bis-style-(chip|text|list)\b/', $attributes['className'] ?? '', $match ) ? $match[1] : $default_style;

        if ( 'text' === $style ) {
            $text = implode( $attributes['separator'] ?? ', ', $items ) . ( $more ? " +$more" : '' );
            return sprintf(
                '<p %1$s>%2$s%3$s%4$s</p>',
                get_block_wrapper_attributes(),
                esc_html( $attributes['prefix'] ?? '' ),
                esc_html( $text ),
                esc_html( $attributes['suffix'] ?? '' )
            );
        }

        $item_style = self::item_border_style( $attributes );
        $html       = '';
        foreach ( $items as $item ) {
            $html .= sprintf( '<li class="bookster-record-list__item"%1$s>%2$s</li>', $item_style, esc_html( $item ) );
        }
        if ( $more ) {
            $html .= sprintf( '<li class="bookster-record-list__item bookster-record-list__more"%1$s>+%2$d</li>', $item_style, $more );
        }

        return sprintf( '<ul %1$s>%2$s</ul>', get_block_wrapper_attributes( [ 'class' => "bookster-record-list is-style-$style" ] ), $html );
    }

    /**
     * Border controls style each chip, not the list.
     *
     * @param array $attributes
     */
    private static function item_border_style( array $attributes ): string {
        $border = $attributes['style']['border'] ?? [];
        if ( ! empty( $attributes['borderColor'] ) ) {
            $border['color'] = 'var:preset|color|' . $attributes['borderColor'];
        }
        $styles = wp_style_engine_get_styles( [ 'border' => $border ] );
        return empty( $styles['css'] ) ? '' : sprintf( ' style="%s"', esc_attr( $styles['css'] ) );
    }
}
