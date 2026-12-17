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
        $broken_id = 0;
        if ( count( $attachments ) > 0 ) {
            $attachment_id = (int) $attachments[0]->ID;
            if ( $this->is_usable( $attachment_id ) ) {
                return [ $attachment_id, false ];
            }
            // A site moved without its uploads. Kept tagged until a new copy arrives, and kept after that too,
            // as the merchant may use it elsewhere.
            $broken_id = $attachment_id;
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

        if ( $broken_id ) {
            delete_post_meta( $broken_id, self::ORIGIN_URL );
        }
        // Store origin URL for caching
        update_post_meta( $image_id, self::ORIGIN_URL, $image_url );
        return [ (int) $image_id, true ];
    }

    /**
     * Whether an attachment's image can be shown: its file exists, or an offload plugin (S3, a CDN) serves it
     * from outside the uploads URL, where the local copy is often deleted.
     *
     * @param int $attachment_id
     */
    private function is_usable( int $attachment_id ): bool {
        $file = get_attached_file( $attachment_id );
        if ( ! $file ) {
            // No file path, so wp_get_attachment_url() falls back to the GUID, which keeps an old site's domain.
            return false;
        }
        if ( file_exists( $file ) ) {
            return true;
        }

        $url     = wp_get_attachment_url( $attachment_id );
        $uploads = wp_get_upload_dir()['baseurl'];
        if ( ! $url || ! $uploads ) {
            return false;
        }
        // wp_get_attachment_url() may switch the scheme to https, so compare without it.
        $strip = static function ( string $u ): string {
            return preg_replace( '#^https?:#i', '', $u );
        };
        return strpos( $strip( $url ), trailingslashit( $strip( $uploads ) ) ) !== 0;
    }
}
