<?php
namespace Bookster\Features\Utils;

use Bookster\Features\Errors\InvalidArgumentException;

/**
 * One page of a list read: `page` and `per_page` in, `limit` and `offset` out.
 * There is no unlimited value: a request with neither reads page 1 at the default size.
 */
final class QueryLimit {

    public const DEFAULT_PER_PAGE = 50;
    public const MAX_PER_PAGE     = 200;

    /**
     * REST `args` for a paged route. Values are checked again in from_request(), which also serves routes without these args.
     *
     * @return array
     */
    public static function rest_args(): array {
        return [
            'page'     => [
                'type'     => 'integer',
                'required' => false,
                'minimum'  => 1,
            ],
            'per_page' => [
                'type'     => 'integer',
                'required' => false,
                'minimum'  => 1,
                'maximum'  => self::MAX_PER_PAGE,
            ],
        ];
    }

    /**
     * @param \WP_REST_Request $request
     * @return array{limit: int, offset: int}
     * @throws InvalidArgumentException When `page` or `per_page` is not a whole number in range.
     */
    public static function from_request( \WP_REST_Request $request ): array {
        return self::page_args( $request->get_param( 'page' ), $request->get_param( 'per_page' ) );
    }

    /**
     * @param mixed $page     1-based; null or '' = 1.
     * @param mixed $per_page null or '' = DEFAULT_PER_PAGE.
     * @return array{limit: int, offset: int}
     * @throws InvalidArgumentException When a value is not a whole number in range.
     */
    public static function page_args( $page, $per_page ): array {
        $page     = self::whole_number( $page, 'page', 1, PHP_INT_MAX ) ?? 1;
        $per_page = self::whole_number( $per_page, 'per_page', 1, self::MAX_PER_PAGE ) ?? self::DEFAULT_PER_PAGE;

        // A page past the last row reads nothing; capping keeps the product an int.
        $skipped_pages = min( $page - 1, intdiv( PHP_INT_MAX, $per_page ) );
        return [
            'limit'  => $per_page,
            'offset' => $skipped_pages * $per_page,
        ];
    }

    /**
     * @param mixed  $value
     * @param string $name
     * @param int    $min
     * @param int    $max
     * @return int|null
     * @throws InvalidArgumentException When the value is set and not a whole number in range.
     */
    private static function whole_number( $value, string $name, int $min, int $max ): ?int {
        if ( null === $value || '' === $value ) {
            return null;
        }
        $digits = is_int( $value ) ? (string) $value : ( is_string( $value ) ? $value : '' );
        if ( ! preg_match( '/^-?\d+$/', $digits ) || strlen( ltrim( $digits, '-0' ) ) > 18 ) {
            throw new InvalidArgumentException( esc_html( "$name must be a whole number from $min to $max." ) );
        }
        $number = (int) $digits;
        if ( $number < $min || $number > $max ) {
            throw new InvalidArgumentException( esc_html( "$name must be a whole number from $min to $max." ) );
        }
        return $number;
    }
}
