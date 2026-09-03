<?php
namespace Bookster\Models\Migrations;

use Bookster\Features\Logger;
use Bookster\Models\AgentModel;
use Bookster\Models\AppointmentModel;
use Bookster\Models\TransactionModel;
use Bookster\Models\BookingModel;

/**
 * Core Migrations
 */
class Migrations {

    public static function do_migrations( $previous_version ) {
        if ( '0.0.0' !== $previous_version && version_compare( $previous_version, '1.1', '<' ) ) {
            self::exec_migration( [ self::class, 'migrate_v1_1' ] );
        }
        if ( '0.0.0' !== $previous_version && version_compare( $previous_version, '2.0', '<' ) ) {
            self::exec_migration( [ self::class, 'migrate_v2_0' ] );
        }
        if ( '0.0.0' !== $previous_version && version_compare( $previous_version, '2.2', '<' ) ) {
            self::exec_migration( [ self::class, 'migrate_v2_2' ] );
        }
        if ( '0.0.0' !== $previous_version && version_compare( $previous_version, '3.3', '<' ) ) {
            self::exec_migration( [ self::class, 'migrate_v3_3' ] );
        }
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

    public static function exec_migration( $callback ) {
        try {
            $callback();
        } catch ( \Throwable $ex ) {
            Logger::log_throwable( $ex, true );
            throw $ex;
        }
    }
}
