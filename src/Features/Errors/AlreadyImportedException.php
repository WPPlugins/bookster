<?php
namespace Bookster\Features\Errors;

use Bookster\Features\Errors\Interfaces\ResponsableException;

/**
 * The same file's sections were imported before. The import dialog offers "Import anyway", which sends `force`.
 */
class AlreadyImportedException extends \Exception implements ResponsableException {

    /** @var string[] */
    private $sections;

    /**
     * @param string[] $sections Section keys imported before.
     */
    public function __construct( array $sections ) {
        parent::__construct( __( 'This file was already imported here. Importing it again adds the records a second time.', 'bookster' ) );
        $this->sections = $sections;
    }

    public function get_response_error(): \WP_Error {
        return new \WP_Error(
            'already_imported',
            $this->getMessage(),
            [
                'status'   => 409,
                'sections' => $this->sections,
            ]
        );
    }
}
