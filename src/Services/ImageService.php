<?php
namespace Bookster\Services;

use Bookster\Features\Logger;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Image Service
 * Handles image uploads with caching for setup wizard
 *
 * @method static ImageService get_instance()
 */
class ImageService extends BaseService {
    use SingletonTrait;

    // Image upload constants
    public const ORIGIN_URL = 'bookster_setup_wizard_origin_url';

    /**
     * Upload image from URL, reusing cached image if already uploaded
     *
     * @param string $image_url
     * @return int Attachment ID, or 0 on failure
     */
    public function upload_image( $image_url ) {
        // Check if image already uploaded (cached by origin URL)
        $attachments = get_posts(
            [
                'post_type'   => 'attachment',
                'meta_key'    => self::ORIGIN_URL,
                'meta_value'  => $image_url,
                'numberposts' => 1,
            ]
        );
        if ( count( $attachments ) > 0 ) {
            return $attachments[0]->ID;
        }

        if ( ! function_exists( 'media_sideload_image' ) ) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $image_id = media_sideload_image( $image_url, 0, '', 'id' );
        if ( is_wp_error( $image_id ) ) {
            Logger::log_error( $image_id->get_error_message() );
            return 0;
        }

        // Store origin URL for caching
        update_post_meta( $image_id, self::ORIGIN_URL, $image_url );
        return $image_id;
    }
}
