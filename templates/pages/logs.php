<?php
defined( 'ABSPATH' ) || exit;

use Bookster\Models\LogModel;
use Bookster\Features\Logger;
use Bookster\Features\Enums\LogLevelEnum;
use Bookster\Models\Database\QueryBuilder;

/**
 * Url query: page_no
 *
 * Render LogModel page
 */

$log_level_nonce  = 'bookster_update_log_level';
$clean_logs_nonce = 'bookster_clean_old_logs';
$log_level_saved  = null;
$deleted_count    = null;

if ( isset( $_POST['bookster_log_level'] ) && check_admin_referer( $log_level_nonce ) ) {
    $allowed   = array_keys( Logger::LOG_LEVELS );
    $new_level = sanitize_key( $_POST['bookster_log_level'] );
    if ( in_array( $new_level, $allowed, true ) ) {
        $log_level_saved = update_option( Logger::LOG_LEVEL_OPTION, $new_level );
    }
}

if ( isset( $_POST['bookster_clean_logs'] ) && check_admin_referer( $clean_logs_nonce ) ) {
    $cutoff        = gmdate( 'Y-m-d H:i:s', strtotime( '-30 days' ) );
    $log_tablename = LogModel::get_tablename();
    $builder       = new QueryBuilder( $log_tablename . '_delete_where' );
    $deleted_count = $builder->from( LogModel::TABLE )
        ->where(
            [
                'created_at' => [
                    'operator' => '<',
                    'value'    => $cutoff,
                ],
            ]
        )
        ->delete();
}//end if

$current_log_level = get_option( Logger::LOG_LEVEL_OPTION, LogLevelEnum::NONE );

$page_size = 20;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination param; no state change occurs.
$page_no = max( 1, absint( $_GET['page_no'] ?? 1 ) );

$total_logs  = LogModel::count();
$total_pages = max( 1, ceil( $total_logs / $page_size ) );
$page_no     = min( $page_no, $total_pages );

$logs = LogModel::where(
    [
        'offset'   => ( $page_no - 1 ) * $page_size,
        'limit'    => $page_size,
        'order_by' => 'log_id',
        'order'    => 'DESC',
    ]
);

$base_url = admin_url( 'admin.php?page=bookster-logs' );

$level_styles = [
    'error'   => 'background:#fde8e8;color:#c0392b;',
    'warning' => 'background:#fef3cd;color:#856404;',
    'info'    => 'background:#d1ecf1;color:#0c5460;',
    'debug'   => 'background:#e2e3e5;color:#383d41;',
];
?>

<div class="wrap">
    <h1 style="display:flex;align-items:center;gap:10px;">
        Bookster Logs
        <span style="font-size:13px;font-weight:400;color:#666;"><?php echo number_format( $total_logs ); ?> entries</span>
    </h1>

    <?php if ( empty( $logs ) ) : ?>
        <p style="color:#666;margin-top:20px;min-height:calc(100vh - 200px);">No log entries found.</p>
    <?php else : ?>

    <table class="wp-list-table widefat fixed striped" style="margin-top:16px;">
        <thead>
            <tr>
                <th style="width:60px;">ID</th>
                <th style="width:80px;">Level</th>
                <th style="width:100px;">Type</th>
                <th style="width:70px;">Object ID</th>
                <th>Message</th>
                <th style="width:140px;">Created</th>
            </tr>
        </thead>
        <tbody>
            <?php
            foreach ( $logs as $log ) :
                $level       = $log->log_level ?? 'info';
                $badge_style = $level_styles[ $level ] ?? $level_styles['debug'];
                $detail      = $log->log_detail;
                $detail_json = ! empty( $detail ) ? wp_json_encode( $detail, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) : null;
                $row_id      = 'log-row-' . $log->log_id;
                ?>
            <tr>
                <td style="color:#999;font-size:12px;"><?php echo esc_html( $log->log_id ); ?></td>
                <td>
                    <span style="<?php echo esc_attr( $badge_style ); ?>padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600;text-transform:uppercase;">
                        <?php echo esc_html( $level ); ?>
                    </span>
                </td>
                <td style="font-size:12px;color:#555;"><?php echo esc_html( $log->log_object_type ?? '—' ); ?></td>
                <td style="font-size:12px;color:#555;"><?php echo esc_html( $log->log_object_id ?? '—' ); ?></td>
                <td>
                    <div><?php echo esc_html( $log->log_message ); ?></div>
                    <?php if ( $detail_json ) : ?>
                    <details style="margin-top:4px;">
                        <summary style="font-size:11px;color:#0073aa;cursor:pointer;">Detail</summary>
                        <pre style="background:#f6f7f7;border:1px solid #ddd;padding:8px;margin-top:4px;font-size:11px;overflow:auto;max-height:200px;white-space:pre-wrap;"><?php echo esc_html( $detail_json ); ?></pre>
                    </details>
                    <?php endif; ?>
                </td>
                <td style="font-size:12px;color:#555;white-space:nowrap;"><?php echo esc_html( $log->created_at ); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

        <?php if ( $total_pages > 1 ) : ?>
    <div style="display:flex;align-items:center;gap:8px;margin-top:16px;">
            <?php if ( $page_no > 1 ) : ?>
            <a href="<?php echo esc_url( $base_url . '&page_no=' . ( $page_no - 1 ) ); ?>" class="button">&laquo; Previous</a>
        <?php endif; ?>

        <span style="color:#555;font-size:13px;">
            <?php echo esc_html( 'Page ' . $page_no . ' of ' . $total_pages ); ?>
        </span>

            <?php if ( $page_no < $total_pages ) : ?>
            <a href="<?php echo esc_url( $base_url . '&page_no=' . ( $page_no + 1 ) ); ?>" class="button">Next &raquo;</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php endif; ?>

    <div style="margin-top:24px;padding-top:16px;border-top:1px solid #ddd;display:flex;align-items:center;gap:24px;flex-wrap:wrap;">

        <form method="post" style="display:flex;align-items:center;gap:8px;">
            <?php wp_nonce_field( $log_level_nonce ); ?>
            <label for="bookster_log_level" style="font-weight:600;font-size:13px;">Log Level:</label>
            <select name="bookster_log_level" id="bookster_log_level" style="min-width:120px;">
                <?php foreach ( Logger::LOG_LEVELS as $level => $priority ) : ?>
                <option value="<?php echo esc_attr( $level ); ?>" <?php selected( $current_log_level, $level ); ?>>
                    <?php echo esc_html( ucfirst( $level ) ); ?>
                </option>
                <?php endforeach; ?>
            </select>
            <?php submit_button( 'Save', 'secondary', 'submit', false ); ?>
            <?php if ( true === $log_level_saved ) : ?>
            <span style="font-size:13px;color:green;">Log level saved.</span>
            <?php endif; ?>
        </form>

        <form method="post"
            style="display:flex;align-items:center;gap:8px;flex-grow:1;"
            onsubmit="return confirm('Delete all log entries older than 30 days?');">
            <?php wp_nonce_field( $clean_logs_nonce ); ?>
            <input type="hidden" name="bookster_clean_logs" value="1">
            <div style="flex-grow:1;"></div>
            <?php submit_button( 'Clean Old Logs (30+ days)', 'delete', 'submit', false ); ?>
            <?php if ( null !== $deleted_count ) : ?>
            <span style="font-size:13px;color:#555;">
                <?php echo esc_html( $deleted_count . ' ' . _n( 'entry', 'entries', $deleted_count, 'bookster' ) . ' deleted.' ); ?>
            </span>
            <?php endif; ?>
        </form>

    </div>
</div>
