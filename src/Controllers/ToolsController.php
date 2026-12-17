<?php
namespace Bookster\Controllers;

use Bookster\Features\Auth\RestAuth;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\SiteTransferService;
use Bookster\Services\Tools\HealthcheckService;

/**
 * Tools Controller: site export and import.
 *
 * @method static ToolsController get_instance()
 */
class ToolsController extends BaseRestController {
    use SingletonTrait;

    /** @var SiteTransferService */
    private $site_transfer_service;

    protected function __construct() {
        $this->site_transfer_service = SiteTransferService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        register_rest_route(
            self::REST_NAMESPACE,
            '/tools/export',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_export' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/tools/sections',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_sections' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/tools/healthcheck',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_healthcheck' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/tools/import',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_import' ],
                    'permission_callback' => [ RestAuth::class, 'require_manage_shop_settings_cap' ],
                ],
            ]
        );
    }

    public function healthcheck() {
        return HealthcheckService::get_instance()->get_sections( true );
    }

    public function exec_healthcheck( $request ) {
        return $this->exec_read( [ $this, 'healthcheck' ], $request );
    }

    public function export() {
        return $this->site_transfer_service->export();
    }

    public function get_sections() {
        return $this->site_transfer_service->sections_info();
    }

    /**
     * Multipart: `file` (the export JSON), `sections` (JSON list of section keys, or `sections[]`), and `force`
     * to import a file imported before.
     *
     * @param  \WP_REST_Request $request
     * @return array{sections: array<string, array>}
     */
    public function import( \WP_REST_Request $request ) {
        $files = $request->get_file_params();
        $file  = $files['file'] ?? null;
        if ( empty( $file ) || UPLOAD_ERR_OK !== $file['error'] ) {
            throw new InvalidArgumentException( 'File upload failed.' );
        }
        if ( 'json' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
            throw new InvalidArgumentException( 'Invalid file type. Only JSON files are allowed.' );
        }

        // Local uploaded temp file, not a remote URL.
        $contents = (string) file_get_contents( $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $data     = json_decode( $contents, true );
        if ( null === $data && JSON_ERROR_NONE !== json_last_error() ) {
            throw new InvalidArgumentException( 'The file is not valid JSON.' );
        }

        $keys = $request->get_param( 'sections' );
        if ( is_string( $keys ) ) {
            $keys = json_decode( $keys, true );
        }

        $errors = SiteTransferService::validate_file( $data, $keys );
        if ( ! empty( $errors ) ) {
            throw new InvalidArgumentException( esc_html( implode( ' ', $errors ) ) );
        }

        $hash  = hash( 'sha256', $contents );
        $force = rest_sanitize_boolean( $request->get_param( 'force' ) ?? false );
        return [ 'sections' => $this->site_transfer_service->import( $data, $keys, $hash, $force ) ];
    }

    public function exec_import( $request ) {
        return $this->exec_write( [ $this, 'import' ], $request );
    }

    public function exec_export( $request ) {
        return $this->exec_read( [ $this, 'export' ], $request );
    }

    public function exec_get_sections( $request ) {
        return $this->exec_read( [ $this, 'get_sections' ], $request );
    }
}
