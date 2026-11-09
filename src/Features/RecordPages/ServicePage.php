<?php
namespace Bookster\Features\RecordPages;

/**
 * One `bookster_service` page per service.
 *
 * @method static ServicePage get_instance()
 */
class ServicePage extends RecordPage {

    const POST_TYPE       = 'bookster_service';
    const SERVICE_ID_META = '_bookster_service_id';

    public function type(): string {
        return 'service';
    }

    public function post_type(): string {
        return self::POST_TYPE;
    }

    public function id_meta(): string {
        return self::SERVICE_ID_META;
    }

    protected function context_key(): string {
        return 'bookster/serviceId';
    }

    protected function block_template_file(): string {
        return BOOKSTER_PLUGIN_PATH . 'templates/block-templates/single-bookster_service.html';
    }

    protected function classic_template_file(): string {
        return BOOKSTER_PLUGIN_PATH . 'templates/classic-templates/single-bookster_service.php';
    }

    protected function labels(): array {
        return [
            'name'                 => __( 'Service Pages', 'bookster' ),
            'singular_name'        => __( 'Service Page', 'bookster' ),
            'template_title'       => __( 'Single Service Page', 'bookster' ),
            'template_description' => __( 'Displays an individual service\'s page.', 'bookster' ),
        ];
    }
}
