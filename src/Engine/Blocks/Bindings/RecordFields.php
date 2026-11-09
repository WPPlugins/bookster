<?php
namespace Bookster\Engine\Blocks\Bindings;

use Bookster\Features\AgentBookingPage;
use Bookster\Features\Format\FieldFormat;
use Bookster\Features\RecordPages\ServicePage;
use Bookster\Services\QueryCacheService;
use Bookster\Services\SettingsService;

/**
 * Field values of the `bookster/service` and `bookster/agent` binding sources.
 * Keys and formats match `apps/blocks/src/bindings/fields.ts`.
 */
class RecordFields {

    /** @var array<int, string>|null */
    private static $agent_page_urls = null;

    /** @var array<int, string>|null */
    private static $service_page_urls = null;

    /**
     * @param string      $key
     * @param array       $args
     * @param int         $service_id
     * @param string|null $query_id
     * @param string      $attribute
     */
    public static function service( string $key, array $args, int $service_id, $query_id, string $attribute = 'content' ): string {
        $service = QueryCacheService::get_instance()->get_service( $service_id, $query_id );
        if ( ! $service ) {
            return '';
        }

        switch ( $key ) {
            case 'name':
                return self::text( $service->name, $attribute );
            case 'tagline':
                return self::text( (string) $service->tagline, $attribute );
            case 'description':
                return self::text( (string) $service->description, $attribute );
            case 'price':
                return self::price( (string) $service->price, $service->compare_at_price, $args['format'] ?? 'currency', $attribute );
            case 'duration':
                return self::text( FieldFormat::duration( (int) $service->duration, $args['format'] ?? 'auto' ), $attribute );
            case 'category':
                $category = QueryCacheService::get_instance()->get_service_category( (int) $service->service_category_id );
                return $category ? self::text( (string) $category->name, $attribute ) : '';
            case 'image':
                return $service->cover_id ? (string) wp_get_attachment_image_url( $service->cover_id, 'large' ) : '';
            case 'page_url':
                if ( null === self::$service_page_urls ) {
                    self::$service_page_urls = ServicePage::get_instance()->urls( 'publish' );
                }
                return (string) ( self::$service_page_urls[ $service_id ] ?? '' );
            case 'book_label':
                return self::text( self::book_label( (string) $service->name, $args['format'] ?? 'book' ), $attribute );
        }//end switch
        return '';
    }

    /**
     * @param string      $key
     * @param array       $args
     * @param int         $agent_id
     * @param string|null $query_id
     * @param string      $attribute
     */
    public static function agent( string $key, array $args, int $agent_id, $query_id, string $attribute = 'content' ): string {
        $agent = QueryCacheService::get_instance()->get_agent( $agent_id, $query_id );
        if ( ! $agent ) {
            return '';
        }

        switch ( $key ) {
            case 'name':
                return self::text( trim( $agent->first_name . ' ' . $agent->last_name ), $attribute );
            case 'job_title':
                return self::text( (string) $agent->job_title, $attribute );
            case 'bio':
                return self::text( (string) $agent->bio, $attribute );
            case 'photo':
                return $agent->avatar_id ? (string) wp_get_attachment_image_url( $agent->avatar_id, 'medium_large' ) : '';
            case 'profile_url':
                if ( null === self::$agent_page_urls ) {
                    self::$agent_page_urls = AgentBookingPage::get_all_agent_page_urls( 'publish' );
                }
                return (string) ( self::$agent_page_urls[ $agent_id ] ?? '' );
            case 'book_label':
                return self::text( self::book_label( (string) $agent->first_name, $args['format'] ?? 'book_with' ), $attribute );
        }
        return '';
    }

    /**
     * Booking button label from a record name; same strings as `bookLabel()` in `apps/blocks/src/bindings/fields.ts`.
     *
     * @param string $name
     * @param string $format `book` (Book Haircut), `book_with` (Book with Emma) or `name`.
     */
    public static function book_label( string $name, string $format ): string {
        if ( '' === $name || 'name' === $format ) {
            return $name;
        }
        if ( 'book_with' === $format ) {
            /* translators: %s: agent first name */
            return sprintf( __( 'Book with %s', 'bookster' ), $name );
        }
        /* translators: %s: service name or agent first name */
        return sprintf( __( 'Book %s', 'bookster' ), $name );
    }

    /**
     * @param string      $price
     * @param string|null $compare_at
     * @param string      $format `currency`, `plain` or `compare`.
     * @param string      $attribute
     */
    private static function price( string $price, $compare_at, string $format, string $attribute ): string {
        $settings = SettingsService::get_instance()->get_public_data()['paymentSettings'];
        if ( 'compare' === $format ) {
            return FieldFormat::compare_price( $price, $compare_at, $settings );
        }
        return self::text( 'plain' === $format ? FieldFormat::amount( $price, $settings ) : FieldFormat::price( $price, $settings ), $attribute );
    }

    /**
     * @param string $text
     * @param string $attribute Core escapes attribute values itself; rich-text `content` and a button's `text` are markup.
     */
    public static function text( string $text, string $attribute ): string {
        return in_array( $attribute, [ 'content', 'text' ], true ) ? esc_html( $text ) : $text;
    }
}
