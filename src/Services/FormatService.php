<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;

/**
 * Format Service
 *
 * @method static FormatService get_instance()
 */
class FormatService extends BaseService {
    use SingletonTrait;

    protected function __construct() {
    }

    public function get_date_format() {
        return get_option( 'date_format', 'F j, Y' );
    }

    public function get_time_format() {
        return get_option( 'time_format', 'g:i a' );
    }
}
