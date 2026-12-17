<?php
namespace Bookster\Features\Notice\Data\Items;

use Bookster\Features\Notice\Data\DataItem;
use Bookster\Features\Notice\Data\Field;

/** @parity none */
class SiteItem extends DataItem {

    public function id(): string {
        return 'site';
    }

    public function label(): string {
        return __( 'Site', 'bookster' );
    }

    public function fields(): array {
        return [
            new Field( 'title', Field::TEXT, __( 'WordPress Site Title', 'bookster' ) ),
            // An SMS has never filled these two, so saved SMS text that holds them stays as it is.
            new Field( 'link', Field::HTML, __( 'WordPress Site Address (URL)', 'bookster' ), [ 'email' ] ),
            new Field( 'credit', Field::HTML, __( 'Bookster Credit Link', 'bookster' ), [ 'email' ] ),
        ];
    }

    public function sample(): array {
        $title = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
        return [
            'title'  => $title,
            'link'   => [
                'text' => $title,
                'html' => '<a href="' . esc_url( home_url() ) . '" target="_blank">' . esc_html( $title ) . '</a>',
            ],
            'credit' => [
                'text' => 'Bookster',
                'html' => '<a href="https://wpbookster.com" target="_blank">Bookster</a>',
            ],
        ];
    }
}
