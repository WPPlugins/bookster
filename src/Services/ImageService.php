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
        return $this->upload_image_status( $image_url )[0];
    }

    /**
     * Like upload_image(), and whether this call created the attachment. A reused one may be the merchant's own,
     * so only created attachments may be tracked as demo data.
     *
     * @param string $image_url
     * @return array{0: int, 1: bool} Attachment id (0 on failure), and whether it was created.
     */
    public function upload_image_status( $image_url ): array {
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
            return [ (int) $attachments[0]->ID, false ];
        }

        if ( ! function_exists( 'media_sideload_image' ) ) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $image_id = media_sideload_image( $image_url, 0, '', 'id' );
        if ( is_wp_error( $image_id ) ) {
            // Logged at any log level: an import reports images as "uploading in the background", so the log is
            // the only place a merchant can see one never arrived.
            Logger::log_error( 'Image not downloaded: ' . $image_id->get_error_message(), [ 'url' => $image_url ], true );
            return [ 0, false ];
        }

        // Store origin URL for caching
        update_post_meta( $image_id, self::ORIGIN_URL, $image_url );
        return [ (int) $image_id, true ];
    }
}
