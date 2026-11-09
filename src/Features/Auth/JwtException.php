<?php
namespace Bookster\Features\Auth;

/**
 * Raised when a JWT fails verification. `getMessage()` is one of the reason constants.
 *
 * @parity none
 */
class JwtException extends \Exception {
    public const MALFORMED     = 'malformed';
    public const BAD_ALGORITHM = 'bad_algorithm';
    public const BAD_SIGNATURE = 'bad_signature';
    public const EXPIRED       = 'expired';
    public const NOT_YET_VALID = 'not_yet_valid';
}
