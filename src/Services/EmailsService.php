<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Logger;
use Bookster\Features\Utils\Helpers;

/**
 * Emails Service
 *
 * @method static EmailsService get_instance()
 */
class EmailsService extends BaseService {
    use SingletonTrait;

    public function send_mail( $to, $subject, $message, $headers = [] ) {
        try {
            $headers = [ 'Content-Type: text/html; charset=UTF-8' ];
            $status  = wp_mail( $to, $subject, $message, $headers );
            return $status;
        } catch ( \Throwable $ex ) {
            Logger::log_error( $ex );
            return false;
        }
    }

    public function get_template( $template_name ) {
        ob_start();
        $_template_file = BOOKSTER_PLUGIN_PATH . 'templates/emails' . "/{$template_name}.php";
        include $_template_file;
        return ob_get_clean();
    }

    /**
     * Load template
     *
     * @param string $template_name
     * @param array  $params
     * @return string
     */
    public function load_template( $template_name, $params = [] ) {
        ob_start();
        $template_file = BOOKSTER_PLUGIN_PATH . 'templates/emails' . "/{$template_name}.php";
        $template_file = apply_filters( 'bookster_mail_template_file', $template_file, $template_name );
        $params        = apply_filters( 'bookster_mail_template_params', $params, $template_name );

        include $template_file;
        return ob_get_clean();
    }
}
