<?php
namespace Bookster\Engine\Blocks;

/**
 * Render of `bookster/gallery` and `bookster/social-links`. Each builds the core block tree
 * (Gallery of Images, Social Icons of Social Icon) and renders it, so theme styles, the image
 * lightbox and the social icons come from core.
 */
class RecordMediaBlocks {

    /**
     * @param array     $attributes
     * @param \WP_Block $block
     */
    public static function gallery( array $attributes, \WP_Block $block ): string {
        $record = RecordContext::record( $block );
        $ids    = $record && is_array( $record->gallery_ids ) ? array_map( 'intval', $record->gallery_ids ) : [];
        _prime_post_caches( $ids, false, true );

        $max    = (int) ( $attributes['maxItems'] ?? 0 );
        $images = [];
        foreach ( $ids as $id ) {
            $img = wp_get_attachment_image( $id, 'large', false, [ 'class' => "wp-image-$id" ] );
            if ( '' === $img ) {
                continue;
            }
            $html     = '<figure class="wp-block-image size-large">' . $img . '</figure>';
            $images[] = [
                'blockName'    => 'core/image',
                'attrs'        => array_filter(
                    [
                        'id'              => $id,
                        'sizeSlug'        => 'large',
                        'linkDestination' => 'none',
                        'lightbox'        => ! empty( $attributes['lightbox'] ) ? [ 'enabled' => true ] : null,
                    ]
                ),
                'innerBlocks'  => [],
                'innerHTML'    => $html,
                'innerContent' => [ $html ],
            ];
            if ( $max > 0 && count( $images ) >= $max ) {
                break;
            }
        }//end foreach
        if ( empty( $images ) ) {
            return '';
        }

        $columns = max( 1, (int) ( $attributes['columns'] ?? 3 ) );
        $open    = sprintf( '<figure class="wp-block-gallery has-nested-images columns-%d is-cropped">', $columns );
        $gallery = [
            'blockName'    => 'core/gallery',
            'attrs'        => [
                'columns'  => $columns,
                'linkTo'   => 'none',
                'sizeSlug' => 'large',
            ],
            'innerBlocks'  => $images,
            'innerHTML'    => $open . '</figure>',
            'innerContent' => array_merge( [ $open ], array_fill( 0, count( $images ), null ), [ '</figure>' ] ),
        ];

        return sprintf( '<div %1$s>%2$s</div>', get_block_wrapper_attributes(), render_block( $gallery ) );
    }

    /**
     * @param array     $attributes
     * @param \WP_Block $block
     */
    public static function social_links( array $attributes, \WP_Block $block ): string {
        $record = RecordContext::record( $block );
        $links  = $record && is_array( $record->social_links ) ? $record->social_links : [];

        $icons = [];
        foreach ( $links as $link ) {
            if ( empty( $link['service'] ) || empty( $link['url'] ) ) {
                continue;
            }
            $icons[] = [
                'blockName'    => 'core/social-link',
                'attrs'        => [
                    'service' => (string) $link['service'],
                    'url'     => (string) $link['url'],
                ],
                'innerBlocks'  => [],
                'innerHTML'    => '',
                'innerContent' => [],
            ];
        }
        if ( empty( $icons ) ) {
            return '';
        }

        // The block's style (Default / Logos only / Pill shape) is core Social Icons' style of the same name.
        $style = preg_match( '/\bis-style-(logos-only|pill-shape)\b/', $attributes['className'] ?? '', $match ) ? ' is-style-' . $match[1] : '';
        $open  = sprintf( '<ul class="wp-block-social-links%s">', $style );
        $list  = [
            'blockName'    => 'core/social-links',
            'attrs'        => [ 'openInNewTab' => true ],
            'innerBlocks'  => $icons,
            'innerHTML'    => $open . '</ul>',
            'innerContent' => array_merge( [ $open ], array_fill( 0, count( $icons ), null ), [ '</ul>' ] ),
        ];

        return sprintf( '<div %1$s>%2$s</div>', get_block_wrapper_attributes(), render_block( $list ) );
    }
}
