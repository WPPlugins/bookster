<?php
namespace Bookster\Features\Errors;

use Bookster\Features\Errors\Interfaces\ResponsableException;

/**
 * The relay could not be reached or refused the site. Push is optional, so callers report it
 * as temporarily unavailable rather than failing the app.
 */
class RelayException extends \Exception implements ResponsableException {

    public function get_response_error(): \WP_Error {
        return new \WP_Error( 'push_relay_unavailable', $this->getMessage(), [ 'status' => 503 ] );
    }
}
