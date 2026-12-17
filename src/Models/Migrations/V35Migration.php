<?php
namespace Bookster\Models\Migrations;

use Bookster\Features\Booking\BookingContact;
use Bookster\Features\Enums\PaymentStatusEnum;
use Bookster\Features\Enums\TransactionTypeEnum;
use Bookster\Features\Notice\NoticeTextStore;
use Bookster\Features\Order\OrderPolicy;
use Bookster\Features\Payment\PaymentResult;
use Bookster\Features\Record\RecordTypes;
use Bookster\Features\Record\RefBackfill;
use Bookster\Features\Runs\Backfill;
use Bookster\Models\BookingMetaModel;
use Bookster\Models\BookingModel;
use Bookster\Models\OrderModel;
use Bookster\Models\Schema;
use Bookster\Models\TransactionLineModel;
use Bookster\Models\TransactionModel;
use Bookster\Pro\Features\Webhooks\WebhookEndpoint;
use Bookster\Pro\Services\WebhooksService;
use Bookster\Services\EmailSettingsService;
use Bookster\Services\Payments\RefundService;
use Bookster\Services\RecordRefsService;

/** The v3.5 upgrade's steps. */
class V35Migration extends StepMigration {

    public const SLUG        = '20261110_000001_v3_5';
    public const DONE_OPTION = 'bookster_v3_5_steps';
    /** Booking meta ids per `addonGroup` delete. */
    public const GROUP_META_BATCH = 5000;

    public static function steps(): array {
        return [
            'run_tables'         => [ self::class, 'check_run_tables' ],
            'refs'               => [ self::class, 'start_ref_backfills' ],
            'ledger'             => [ self::class, 'check_ledger_schema' ],
            'group_booking_meta' => [ self::class, 'delete_group_booking_meta' ],
            'refund_failures'    => [ self::class, 'move_refund_failures' ],
            'contact'            => [ self::class, 'start_contact_backfill' ],
            'webhooks'           => [ self::class, 'upgrade_webhooks' ],
            'refunded_amount'    => [ self::class, 'sum_refunded_amount' ],
            'order_policies'     => [ self::class, 'move_order_policies' ],
            'notice_text'        => [ self::class, 'drop_saved_notice_defaults' ],
        ];
    }

    /**
     * 3.4 `linked` orders take `linked_v2`, which lets staff add to one booking: a value's meaning never
     * changes, so the orders move instead. The Bundles add-on moves its own `bundle` orders.
     */
    public static function move_order_policies() {
        global $wpdb;
        $table = OrderModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $moved = $wpdb->query( $wpdb->prepare( "UPDATE `$table` SET `policy` = %s WHERE `policy` = %s", OrderPolicy::LINKED_V2, OrderPolicy::LINKED ) );
        if ( false === $moved ) {
            throw new \RuntimeException( esc_html( "Moving order policies in $table: " . $wpdb->last_error ) );
        }
    }

    /**
     * Throws for a `refunded_amount` column dbDelta didn't add; else sums each booking's refund lines into
     * it, with the status the received-based rule gives (PaymentStatusRule::from_amounts), and turns it on.
     * Released 3.4 sites have no refund lines; dev and beta sites do.
     */
    public static function sum_refunded_amount() {
        global $wpdb;
        $table = BookingModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ( ! $wpdb->get_col( "SHOW COLUMNS FROM `$table` LIKE 'refunded_amount'" ) ) {
            throw new \RuntimeException( esc_html( "The table $table has no refunded_amount column" ) );
        }
        // On before the sum: a refund landing meanwhile writes the column, and the sum then sets the full total.
        update_option( BookingModel::REFUNDED_READY_OPTION, 1, true );
        if ( TransactionLineModel::ready() ) {
            $lines        = TransactionLineModel::get_tablename();
            $transactions = TransactionModel::get_tablename();
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE `$table` b JOIN (
                        SELECT l.booking_id, -SUM( l.amount ) AS refunded FROM `$lines` l
                        JOIN `$transactions` t ON t.transaction_id = l.transaction_id AND t.transaction_type = %s
                        GROUP BY l.booking_id
                    ) r ON r.booking_id = b.booking_id
                    SET b.refunded_amount = r.refunded, b.payment_status = CASE
                        WHEN b.paid_amount <= 0 THEN %s WHEN b.paid_amount + r.refunded >= b.total_amount THEN %s ELSE %s END
                    WHERE r.refunded > 0",
                    TransactionTypeEnum::REFUND,
                    PaymentStatusEnum::REFUNDED,
                    PaymentStatusEnum::COMPLETE,
                    PaymentStatusEnum::INCOMPLETE
                )
            );
            // phpcs:enable
            if ( '' !== $wpdb->last_error ) {
                throw new \RuntimeException( esc_html( $wpdb->last_error ) );
            }
        }//end if
    }

    /**
     * Before 3.5 the first save of any notice stored every notice's default text in the saving admin's
     * language, so the site never followed its language again. Twilio and Reminders drop theirs when they load.
     */
    public static function drop_saved_notice_defaults() {
        NoticeTextStore::migrate_once( EmailSettingsService::CORE_SETTINGS_EMAIL_OPTION, fn() => EmailSettingsService::get_instance()->drop_saved_defaults() );
    }

    /**
     * Saved 3.4 webhooks stay on with the new body, each pinned to this site's URL so a later copy of the
     * site pauses them. Runs again harmlessly: a webhook with a `version` is left as it is.
     */
    public static function upgrade_webhooks() {
        // Free builds ship without the Pro code, and have no webhooks to upgrade.
        if ( ! class_exists( WebhookEndpoint::class ) ) {
            return;
        }
        $settings = get_option( WebhooksService::SETTINGS_WEBHOOKS_OPTION );
        if ( ! is_array( $settings ) || empty( $settings['webhooks'] ) ) {
            return;
        }
        $site_url             = home_url();
        $settings['webhooks'] = array_map( fn( $webhook ) => WebhookEndpoint::upgrade( (array) $webhook, $site_url ), (array) $settings['webhooks'] );
        update_option( WebhooksService::SETTINGS_WEBHOOKS_OPTION, $settings );
    }

    protected static function done_option(): string {
        return self::DONE_OPTION;
    }

    /** Throws for a run table the schema didn't make: dbDelta reports no error, e.g. without the CREATE privilege. */
    public static function check_run_tables() {
        global $wpdb;
        foreach ( Schema::RUN_MODELS as $model ) {
            $table = $model::get_tablename();
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $found = (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
            // A server with lower_case_table_names stores a `WP_` prefix in lower case.
            if ( strtolower( $found ) !== strtolower( $table ) ) {
                throw new \RuntimeException( esc_html( "The table $table was not created" ) );
            }
        }
    }

    /** Throws for a ledger table or column dbDelta didn't add, for the same reason as above; else turns the ledger on. */
    public static function check_ledger_schema() {
        global $wpdb;
        $lines = TransactionLineModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        if ( strtolower( (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $lines ) ) ) ) !== strtolower( $lines ) ) {
            throw new \RuntimeException( esc_html( "The table $lines was not created" ) );
        }
        $table = TransactionModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $columns = $wpdb->get_col( "SHOW COLUMNS FROM `$table`" );
        $missing = array_diff( [ 'transaction_type', 'parent_id', 'payable_type', 'payable_id' ], (array) $columns );
        if ( $missing ) {
            throw new \RuntimeException( esc_html( "The table $table has no " . implode( ', ', $missing ) ) );
        }
        // The database's clock, which stamps bookings and lines, so the drift check compares like with like.
        add_option( TransactionLineModel::SINCE_OPTION, (string) $wpdb->get_var( 'SELECT CURRENT_TIMESTAMP' ), '', true );
    }

    /** Throws for a `ref` column or unique key dbDelta didn't add, for the same reason as above. */
    public static function start_ref_backfills() {
        global $wpdb;
        foreach ( [ BookingModel::get_tablename(), OrderModel::get_tablename() ] as $table ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $indexes = $wpdb->get_results( "SHOW INDEX FROM `$table` WHERE Column_name = 'ref' AND Non_unique = 0" );
            if ( ! $indexes ) {
                throw new \RuntimeException( esc_html( "The table $table has no unique ref column" ) );
            }
        }
        update_option( RecordRefsService::READY_OPTION, 1, true );
        Backfill::start( RefBackfill::name( RecordTypes::BOOKING ) );
        Backfill::start( RefBackfill::name( RecordTypes::ORDER ) );
    }

    /**
     * Before 3.5 a refund that failed after a failed booking was kept in an option behind an admin notice.
     * Each becomes a payment with no booking and its failed refund, on the failed refunds list, and leaves
     * the option as it moves, so a step run again after an error moves only what is left.
     */
    public static function move_refund_failures() {
        $failures = get_option( 'bookster_refund_failures', [] );
        $failures = is_array( $failures ) ? array_values( $failures ) : [];
        while ( $failures ) {
            $failure = $failures[0];
            RefundService::get_instance()->record_unbooked_failure(
                (string) ( $failure['gateway'] ?? '' ),
                new PaymentResult( PaymentResult::SUCCEEDED, (string) ( $failure['amount'] ?? '0' ), isset( $failure['reference'] ) ? (string) $failure['reference'] : null ),
                isset( $failure['at'] ) ? sprintf( 'Failed on %s, before Bookster 3.5', (string) $failure['at'] ) : ''
            );
            array_shift( $failures );
            update_option( 'bookster_refund_failures', $failures, false );
        }
        delete_option( 'bookster_refund_failures' );
    }

    /** Throws for a `contact` column dbDelta didn't add; else starts copying `guest_info` into it. */
    public static function start_contact_backfill() {
        global $wpdb;
        $table = BookingModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ( ! $wpdb->get_col( "SHOW COLUMNS FROM `$table` LIKE 'contact'" ) ) {
            throw new \RuntimeException( esc_html( "The table $table has no contact column" ) );
        }
        update_option( BookingContact::READY_OPTION, 1, true );
        Backfill::start( BookingContact::BACKFILL );
    }

    /**
     * Deletes the Group add-on's `addonGroup` booking meta, guest rows too: since 3.4 attendees live in
     * `bookings.seats`. The seats copy runs again first, for rows a pre-3.4 Group add-on wrote after the 3.4
     * upgrade had copied the rest; it fills only seats still at 1. A row it can't match to one booking (a guest
     * row shared by several guests) is deleted uncopied. The `addonGroup` service meta stays.
     */
    public static function delete_group_booking_meta() {
        global $wpdb;
        Migrations::migrate_v3_4_booking_seats();

        $table = BookingMetaModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $max_id = (int) $wpdb->get_var( "SELECT MAX(`booking_meta_id`) FROM `$table`" );
        // Primary key ranges: the table has no `meta_key` index, so a `LIMIT` batch would scan and lock the whole table each time.
        for ( $from = 0; $from < $max_id; $from += self::GROUP_META_BATCH ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM `$table` WHERE `booking_meta_id` > %d AND `booking_meta_id` <= %d AND `meta_key` = %s", $from, $from + self::GROUP_META_BATCH, 'addonGroup' ) );
            if ( false === $deleted ) {
                throw new \RuntimeException( esc_html( "Deleting addonGroup rows from $table: " . $wpdb->last_error ) );
            }
        }
    }
}
