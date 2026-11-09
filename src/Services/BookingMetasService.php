<?php
namespace Bookster\Services;

use Bookster\Models\BookingMetaModel;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Booking -> Meta Service
 *
 * @method static BookingMetasService get_instance()
 */
class BookingMetasService extends BaseService {
    use SingletonTrait;

    /**
     * @param  int $booking_id
     * @return BookingMetaModel[]
     */
    public function get_by_booking_id( $booking_id ) {
        return BookingMetaModel::where( [ 'booking_id' => $booking_id ] );
    }

    /**
     * Raw meta values for a page of booking rows. Metas match on `booking_id`; metas saved without
     * one match a customer booking on (appointment_id, customer_id). The newest row wins.
     *
     * @param array[] $rows     Booking rows with booking_id, appointment_id, customer_id.
     * @param string  $meta_key Exact key, or a LIKE pattern when `$like`.
     * @param bool    $like
     * @return array<int, array<string, string>> booking_id => meta_key => raw meta_value
     */
    public function raw_for_booking_rows( array $rows, string $meta_key, bool $like = false ): array {
        global $wpdb;

        $booking_ids = array_values( array_unique( array_map( 'intval', array_column( $rows, 'booking_id' ) ) ) );
        if ( empty( $booking_ids ) ) {
            return [];
        }

        $by_customer = [];
        foreach ( $rows as $row ) {
            if ( ! empty( $row['customer_id'] ) ) {
                $by_customer[ (int) $row['appointment_id'] . ':' . (int) $row['customer_id'] ][] = (int) $row['booking_id'];
            }
        }

        $tablename = BookingMetaModel::get_tablename();
        $columns   = 'booking_meta_id, booking_id, appointment_id, customer_id, meta_key, meta_value';
        $key_match = $like ? $wpdb->prepare( 'meta_key LIKE %s', $meta_key ) : $wpdb->prepare( 'meta_key = %s', $meta_key );
        // Two selects, so each one can use the (booking_id, meta_key) index.
        $query = "SELECT $columns FROM $tablename WHERE " . BookingMetaModel::build_in_query( $booking_ids, '%d', 'booking_id' ) . " AND $key_match";
        if ( ! empty( $by_customer ) ) {
            $appt_ids = array_values( array_unique( array_map( 'intval', array_column( $rows, 'appointment_id' ) ) ) );
            $query   .= " UNION ALL SELECT $columns FROM $tablename WHERE booking_id IS NULL AND customer_id <> 0 AND "
                . BookingMetaModel::build_in_query( $appt_ids, '%d', 'appointment_id' ) . " AND $key_match";
        }
        $metas = $wpdb->get_results( $query . ' ORDER BY booking_meta_id', ARRAY_A ); // phpcs:ignore WordPress.DB
        $this->validate_wpdb_query();

        $values = [];
        foreach ( $metas as $meta ) {
            $targets = null !== $meta['booking_id']
                ? [ (int) $meta['booking_id'] ]
                : ( $by_customer[ (int) $meta['appointment_id'] . ':' . (int) $meta['customer_id'] ] ?? [] );
            foreach ( $targets as $booking_id ) {
                $values[ $booking_id ][ $meta['meta_key'] ] = $meta['meta_value'];
            }
        }
        return $values;
    }

    /**
     * Upsert meta value for a booking, keyed by booking_id.
     *
     * @param  int    $booking_id
     * @param  int    $appointment_id
     * @param  int    $customer_id
     * @param  string $meta_key
     * @param  mixed  $meta_value
     * @return void
     */
    public function upsert_by_booking_id( $booking_id, $appointment_id, $customer_id, $meta_key, $meta_value ) {
        global $wpdb;
        $tablename = BookingMetaModel::get_tablename();

        $query = $wpdb->prepare(
            "INSERT INTO $tablename (booking_id, appointment_id, customer_id, meta_key, meta_value) VALUES (%d, %d, %d, %s, %s)
            ON DUPLICATE KEY UPDATE meta_value = VALUES( meta_value )",
            $booking_id,
            $appointment_id,
            $customer_id,
            $meta_key,
            wp_json_encode( $meta_value )
        );
        $this->exec_wpdb_query( $query );
    }

    /**
     * Upsert multiple meta values for a booking, keyed by booking_id.
     *
     * @param  int   $booking_id
     * @param  int   $appointment_id
     * @param  int   $customer_id
     * @param  array $meta_input [meta_key => meta_value] null value deletes the meta.
     * @return void
     */
    public function upsert_multiple_by_booking_id( $booking_id, $appointment_id, $customer_id, $meta_input ) {
        global $wpdb;

        foreach ( $meta_input as $key => $value ) {
            if ( null === $value ) {
                BookingMetaModel::delete_where(
                    [
                        'booking_id' => $booking_id,
                        'meta_key'   => $key,
                    ]
                );
            }
        }

        $upsert_input = array_filter( $meta_input, fn( $v ) => null !== $v );

        if ( empty( $upsert_input ) ) {
            return;
        }

        $upsert_args = [];
        foreach ( $upsert_input as $key => $value ) {
            $upsert_args[] = [ $booking_id, $appointment_id, $customer_id, $key, wp_json_encode( $value ) ];
        }

        $tablename = BookingMetaModel::get_tablename();
        $query     = call_user_func_array(
            [ $wpdb, 'prepare' ],
            array_merge(
                [
                    "INSERT INTO $tablename (booking_id, appointment_id, customer_id, meta_key, meta_value) VALUES "
                    . implode( ', ', array_fill( 0, count( $upsert_input ), '(%d, %d, %d, %s, %s)' ) )
                    . ' ON DUPLICATE KEY UPDATE meta_value = VALUES( meta_value )',
                ],
                ...$upsert_args
            )
        );
        $this->exec_wpdb_query( $query );
    }

    /**
     * @param  int $booking_id
     * @return bool
     */
    public function delete_by_booking_id( $booking_id ) {
        $success = BookingMetaModel::delete_where( [ 'booking_id' => $booking_id ] );

        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Deleting Booking Meta: ' . $wpdb->last_error ) );
        }

        return $success;
    }

    /**
     * @deprecated Use get_by_booking_id().
     * @param  int $appointment_id
     * @param  int $customer_id
     * @return BookingMetaModel[]
     */
    public function get_by_booking( $appointment_id, $customer_id ) {
        return BookingMetaModel::where(
            [
                'appointment_id' => $appointment_id,
                'customer_id'    => $customer_id,
            ]
        );
    }

    /**
     * @param  int    $appointment_id
     * @param  int    $customer_id
     * @param  string $meta_key
     * @return BookingMetaModel|null
     */
    public function get_by_meta_key( $appointment_id, $customer_id, $meta_key ) {
        return BookingMetaModel::find_where(
            [
                'appointment_id' => $appointment_id,
                'customer_id'    => $customer_id,
                'meta_key'       => $meta_key,
            ]
        );
    }

    /**
     * @param  int    $appointment_id
     * @param  int    $customer_id
     * @param  string $meta_key
     * @param mixed  $meta_value
     * @return BookingMetaModel
     */
    public function insert( $appointment_id, $customer_id, $meta_key, $meta_value = '' ) {
        $meta_model = BookingMetaModel::insert(
            BookingMetaModel::prepare_saved_data(
                [
                    'appointment_id' => $appointment_id,
                    'customer_id'    => $customer_id,
                    'meta_key'       => $meta_key,
                    'meta_value'     => $meta_value,
                ]
            )
        );

        if ( false === $meta_model ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Booking Meta: ' . $wpdb->last_error ) );
        }

        return $meta_model;
    }

    /**
     * @param  int    $appointment_id
     * @param  int    $customer_id
     * @param  string $meta_key
     * @param mixed  $meta_value
     * @return BookingMetaModel
     */
    public function update( $appointment_id, $customer_id, $meta_key, $meta_value = '' ) {
        $meta_model = BookingMetaModel::update_where(
            BookingMetaModel::prepare_saved_data( [ 'meta_value' => $meta_value ] ),
            [
                'appointment_id' => $appointment_id,
                'customer_id'    => $customer_id,
                'meta_key'       => $meta_key,
            ]
        );

        if ( false === $meta_model ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Booking Meta: ' . $wpdb->last_error ) );
        }

        return $meta_model;
    }

    /**
     * @param  int    $appointment_id
     * @param  int    $customer_id
     * @param  string $meta_key
     * @return bool
     */
    public function delete_by_metakey( $appointment_id, $customer_id, $meta_key ) {
        $success = BookingMetaModel::delete_where(
            [
                'appointment_id' => $appointment_id,
                'customer_id'    => $customer_id,
                'meta_key'       => $meta_key,
            ]
        );

        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Deleting Booking Meta: ' . $wpdb->last_error ) );
        }

        return $success;
    }

    /**
     * @deprecated Use delete_by_booking_id().
     * @param  int $appointment_id
     * @param  int $customer_id
     * @return bool
     */
    public function delete_by_booking( $appointment_id, $customer_id ) {
        $success = BookingMetaModel::delete_where(
            [
                'appointment_id' => $appointment_id,
                'customer_id'    => $customer_id,
            ]
        );

        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Deleting Booking Meta: ' . $wpdb->last_error ) );
        }

        return $success;
    }

    /**
     * @param  int $appointment_id
     * @return bool
     */
    public function delete_by_appt_id( $appointment_id ) {
        $success = BookingMetaModel::delete_where(
            [
                'appointment_id' => $appointment_id,
            ]
        );

        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Deleting Booking Meta: ' . $wpdb->last_error ) );
        }

        return $success;
    }

    /**
     * @deprecated Use upsert_by_booking_id().
     *
     * @param  int    $appointment_id
     * @param  int    $customer_id
     * @param  string $meta_key
     * @param  mixed  $meta_value
     * @return void
     */
    public function upsert( $appointment_id, $customer_id, $meta_key, $meta_value ) {
        global $wpdb;
        $booking_metas_tablename = BookingMetaModel::get_tablename();

        $query = $wpdb->prepare(
            "INSERT INTO $booking_metas_tablename (appointment_id, customer_id, meta_key, meta_value) VALUES (%d, %d, %s, %s)
            ON DUPLICATE KEY UPDATE meta_value = VALUES( meta_value )",
            $appointment_id,
            $customer_id,
            $meta_key,
            wp_json_encode( $meta_value )
        );
        $this->exec_wpdb_query( $query );
    }

    /**
     * @deprecated Use upsert_multiple_by_booking_id().
     *
     * @param  int   $appointment_id
     * @param  int   $customer_id
     * @param  array $meta_input [meta_key => meta_value] meta_value can be null to delete meta.
     * @return void
     */
    public function upsert_multiple( $appointment_id, $customer_id, $meta_input ) {
        global $wpdb;

        foreach ( $meta_input as $key => $value ) {
            if ( null === $value ) {
                $this->delete_by_metakey( $appointment_id, $customer_id, $key );
            }
        }

        $upsert_intput = array_filter(
            $meta_input,
            function ( $value ) {
                return null !== $value;
            }
        );

        if ( empty( $upsert_intput ) ) {
            return;
        }

        $upsert_args = [];
        foreach ( $upsert_intput as $key => $value ) {
            $upsert_args[] = [
                $appointment_id,
                $customer_id,
                $key,
                wp_json_encode( $value ),
            ];
        }

        $booking_metas_tablename = BookingMetaModel::get_tablename();
        $query                   = call_user_func_array(
            [ $wpdb, 'prepare' ],
            array_merge(
                [
                    "INSERT INTO $booking_metas_tablename (appointment_id, customer_id, meta_key, meta_value) VALUES "
                    . implode( ', ', array_fill( 0, count( $upsert_intput ), '(%d, %d, %s, %s)' ) )
                    . ' ON DUPLICATE KEY UPDATE meta_value = VALUES( meta_value )',
                ],
                ...$upsert_args
            )
        );
        $this->exec_wpdb_query( $query );
    }

    /**
     * Prepare payload. Make sure Frontend receive object instead of array.
     *
     * @param array $meta_models
     * @return array
     */
    public function to_json_object( $meta_models ) {
        if ( empty( $meta_models ) ) {
            return [ 'emptyObj' => true ];
        }

        $metas = [];
        foreach ( $meta_models as $meta_model ) {
            $metas[ $meta_model->meta_key ] = $meta_model->meta_value;
        }

        return $metas;
    }
}
