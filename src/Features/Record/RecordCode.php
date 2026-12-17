<?php
namespace Bookster\Features\Record;

/**
 * Reads what someone typed into a search box as a record code. Parsing only: nothing here looks up a row.
 */
class RecordCode {

    /** What JS `trim()` and `\s` strip. */
    private const SPACE = '[\s\p{Z}\x{FEFF}]';

    /** The longest number PHP and JS both hold exactly, whatever the platform. */
    private const MAX_DIGITS = 15;

    /**
     * @param string $input
     * @return array|null One of
     *   `[ 'kind' => 'ref', 'type' => 'booking'|'order', 'code' => string ]` for `BK-7F3K9Q`,
     *   `[ 'kind' => 'bare', 'code' => string ]` for `7F3K9Q`, which can also be a word like MARTHA, so a name search still runs,
     *   `[ 'kind' => 'number', 'id' => int ]` for an old `#123` or `123`,
     *   or null.
     */
    public static function parse_record_code( string $input ): ?array {
        $text = preg_replace( '/^' . self::SPACE . '+|' . self::SPACE . '+$/u', '', $input );
        // Null for invalid UTF-8.
        $text = null === $text ? null : preg_replace( '/^#' . self::SPACE . '*/u', '', $text, 1 );
        if ( null === $text ) {
            return null;
        }

        if ( 1 === preg_match( '/\A[0-9]+\z/', $text ) ) {
            $digits = ltrim( $text, '0' );
            return '' === $digits || strlen( $digits ) > self::MAX_DIGITS ? null : [
                'kind' => 'number',
                'id'   => (int) $digits,
            ];
        }

        // Spelled out rather than the `i` flag, so only ASCII letters can match.
        $chars = RefGenerator::ALPHABET . strtolower( RefGenerator::ALPHABET );
        if ( 1 !== preg_match( '/\A(?:([A-Za-z]{2})-)?([' . $chars . ']{' . RefGenerator::LENGTH . '})\z/', $text, $parts ) ) {
            return null;
        }
        $code = strtoupper( $parts[2] );
        if ( '' === $parts[1] ) {
            return [
                'kind' => 'bare',
                'code' => $code,
            ];
        }

        $type = self::type_of_prefix( strtoupper( $parts[1] ) );
        return null === $type || ctype_digit( $code ) ? null : [
            'kind' => 'ref',
            'type' => $type,
            'code' => $code,
        ];
    }

    /** @param string $prefix */
    private static function type_of_prefix( string $prefix ): ?string {
        foreach ( RecordTypes::all() as $type => $record ) {
            if ( $prefix === $record['prefix'] ) {
                return $type;
            }
        }
        return null;
    }
}
