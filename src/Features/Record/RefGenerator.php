<?php
namespace Bookster\Features\Record;

/**
 * Makes the short code behind a display ref such as `BK-7F3K9Q`. A ref is what people quote: it is not
 * a secret and must never authorize anything.
 *
 * @parity none
 */
class RefGenerator {

    /** No 0, 1, I, L, O or U: the characters people misread or that spell words. */
    public const ALPHABET  = '23456789ABCDEFGHJKMNPQRSTVWXYZ';
    public const LENGTH    = 6;
    public const MAX_TRIES = 10;

    /**
     * A free code holding at least one letter, so it can't be mistaken for an old numeric id.
     *
     * @param callable      $taken  string $code => bool, whether a row already holds it.
     * @param callable|null $random int $min, int $max => int. Defaults to `random_int`.
     * @throws \RuntimeException After MAX_TRIES taken codes.
     */
    public static function generate( callable $taken, ?callable $random = null ): string {
        $random = $random ?? 'random_int';
        for ( $try = 0; $try < self::MAX_TRIES; $try++ ) {
            $code = self::draw( $random );
            if ( ! $taken( $code ) ) {
                return $code;
            }
        }
        throw new \RuntimeException( 'No free ref code' );
    }

    /** @param callable $random */
    private static function draw( callable $random ): string {
        $last = strlen( self::ALPHABET ) - 1;
        do {
            $code = '';
            for ( $i = 0; $i < self::LENGTH; $i++ ) {
                $code .= self::ALPHABET[ $random( 0, $last ) ];
            }
        } while ( ctype_digit( $code ) );
        return $code;
    }
}
