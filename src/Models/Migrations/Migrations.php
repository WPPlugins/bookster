<?php
namespace Bookster\Models\Migrations;

use Bookster\Features\License\ProFeatures;
use Bookster\Features\Logger;
use Bookster\Features\Slot\ServiceLength;
use Bookster\Features\Slot\ServiceRows;
use Bookster\Models\AgentModel;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingMetaModel;
use Bookster\Models\ServiceMetaModel;
use Bookster\Models\ServiceModel;
use Bookster\Models\TransactionModel;
use Bookster\Models\BookingModel;

/**
 * Core Migrations
 *
 * Slug format: YYYYMMDD_NNNNNN_description (timestamp + sequence keeps alphabetical = run order).
 * Runner stores the last ran slug in `bookster_last_migration` (wp_options).
 */
class Migrations {

    /** The last slug this site ran. */
    public const LAST_OPTION = 'bookster_last_migration';
    /** Set while a migration keeps failing: `[ 'slug' => string, 'message' => string ]`. */
    public const ERROR_OPTION = 'bookster_migration_error';

    /** The first of the three v3.4 dev slugs `20240924_000001_v3_4` replaced; the other two sort after it. */
    private const DEV_CAPACITY_SLUG = '20240901_000001_v3_4_capacity_backfill';

    /** @return array<string, callable> Migration registry — must stay in ascending slug order. */
    private static function migrations(): array {
        return [
            '20230101_000001_v1_1_payment_status'       => [ self::class, 'migrate_v1_1' ],
            '20230601_000001_v2_0_booking_model'        => [ self::class, 'migrate_v2_0' ],
            '20230801_000001_v2_2_customer_id_nullable' => [ self::class, 'migrate_v2_2' ],
            '20240101_000001_v3_3_book_status_schedule' => [ self::class, 'migrate_v3_3' ],
            // Sorts before the last dev slug it replaced (`20240924_000001_v3_4_booking_seats`): a pre-release
            // site that ran all three skips it, one that stopped partway runs it again.
            '20240924_000001_v3_4'                      => [ self::class, 'migrate_v3_4' ],
            '20240925_000001_v3_4_prerelease'           => [ self::class, 'migrate_v3_4_prerelease' ],
            '20240926_000001_v3_4_service_rows'         => [ self::class, 'migrate_v3_4_service_rows' ],
            V35Migration::SLUG                          => [ V35Migration::class, 'run' ],
        ];
    }

    /**
     * Runs every slug after the last one this site ran. Stops at the first that throws: the error is
     * logged and kept in ERROR_OPTION, and the slug runs again on the next upgrade attempt.
     *
     * @param string $previous_version
     * @return bool False when a migration failed.
     */
    public static function do_migrations( $previous_version ) {
        $last = get_option( self::LAST_OPTION );

        if ( false === $last ) {
            $last = self::seed_from_version( $previous_version );
        }

        foreach ( self::migrations() as $slug => $callback ) {
            // A release's step migration runs again for steps added after a site ran its slug.
            $stepped = is_array( $callback ) && is_subclass_of( $callback[0], StepMigration::class );
            if ( $slug <= $last && ! ( $stepped && $callback[0]::pending() ) ) {
                continue;
            }
            try {
                $callback( $last );
            } catch ( \Throwable $ex ) {
                $error  = [
                    'slug'    => $slug,
                    'message' => $ex->getMessage(),
                ];
                $repeat = get_option( self::ERROR_OPTION ) === $error;
                update_option( self::ERROR_OPTION, $error, false );
                // Retries log a repeat of the same failure only once. A broken database can fail the log
                // write too; the stored error still gets the notice shown.
                if ( ! $repeat ) {
                    try {
                        Logger::log_throwable( $ex, true );
                    } catch ( \Throwable $log_ex ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
                    }
                }
                return false;
            }
            if ( $slug > $last ) {
                $last = $slug;
                update_option( self::LAST_OPTION, $last, false );
            }
        }//end foreach

        delete_option( self::ERROR_OPTION );
        return true;
    }

    /**
     * One-time seed: maps the old version-based system to a starting slug for existing installs.
     * Strips pre-release suffixes (e.g. -dev1, -beta2) before comparing so dev installs
     * are treated as their base version.
     *
     * Each version_map entry must point to the LAST slug shipped in that release.
     * Update the entry whenever a new slug is added to an unreleased version's batch.
     *
     * To re-run migrations in dev: delete bookster_last_migration (for a step migration's steps, its
     * done-steps option) AND reset bookster_core_db_version to an older version (e.g. 3.3.0), then reload admin.
     */
    /** @param string $previous_version */
    private static function seed_from_version( string $previous_version ): string {
        $slugs = array_keys( self::migrations() );

        // Deactivating deletes the stored version, so a site with data and no version is an upgrade from a
        // version only its tables tell.
        if ( '0.0.0' === $previous_version && self::has_data() ) {
            $previous_version = self::version_from_tables();
        }

        if ( '0.0.0' === $previous_version ) {
            // Fresh install — schema handles structure; skip all historical migrations.
            $last = end( $slugs );
            update_option( self::LAST_OPTION, $last, false );
            return $last;
        }

        $v = preg_replace( '/-\w+\d*$/', '', $previous_version );

        // Descending order — first match wins.
        $version_map = [
            '3.5' => V35Migration::SLUG,
            '3.4' => '20240924_000001_v3_4',
            '3.3' => '20240101_000001_v3_3_book_status_schedule',
            '2.2' => '20230801_000001_v2_2_customer_id_nullable',
            '2.0' => '20230601_000001_v2_0_booking_model',
            '1.1' => '20230101_000001_v1_1_payment_status',
        ];

        $last = '';
        foreach ( $version_map as $version => $slug ) {
            if ( version_compare( $v, $version, '>=' ) ) {
                $last = $slug;
                break;
            }
        }

        update_option( self::LAST_OPTION, $last, false );
        return $last;
    }

    /**
     * Appointments with exactly one booking that has no customer, and that booking: legacy rows keyed
     * by appointment alone can belong only to it.
     *
     * @param string $booking_table
     */
    private static function single_guest_booking_sql( string $booking_table ): string {
        return "(
                SELECT `appointment_id`, MIN( `booking_id` ) AS `booking_id`
                FROM $booking_table
                WHERE `customer_id` IS NULL
                GROUP BY `appointment_id`
                HAVING COUNT(*) = 1
            )";
    }

    private static function has_data(): bool {
        global $wpdb;
        $appt_table  = AppointmentModel::get_tablename();
        $agent_table = AgentModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        return (bool) $wpdb->get_var( "SELECT 1 FROM $appt_table UNION ALL SELECT 1 FROM $agent_table LIMIT 1;" );
    }

    /**
     * The oldest version this site's tables can be from. Runs after Schema::create_tables(), which adds
     * missing tables and columns but drops none, so each check looks for rows still in an old shape:
     * - before 2.0, bookings lived in `bookster_appointment_customers`: rows there for live appointments,
     *   and none in `bookster_bookings`;
     * - before 3.3, the status lived on the appointment: that column is still there and a booking of a live
     *   appointment has none, or an agent's weekly schedule lacks `weeklyPatternEnabled`.
     * Re-running v2.0 or v3.3 on a later site is not safe: v2.0 brings back legacy bookings and links
     * customerless payments to the first booking, v3.3 clears the saved schedule of agents who turned it off.
     */
    private static function version_from_tables(): string {
        global $wpdb;
        $appt_table    = AppointmentModel::get_tablename();
        $booking_table = BookingModel::get_tablename();
        $agent_table   = AgentModel::get_tablename();
        $legacy_table  = $wpdb->prefix . 'bookster_appointment_customers';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s;', $wpdb->esc_like( $legacy_table ) ) )
            && ! $wpdb->get_var( "SELECT 1 FROM $booking_table LIMIT 1;" )
            && $wpdb->get_var( "SELECT 1 FROM $legacy_table AS l INNER JOIN $appt_table AS a ON a.`appointment_id` = l.`appointment_id` LIMIT 1;" )
        ) {
            return '1.0';
        }
        $unconverted_schedule   = $wpdb->get_var(
            "SELECT 1 FROM $agent_table
            WHERE `weekly_schedule_enabled` = 1 AND `weekly_schedule` <> '' AND `weekly_schedule` NOT LIKE '%weeklyPatternEnabled%' LIMIT 1;"
        );
        $booking_without_status = $wpdb->get_var( "SHOW COLUMNS FROM $appt_table LIKE 'book_status';" )
            && $wpdb->get_var( "SELECT 1 FROM $booking_table AS b INNER JOIN $appt_table AS a ON a.`appointment_id` = b.`appointment_id` WHERE b.`book_status` IS NULL LIMIT 1;" );
        // phpcs:enable
        return $unconverted_schedule || $booking_without_status ? '2.0' : '3.3';
    }

    // phpcs:disable
    public static function migrate_v1_1() {
        global $wpdb;
        $appt_table        = AppointmentModel::get_tablename();
        $transaction_table = TransactionModel::get_tablename();

        $result = $wpdb->query(
            $wpdb->prepare(
                "UPDATE $appt_table SET payment_status = %s WHERE payment_status = %s;",
                'complete',
                'paid'
            )
        );

        if ( false === $result ) {
            throw new \Exception( esc_html( 'Error Migrate Version 1.1: ' . $wpdb->last_error ) );
        }

        $result = $wpdb->query(
            "ALTER TABLE $transaction_table MODIFY appointment_id bigint(20) unsigned;"
        );

        if ( false === $result ) {
            throw new \Exception( esc_html( 'Error Migrate Version 1.1: ' . $wpdb->last_error ) );
        }
    }
    // phpcs:enable

    public static function migrate_v2_0() {
        BookingModelMigration::do_migration_v2_0();
    }

    // phpcs:disable
    public static function migrate_v2_2() {
        global $wpdb;
        $booking_table = BookingModel::get_tablename();

        $result = $wpdb->query(
            "ALTER TABLE $booking_table MODIFY COLUMN customer_id bigint(20) unsigned NULL;"
        );

        if ( false === $result ) {
            throw new \Exception( esc_html( 'Error Migrate Version 2.2: ' . $wpdb->last_error ) );
        }
    }
    // phpcs:enable

    public static function migrate_v3_3() {
        global $wpdb;
        $booking_table = BookingModel::get_tablename();
        $appt_table    = AppointmentModel::get_tablename();

        $result_set_default_book_status = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "UPDATE $booking_table AS booking
            INNER JOIN $appt_table AS appt
            ON appt.`appointment_id` = booking.`appointment_id`
            SET booking.`book_status` = appt.`book_status`
            WHERE booking.`book_status` IS NULL;"
        );

        /** @var AgentModel[] */
        $agents = AgentModel::all();

        foreach ( $agents as $agent ) {
            $weekly_schedule_enabled = $agent->weekly_schedule_enabled;
            $weekly_schedule         = $agent->weekly_schedule;

            if ( $weekly_schedule_enabled === true && ! empty( $weekly_schedule ) ) {
                // check migration already run
                if ( isset( $weekly_schedule['weeklyPatternEnabled'] ) ) {
                    continue;
                }

                // keep old weekly_schedule with new pattern
                $updated_weekly_schedule = [
                    'weekly'               => $weekly_schedule,
                    'weeklyPatternEnabled' => false,
                ];
                $agent->update(
                    [
                        'weekly_schedule_enabled' => true,
                        'weekly_schedule'         => wp_json_encode( $updated_weekly_schedule ),
                    ]
                );
            } else {
                // reset old weekly_schedule if missing
                $agent->update(
                    [
                        'weekly_schedule_enabled' => false,
                        'weekly_schedule'         => '',
                    ]
                );
            }//end if
        }//end foreach

        if ( false === $result_set_default_book_status ) {
            throw new \Exception( esc_html( 'Error Migrate Booking Model V3.3: ' . $wpdb->last_error ) );
        }
    }

    /**
     * Safe to run again after a failure: each step fills only rows still empty or at their default.
     * Capacity is the exception, as an admin can set an appointment back to 1: a pre-release site that ran
     * the dev capacity slug skips it, and gets the seats it missed from migrate_v3_4_prerelease().
     *
     * @param string $ran The last slug this site ran.
     */
    public static function migrate_v3_4( string $ran = '' ) {
        self::migrate_v3_4_booking_keys();
        self::migrate_v3_4_booking_seats();
        if ( $ran < self::DEV_CAPACITY_SLUG ) {
            self::migrate_v3_4_capacity();
        }
    }

    /**
     * The parts of the v3.4 upgrade added after pre-release sites ran migrate_v3_4() or the three dev
     * slugs: guest payments linked to their booking, and capacity raised to the seats stored. Neither can
     * undo an admin's change, so every upgrading site runs it.
     */
    public static function migrate_v3_4_prerelease() {
        self::migrate_v3_4_guest_transactions();
        self::migrate_v3_4_capacity_to_seats();
    }

    /**
     * Gives every service the rows `ServiceRows` promises. Services saved before row ids existed booked
     * with no row, so the form and the server disagreed on the deposit. Runs on every upgrading site,
     * and a second run changes nothing. A service that can't be read is logged and left as it is, so one
     * bad row doesn't hold back the upgrade.
     */
    public static function migrate_v3_4_service_rows() {
        global $wpdb;
        $table    = ServiceModel::get_tablename();
        $services = $wpdb->get_results( "SELECT `service_id`, `price`, `duration`, `booking_unit`, `advanced_duration` FROM $table;" ); // phpcs:ignore WordPress.DB
        if ( null === $services || '' !== $wpdb->last_error ) {
            throw new \Exception( esc_html( 'Reading services: ' . $wpdb->last_error ) );
        }

        $pro_on = ProFeatures::on();
        foreach ( $services as $service ) {
            $stored = null === $service->advanced_duration || '' === $service->advanced_duration ? [] : json_decode( $service->advanced_duration, true );
            if ( ! is_array( $stored ) ) {
                Logger::log_warning( 'Service rows upgrade: unreadable advanced_duration', [ 'service_id' => (int) $service->service_id ], true );
                continue;
            }

            $fixed = ServiceRows::for_upgrade( $stored, $service->price, $service->duration, (string) ( $service->booking_unit ?? ServiceLength::UNIT_SLOT ), $pro_on );
            if ( $fixed['disagreed'] ) {
                Logger::log_warning(
                    'Service rows upgrade: row 1 and the service columns disagreed',
                    [
                        'service_id' => (int) $service->service_id,
                        'kept'       => $pro_on ? 'row 1' : 'columns',
                        'price'      => $service->price,
                        'duration'   => $service->duration,
                        'row'        => $stored[0] ?? null,
                    ],
                    true
                );
            }
            if ( $fixed['rows'] === $stored && ! $fixed['disagreed'] ) {
                continue;
            }

            $updated = $wpdb->update( // phpcs:ignore WordPress.DB
                $table,
                [
                    'price'             => $fixed['price'],
                    'duration'          => $fixed['duration'],
                    'advanced_duration' => wp_json_encode( $fixed['rows'] ),
                ],
                [ 'service_id' => (int) $service->service_id ]
            );
            if ( false === $updated ) {
                throw new \Exception( esc_html( 'Updating service rows: ' . $wpdb->last_error ) );
            }
        }//end foreach

        do_action( 'bookster_records_changed' );
    }

    /**
     * Backfills `appointments.capacity` for existing appointments booked through a
     * group-enabled service, so no appointment starts out "over capacity" after this
     * column exists. Ordinary appointments keep the column's default of 1.
     *
     * Capacity = GREATEST(1, service's configured totalPeopleCapacity, non-canceled seats), at most
     * the column's 65535. Runs after migrate_v3_4_booking_seats() so it counts the seats stored, not
     * its own reading of the meta. Only appointments still at the default 1 are filled, so a re-run
     * keeps a capacity an admin changed. An invalid service meta is skipped: MySQL errors on it.
     */
    public static function migrate_v3_4_capacity() {
        global $wpdb;
        $appt_table         = AppointmentModel::get_tablename();
        $service_meta_table = ServiceMetaModel::get_tablename();
        $booking_table      = BookingModel::get_tablename();

        $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "UPDATE $appt_table AS appt
            INNER JOIN $service_meta_table AS servmeta
                ON servmeta.`service_id` = appt.`service_id`
                AND servmeta.`meta_key` = 'addonGroup'
            SET appt.`capacity` = LEAST( 65535, GREATEST(
                1,
                COALESCE( CAST( JSON_UNQUOTE( JSON_EXTRACT( servmeta.`meta_value`, '$.totalPeopleCapacity' ) ) AS UNSIGNED ), 0 ),
                COALESCE( (
                    SELECT SUM( b.`seats` )
                    FROM $booking_table AS b
                    WHERE b.`appointment_id` = appt.`appointment_id`
                    AND b.`book_status` <> 'canceled'
                ), 0 )
            ) )
            WHERE appt.`capacity` = 1
            AND " . self::group_service_sql() . ';'
        );

        if ( false === $result ) {
            throw new \Exception( esc_html( 'Error Migrate Version 3.4 (capacity backfill): ' . $wpdb->last_error ) );
        }
    }

    /** Raises a group appointment's capacity to its non-canceled seats; never lowers it. */
    public static function migrate_v3_4_capacity_to_seats() {
        global $wpdb;
        $appt_table         = AppointmentModel::get_tablename();
        $service_meta_table = ServiceMetaModel::get_tablename();
        $booking_table      = BookingModel::get_tablename();

        $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "UPDATE $appt_table AS appt
            INNER JOIN $service_meta_table AS servmeta
                ON servmeta.`service_id` = appt.`service_id`
                AND servmeta.`meta_key` = 'addonGroup'
            INNER JOIN (
                SELECT `appointment_id`, SUM( `seats` ) AS `seats`
                FROM $booking_table
                WHERE `book_status` <> 'canceled'
                GROUP BY `appointment_id`
            ) AS taken ON taken.`appointment_id` = appt.`appointment_id`
            SET appt.`capacity` = LEAST( 65535, taken.`seats` )
            WHERE taken.`seats` > appt.`capacity`
            AND " . self::group_service_sql() . ';'
        );

        if ( false === $result ) {
            throw new \Exception( esc_html( 'Error Migrate Version 3.4 (capacity to seats): ' . $wpdb->last_error ) );
        }
    }

    /** A group service's meta (`servmeta`); an invalid meta is not one, as MySQL errors on it. */
    private static function group_service_sql(): string {
        return "CASE WHEN JSON_VALID( servmeta.`meta_value` ) THEN
                JSON_UNQUOTE( JSON_EXTRACT( servmeta.`meta_value`, '$.groupBookingEnabled' ) ) = 'true'
                AND JSON_UNQUOTE( JSON_EXTRACT( servmeta.`meta_value`, '$.multipleCustomersEnabled' ) ) = 'true'
            ELSE 0 END";
    }

    public static function migrate_v3_4_booking_keys() {
        global $wpdb;
        $booking_meta_table = BookingMetaModel::get_tablename();
        $transaction_table  = TransactionModel::get_tablename();
        $booking_table      = BookingModel::get_tablename();

        $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "UPDATE $booking_meta_table AS bm
            INNER JOIN $booking_table AS b
                ON b.`appointment_id` = bm.`appointment_id`
                AND b.`customer_id` = bm.`customer_id`
            SET bm.`booking_id` = b.`booking_id`
            WHERE bm.`booking_id` IS NULL;"
        );

        if ( false === $result ) {
            throw new \Exception( esc_html( 'Error Migrate Version 3.4 (booking_metas booking_id): ' . $wpdb->last_error ) );
        }

        $key_exists = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT COUNT(*) FROM information_schema.statistics
                WHERE table_schema = DATABASE() AND table_name = %s AND index_name = 'meta_key_idx';",
                $booking_meta_table
            )
        );
        if ( $key_exists ) {
            $wpdb->query( "ALTER TABLE $booking_meta_table DROP KEY meta_key_idx;" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }

        $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "UPDATE $transaction_table AS t
            INNER JOIN $booking_table AS b
                ON b.`appointment_id` = t.`appointment_id`
                AND b.`customer_id` = t.`customer_id`
            SET t.`booking_id` = b.`booking_id`
            WHERE t.`booking_id` IS NULL;"
        );

        if ( false === $result ) {
            throw new \Exception( esc_html( 'Error Migrate Version 3.4 (transactions booking_id): ' . $wpdb->last_error ) );
        }
    }

    public static function migrate_v3_4_guest_transactions() {
        global $wpdb;
        $transaction_table    = TransactionModel::get_tablename();
        $single_guest_booking = self::single_guest_booking_sql( BookingModel::get_tablename() );

        // A payment on a booking with no customer (added by staff) matches only when the appointment
        // has one such booking.
        $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "UPDATE $transaction_table AS t
            INNER JOIN $single_guest_booking AS guest ON guest.`appointment_id` = t.`appointment_id`
            SET t.`booking_id` = guest.`booking_id`
            WHERE t.`booking_id` IS NULL
            AND t.`customer_id` IS NULL;"
        );

        if ( false === $result ) {
            throw new \Exception( esc_html( 'Error Migrate Version 3.4 (guest transactions booking_id): ' . $wpdb->last_error ) );
        }
    }

    /**
     * Copies the group addon's attendee count into the core `bookings.seats` column.
     *
     * Reads booking meta `addonGroup` (`{"numberOfAttendees": n}`), linked by `booking_id`
     * (filled by migrate_v3_4_booking_keys()). Guest metas were keyed by appointment with
     * customer_id 0 and never got a booking_id; they are matched when the appointment has
     * exactly one guest booking (several guests shared one row, so the value is unknown).
     * Invalid JSON and out-of-range values fall back to 1. Only bookings still at the default 1 seat
     * are filled, so a re-run keeps seats an admin changed. The meta rows are deleted by a later step,
     * {@see V35Migration::delete_group_booking_meta()}.
     */
    public static function migrate_v3_4_booking_seats() {
        global $wpdb;
        $booking_table        = BookingModel::get_tablename();
        $single_guest_booking = self::single_guest_booking_sql( $booking_table );
        $booking_meta_table   = BookingMetaModel::get_tablename();

        $seats = "CASE WHEN JSON_VALID( bm.`meta_value` ) THEN
                LEAST( 65535, GREATEST( 1, COALESCE( CAST( JSON_UNQUOTE( JSON_EXTRACT( bm.`meta_value`, '$.numberOfAttendees' ) ) AS SIGNED ), 1 ) ) )
            ELSE 1 END";

        $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "UPDATE $booking_table AS b
            INNER JOIN $booking_meta_table AS bm
                ON bm.`booking_id` = b.`booking_id`
                AND bm.`meta_key` = 'addonGroup'
            SET b.`seats` = $seats
            WHERE b.`seats` = 1;"
        );

        if ( false === $result ) {
            throw new \Exception( esc_html( 'Error Migrate Version 3.4 (booking seats): ' . $wpdb->last_error ) );
        }

        $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "UPDATE $booking_table AS b
            INNER JOIN $single_guest_booking AS guest ON guest.`booking_id` = b.`booking_id`
            INNER JOIN $booking_meta_table AS bm
                ON bm.`appointment_id` = b.`appointment_id`
                AND bm.`customer_id` = 0
                AND bm.`booking_id` IS NULL
                AND bm.`meta_key` = 'addonGroup'
            SET b.`seats` = $seats
            WHERE b.`seats` = 1;"
        );

        if ( false === $result ) {
            throw new \Exception( esc_html( 'Error Migrate Version 3.4 (guest booking seats): ' . $wpdb->last_error ) );
        }
    }
}
