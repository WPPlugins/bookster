<?php
namespace Bookster\Features\Errors;

use Bookster\Features\Errors\Interfaces\ResponsableException;
use Bookster\Features\Errors\Interfaces\LoggableException;
use Bookster\Features\Enums\LogLevelEnum;
use Bookster\Models\LogModel;

/**
 * General Exception to use in most cases
 */
class GeneralException extends \Exception implements ResponsableException, LoggableException {

    private $status_code;

    public function __construct( $message, $code = 0, $status_code = 500 ) {
        parent::__construct( $message, $code );
        $this->status_code = $status_code;
    }

    public function get_response_error(): \WP_Error {
        return new \WP_Error( $this->getCode(), $this->getMessage(), [ 'status' => $this->status_code ] );
    }

    public function get_log_model(): LogModel {
        $log              = new LogModel();
        $log->log_level   = $this->status_code >= 500 ? LogLevelEnum::ERROR : LogLevelEnum::WARNING;
        $log->log_message = $this->getMessage();
        $log->log_detail  = [
            'trace' => $this->getTrace(),
        ];

        return $log;
    }
}
