<?php

namespace Bookster\Sites;

use Bookster\Services\SettingsService;

/**
 * A template's header nav, drawn in its Figma header. One list feeds both headers: the Header Builder
 * one (Brandy) reads the classic Primary menu built here, the block one (`parts/header.html`, Brandy
 * Pure) loops `nav_links()`.
 */
trait NicheNav {

    /**
     * Label and target: `/` for the home page, `#section` for a section of the home page, or a full URL.
     *
     * @return array<array{0: string, 1: string}>
     */
    abstract protected static function nav_items(): array;

    /** The design has no account control in its header, so "My bookings" closes the menu. */
    protected static function nav_has_bookings_link(): bool {
        return false;
    }

    /**
     * Sections link through the home URL, so the nav works from every page, not only the home page.
     *
     * @return array<array{0: string, 1: string}> Label and URL.
     */
    public static function nav_links(): array {
        $links = static::section_links();
        $page  = static::bookings_page_id();
        if ( null !== $page ) {
            $links[] = [ __( 'My bookings', 'bookster' ), (string) get_permalink( $page ) ];
        }
        return $links;
    }

    public static function get_primary_menu() {
        $menu_items = [];
        foreach ( static::section_links() as [ $label, $url ] ) {
            $menu_items[] = [
                'title'  => $label,
                'status' => 'publish',
                'url'    => $url,
            ];
        }

        $page = static::bookings_page_id();
        if ( null !== $page ) {
            $menu_items[] = [
                'title'       => __( 'My bookings', 'bookster' ),
                'status'      => 'publish',
                'object_id'   => $page,
                'item_object' => 'page',
                'item_type'   => 'post_type',
            ];
        }

        return [
            'name'      => __( 'Primary menu', 'bookster' ),
            'locations' => [ 'primary-menu', 'header-menu-1' ],
            'items'     => $menu_items,
        ];
    }

    /** @return array<array{0: string, 1: string}> Label and URL. */
    private static function section_links(): array {
        $links = [];
        foreach ( static::nav_items() as [ $label, $target ] ) {
            if ( '/' === $target ) {
                $target = home_url( '/' );
            } elseif ( str_starts_with( $target, '#' ) ) {
                $target = home_url( '/' . $target );
            }
            $links[] = [ $label, $target ];
        }
        return $links;
    }

    private static function bookings_page_id(): ?int {
        if ( ! static::nav_has_bookings_link() ) {
            return null;
        }
        $page = SettingsService::get_instance()->get_permissions_settings()['customer_dashboard_page_id'];
        return null === $page ? null : (int) $page;
    }

    /**
     * WordPress marks a custom link current when its URL minus the `#section` is the page's URL, so on
     * the home page every section link lights up with Home. Brandy's menu walker reads `current`, not
     * the classes, and underlines the first current item. Section links are never current; a page link
     * such as My bookings still is, on its own page.
     *
     * @param \WP_Post[] $items
     * @return \WP_Post[]
     */
    public static function unmark_section_links( $items ) {
        $home_sections = home_url( '/#' );
        foreach ( $items as $item ) {
            if ( 'custom' === ( $item->type ?? '' ) && str_starts_with( (string) $item->url, $home_sections ) ) {
                $item->current = false;
                $item->classes = array_diff( (array) $item->classes, [ 'current-menu-item', 'current_page_item' ] );
            }
        }
        return $items;
    }
}
