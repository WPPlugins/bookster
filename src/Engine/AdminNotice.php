<?php
namespace Bookster\Engine;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Auth\Caps;
use Bookster\Services\AdminNoticeService;

/**
 * Admin Notice Engine
 *
 * @method static AdminNotice get_instance()
 */
class AdminNotice {
    use SingletonTrait;

    public const DISMISS_META_KEY = 'bookster_admin_notice_dismissed';

    public const AJAX_DISMISS_ACTION = 'bookster_dismiss_admin_notice';

    private const SCHEDULED_CAMPAIGN_ID  = 'early_user_offer_80_2026';
    private const SCHEDULED_CAMPAIGN_END = '2026-04-30';

    /** @var AdminNoticeService */
    private $admin_notice_service;

    protected function __construct() {
        $this->admin_notice_service = AdminNoticeService::get_instance();

        add_action( 'admin_notices', [ $this, 'render_notice' ] );
        add_action( 'wp_ajax_' . self::AJAX_DISMISS_ACTION, [ $this, 'ajax_dismiss_notice' ] );
    }

    public function marketing_notice_for_free_version() {
        add_action( 'admin_notices', [ $this, 'render_scheduled_notice' ] );
    }

    /**
     * Render the admin notice if there are items and not dismissed.
     *
     * @return void
     */
    public function render_notice() {
        if ( ! current_user_can( Caps::MANAGE_SHOP_SETTINGS_CAP ) ) {
            return;
        }

        $items = $this->get_notice_items();

        if ( empty( $items ) ) {
            return;
        }

        $current_hash   = $this->get_issues_hash( $items );
        $dismissed_hash = get_user_meta( get_current_user_id(), self::DISMISS_META_KEY, true );

        if ( $current_hash === $dismissed_hash ) {
            return;
        }

        $this->output_notice_html( $items, $current_hash );
    }

    /**
     * Handle AJAX dismiss request.
     *
     * @return void
     */
    public function ajax_dismiss_notice() {
        if ( ! check_ajax_referer( self::AJAX_DISMISS_ACTION, 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => __( 'Invalid nonce', 'bookster' ) ], 403 );
        }

        if ( ! current_user_can( Caps::MANAGE_SHOP_SETTINGS_CAP ) ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied', 'bookster' ) ], 403 );
        }

        $hash = isset( $_POST['hash'] ) ? sanitize_text_field( wp_unslash( $_POST['hash'] ) ) : '';

        if ( empty( $hash ) ) {
            wp_send_json_error( [ 'message' => __( 'Missing hash', 'bookster' ) ], 400 );
        }

        update_user_meta( get_current_user_id(), self::DISMISS_META_KEY, $hash );

        wp_send_json_success( [ 'message' => __( 'Notice dismissed', 'bookster' ) ] );
    }

    public function render_scheduled_notice() {
        if ( ! current_user_can( Caps::MANAGE_SHOP_SETTINGS_CAP ) ) {
            return;
        }

        if ( current_time( 'Y-m-d' ) > self::SCHEDULED_CAMPAIGN_END ) {
            return;
        }

        if ( $this->admin_notice_service->has_valid_all_access_license() ) {
            return;
        }

        $user_id = get_current_user_id();

        $dismissed = array_filter( explode( ',', (string) get_user_meta( $user_id, 'dismissed_wp_pointers', true ) ) );
        if ( in_array( self::SCHEDULED_CAMPAIGN_ID, $dismissed, true ) ) {
            return;
        }

        ob_start();
        ?>
            <p>
                <strong>
                    <?php esc_html_e( '🎁 Early User Offer – 80% OFF Bookster Pro', 'bookster' ); ?>
                </strong>
            </p>

            <p>
                <?php
                echo wp_kses(
                    sprintf(
                        /* translators: %s: link to Bookster Core Pro */
                        __( 'Thanks for being an early Bookster user! Upgrade to %s and get 80%% OFF your first year and renewals.', 'bookster' ),
                        '<a href="https://wpbookster.com/downloads/bookster-core-pro/" target="_blank" rel="noopener noreferrer">Bookster Core Pro</a>'
                    ),
                    [
                        'a' => [
                            'href'   => [],
                            'target' => [],
                            'rel'    => [],
                        ],
                    ]
                );
                ?>
            </p>

            <p>
                    <?php esc_html_e( 'Use coupon:', 'bookster' ); ?>
                <strong>
                    EARLYBOOKSTER80
                </strong>
            </p>

            <p>
                ⏳ <?php esc_html_e( 'Offer valid until', 'bookster' ); ?>
                <strong><?php echo esc_html( date_i18n( 'F j, Y', strtotime( self::SCHEDULED_CAMPAIGN_END ) ) ); ?></strong>.
            </p>
        <?php

        $message = ob_get_clean();

        wp_admin_notice(
            $message,
            [
                'type'               => 'info',
                'dismissible'        => true,
                'additional_classes' => [ 'bookster-scheduled-notice' ],
            ]
        );
        ?>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            var notice = document.querySelector('.bookster-scheduled-notice');
            if (!notice) return;

            notice.addEventListener('click', function(e) {
                if (!e.target.classList.contains('notice-dismiss')) return;

                var formData = new FormData();
                formData.append('action', 'dismiss-wp-pointer');
                formData.append('pointer', '<?php echo esc_js( self::SCHEDULED_CAMPAIGN_ID ); ?>');

                fetch(ajaxurl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: formData
                });
            });
        });
        </script>
        <?php
    }

    /**
     * Get all notice items from core and addons.
     *
     * @return array Array of notice items.
     */
    public function get_notice_items(): array {
        $items = $this->admin_notice_service->get_license_issues();

        /**
         * Filter to allow addons to add their own notice items.
         *
         * @param array $items Array of notice items. Each item should have:
         *                     - 'type'       (string) Required. Unique identifier for the issue.
         *                     - 'message'    (string) Required. The message to display.
         *                     - 'link'       (string) Optional. URL for "Learn more" link.
         *                     - 'addon_slug' (string) Optional. Addon identifier.
         */
        $items = apply_filters( 'bookster_admin_notice_items', $items );

        return is_array( $items ) ? $items : [];
    }

    /**
     * Create MD5 hash of issues for dismiss tracking.
     *
     * Hash is based on type and addon_slug so that dismissal
     * only persists for the same set of issues.
     *
     * @param array $items Array of notice items.
     * @return string MD5 hash of issues.
     */
    public function get_issues_hash( array $items ): string {
        $hash_data = [];

        foreach ( $items as $item ) {
            $type        = $item['type'] ?? '';
            $addon_slug  = $item['addon_slug'] ?? '';
            $hash_data[] = $type . ':' . $addon_slug;
        }

        sort( $hash_data );

        return md5( implode( '|', $hash_data ) );
    }

    /**
     * Output the notice HTML.
     *
     * @param array  $items Array of notice items.
     * @param string $hash  Current issues hash.
     * @return void
     */
    private function output_notice_html( array $items, string $hash ) {
        $manage_url = admin_url( 'admin.php?page=bookster-manager#/addons' );
        ?>
        <div class="notice notice-warning is-dismissible bookster-admin-notice" data-hash="<?php echo esc_attr( $hash ); ?>">
            <p><strong><?php esc_html_e( 'Bookster License Notice', 'bookster' ); ?></strong></p>
            <ul style="list-style-type: disc; margin-left: 20px;">
                <?php foreach ( $items as $item ) : ?>
                    <li>
                        <?php echo esc_html( $item['message'] ?? '' ); ?>
                        <?php if ( ! empty( $item['link'] ) ) : ?>
                            <a href="<?php echo esc_url( $item['link'] ); ?>"><?php esc_html_e( 'Learn more', 'bookster' ); ?></a>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p>
                <a href="<?php echo esc_url( $manage_url ); ?>" class="button button-primary">
                    <?php esc_html_e( 'Manage Licenses', 'bookster' ); ?>
                </a>
            </p>
        </div>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            var notice = document.querySelector('.bookster-admin-notice');
            if (!notice) return;

            notice.addEventListener('click', function(e) {
                if (!e.target.classList.contains('notice-dismiss')) return;

                var hash = notice.getAttribute('data-hash');
                var formData = new FormData();
                formData.append('action', '<?php echo esc_js( self::AJAX_DISMISS_ACTION ); ?>');
                formData.append('nonce', '<?php echo esc_js( wp_create_nonce( self::AJAX_DISMISS_ACTION ) ); ?>');
                formData.append('hash', hash);

                fetch(ajaxurl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: formData
                });
            });
        });
        </script>
        <?php
    }
}
