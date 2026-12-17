<?php
namespace Bookster\Services;

use Bookster\Features\Auth\CustomerOwnership;
use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Models\CustomerModel;
use Bookster\Models\AssignmentModel;
use Bookster\Models\AssignmentMetaModel;
use Bookster\Models\BookingModel;
use Bookster\Models\BookingMetaModel;
use Bookster\Models\AppointmentModel;
use Bookster\Models\AppointmentMetaModel;
use Bookster\Models\CustomerMetaModel;
use Bookster\Models\TransactionModel;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Errors\ForbiddenException;
use Bookster\Models\Database\QueryBuilder;

/**
 * Customers Service
 *
 * @method static CustomersService get_instance()
 */
class CustomersService extends BaseService {
    use SingletonTrait;

    /** @var SettingsService */
    private $settings_service;
    /** @var WPUsersService */
    private $wp_users_service;

    protected function __construct() {
        $this->settings_service = SettingsService::get_instance();
        $this->wp_users_service = WPUsersService::get_instance();
    }

    public function count_where( array $args ): int {
        $count = CustomerModel::count( $this->prepare_count_args( $args ) );
        $this->validate_wpdb_query();

        return $count;
    }

    /**
     * @param array $args
     * @return CustomerModel[]
     */
    public function find_where_with_info( array $args ): array {
        $builder   = $this->create_builder_find_where_with_info( $this->prepare_where_args( $args ) );
        $customers = $builder->get();
        $this->validate_wpdb_query();

        return array_map( [ CustomerModel::class, 'init_from_data' ], $this->hydrate_rows( $customers ) );
    }

    /**
     * @param array $args
     * @return CustomerModel|null
     */
    public function find_one_with_info( array $args ) {
        $builder    = $this->create_builder_find_where_with_info( $this->prepare_where_args( $args ) );
        $attributes = $builder->first();
        $this->validate_wpdb_query();

        return ! empty( $attributes ) ? CustomerModel::init_from_data( $this->hydrate_rows( [ $attributes ] )[0] ) : null;
    }

    /**
     * Select Customer by ID with Included Info.
     *
     * @param int $customer_id
     * @return CustomerModel
     */
    public function find_by_id_with_info( int $customer_id ): CustomerModel {
        $builder    = $this->create_builder_find_where_with_info( [ 'customer.customer_id' => $customer_id ] );
        $attributes = $builder->first();
        $this->validate_wpdb_query();

        if ( ! $attributes ) {
            throw new NotFoundException( 'Customer Not Found', ObjectTypeEnum::CUSTOMER, $customer_id );
        }

        return CustomerModel::init_from_data( $this->hydrate_rows( [ $attributes ] )[0] );
    }

    /**
     * Select Customer by ID.
     *
     * @param int $customer_id
     * @return CustomerModel
     */
    public function find_by_id( int $customer_id ): CustomerModel {
        $customer = CustomerModel::find( $customer_id );
        if ( ! $customer ) {
            throw new NotFoundException( 'Customer Not Found', ObjectTypeEnum::CUSTOMER, $customer_id );
        }
        return $customer;
    }

    public function insert( array $attributes ): CustomerModel {
        if ( $this->is_auto_link_wp_users() ) {
            $attributes['wp_user_id'] = $this->connect(
                $attributes['email'],
                $attributes['first_name'],
                $attributes['last_name']
            );
        }

        $customer = CustomerModel::insert( CustomerModel::prepare_saved_data( $attributes ) );
        if ( is_null( $customer ) ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Customer: ' . $wpdb->last_error ) );
        }

        return $this->find_by_id_with_info( $customer->customer_id );
    }

    public function update( int $customer_id, array $data ): CustomerModel {
        $customer = CustomerModel::find( $customer_id );
        if ( ! $customer ) {
            throw new NotFoundException( 'Customer Not Found', ObjectTypeEnum::CUSTOMER, $customer_id );
        }

        $success = $customer->update( CustomerModel::prepare_saved_data( $data ) );
        if ( false === $success ) {
            global $wpdb;
            throw new \Exception( esc_html( 'Error Saving Customer: ' . $wpdb->last_error ) );
        }
        return $this->find_by_id_with_info( $customer->customer_id );
    }

    public function connect( string $email, string $first_name, string $last_name ): int {
        return $this->wp_users_service->maybe_generate_wp_user(
            $email,
            $first_name,
            $last_name
        );
    }

    public function delete( int $customer_id ): bool {
        $customer = CustomerModel::find( $customer_id );
        if ( ! $customer ) {
            throw new NotFoundException( 'Customer Not Found', ObjectTypeEnum::CUSTOMER, $customer_id );
        }

        $customer_table      = CustomerModel::get_tablename();
        $customer_meta_table = CustomerMetaModel::get_tablename();

        $appointment_table      = AppointmentModel::get_tablename();
        $appointment_meta_table = AppointmentMetaModel::get_tablename();
        $assignment_table       = AssignmentModel::get_tablename();
        $assignment_meta_table  = AssignmentMetaModel::get_tablename();
        $booking_table          = BookingModel::get_tablename();
        $booking_meta_table     = BookingMetaModel::get_tablename();

        global $wpdb;
        // Money rows outlive the customer; gateway meta holds only the provider's ids.
        if ( false === TransactionModel::update_where( [ 'customer_id' => null ], [ 'customer_id' => $customer_id ] ) ) {
            throw new \Exception( esc_html( 'Error Unlinking Customer Payments: ' . $wpdb->last_error ) );
        }
        /**
         * A customer is being removed: an add-on removes what belongs to them (package purchases) in the
         * same database write. Money rows already lost the customer and stay.
         *
         * @param int $customer_id
         */
        do_action( 'bookster_customer_deleted', $customer_id );
        // Every booking in the appointments the query below deletes, other customers' too.
        $booking_ids = array_map(
            'intval',
            $wpdb->get_col( // phpcs:ignore WordPress.DB
                $wpdb->prepare(
                    "SELECT DISTINCT booking_of_appointment.booking_id FROM $booking_table as booking
                    JOIN $booking_table as booking_of_appointment ON booking_of_appointment.appointment_id = booking.appointment_id
                    WHERE booking.customer_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $customer_id
                )
            )
        );
        /** This action is documented in AppointmentsService::delete(). */
        do_action( 'bookster_bookings_deleting', $booking_ids, $customer_id );
        $query  = $wpdb->prepare(
            "DELETE customer, customer_meta, booking,
                appointment, appointment_meta_of_appointment, assignment_of_appointment, assignment_meta_of_appointment, booking_of_appointment, booking_meta_of_appointment
            FROM $customer_table as customer
            LEFT JOIN $customer_meta_table as customer_meta ON customer_meta.customer_id = customer.customer_id

            LEFT JOIN $booking_table as booking ON booking.customer_id = customer.customer_id
            LEFT JOIN $appointment_table as appointment ON appointment.appointment_id = booking.appointment_id
            LEFT JOIN $appointment_meta_table as appointment_meta_of_appointment ON appointment_meta_of_appointment.appointment_id = appointment.appointment_id

            LEFT JOIN $assignment_table as assignment_of_appointment ON assignment_of_appointment.appointment_id = appointment.appointment_id
            LEFT JOIN $assignment_meta_table as assignment_meta_of_appointment ON assignment_meta_of_appointment.appointment_id = assignment_of_appointment.appointment_id

            LEFT JOIN $booking_table as booking_of_appointment ON booking_of_appointment.appointment_id = appointment.appointment_id
            LEFT JOIN $booking_meta_table as booking_meta_of_appointment ON booking_meta_of_appointment.appointment_id = appointment.appointment_id

            WHERE customer.customer_id=%d",
            $customer_id
        );
        $result = $this->exec_wpdb_query( $query, 'Deleting Customer' );
        OrdersService::get_instance()->delete_empty_orders();
        /** This action is documented in AppointmentsService::delete(). */
        do_action( 'bookster_bookings_deleted', $booking_ids, $customer_id );
        return $result;
    }

    public function is_auto_link_wp_users(): bool {
        $permissions_settings = $this->settings_service->get_manager_data()['permissionsSettings'];
        return 'auto' === $permissions_settings['customers_link_wp_users'];
    }

    public function require_customer_is_current_user( int $customer_id ): CustomerModel {
        if ( ! is_user_logged_in() ) {
            throw new ForbiddenException( 'Please Login !!' );
        }

        $customer = $this->find_by_id_with_info( $customer_id );
        if ( null === $customer ) {
            throw new ForbiddenException( "You don't have Permisson to do this !!" );
        }

        $wp_user  = wp_get_current_user();
        $decision = $this->ownership_of( $customer, $wp_user );
        if ( CustomerOwnership::DENY === $decision ) {
            throw new ForbiddenException( "You don't have Permisson to do this !!" );
        }
        if ( CustomerOwnership::LINK === $decision ) {
            $customer->update( [ 'wp_user_id' => $wp_user->ID ] );
        }

        return $customer;
    }

    /**
     * @param CustomerModel $customer
     * @param \WP_User      $wp_user
     * @return string A `CustomerOwnership` constant.
     */
    public function ownership_of( CustomerModel $customer, \WP_User $wp_user ): string {
        return CustomerOwnership::of_record( $customer->wp_user_id, (string) $customer->email, $wp_user );
    }

    public function get_customer_meta( int $customer_id, string $meta_key ) {
        return CustomerMetaModel::find_where(
            [
                'customer_id' => $customer_id,
                'meta_key'    => $meta_key,
            ]
        );
    }

    public function update_customer_meta( int $customer_id, string $meta_key, $meta_value ): CustomerMetaModel {
        $meta_model = $this->get_customer_meta( $customer_id, $meta_key );

        if ( null === $meta_model ) {
            return CustomerMetaModel::insert(
                CustomerMetaModel::prepare_saved_data(
                    [
                        'customer_id' => $customer_id,
                        'meta_key'    => $meta_key,
                        'meta_value'  => $meta_value,
                    ]
                )
            );
        } else {
            $meta_model->update(
                CustomerMetaModel::prepare_saved_data(
                    [
                        'meta_value' => $meta_value,
                    ]
                )
            );

            return $meta_model;
        }//end if
    }

    public function delete_customer_meta( int $customer_id, string $meta_key ) {
        return CustomerMetaModel::delete_where(
            [
                'customer_id' => $customer_id,
                'meta_key'    => $meta_key,
            ]
        );
    }

    public function update_multiple_customer_meta( int $customer_id, array $meta_input ) {
        global $wpdb;
        // Delete all meta input where value = null
        foreach ( $meta_input as $key => $value ) {
            if ( null === $value ) {
                $this->delete_customer_meta( $customer_id, $key );
            }
        }
        $upsert_input = array_filter(
            $meta_input,
            function( $value ) {
                return null !== $value;
            }
        );

        if ( empty( $upsert_input ) ) {
            return;
        }
        $upsert_args = [];
        foreach ( $upsert_input as $key => $value ) {
            $upsert_args[] = [
                $customer_id,
                $key,
                wp_json_encode( $value ),
            ];
        }

        $query = call_user_func_array(
            [ $wpdb, 'prepare' ],
            array_merge(
                [
                    'INSERT INTO `' . $wpdb->prefix . CustomerMetaModel::TABLE . '` (customer_id, meta_key, meta_value) VALUES '
                    . implode( ', ', array_fill( 0, count( $upsert_input ), '(%d, %s, %s)' ) )
                    . ' ON DUPLICATE KEY UPDATE meta_value = VALUES( meta_value )',
                ],
                ...$upsert_args
            )
        );
        $this->exec_wpdb_query( $query );
    }

    /**
     * Import one batch of customers from a CSV file.
     *
     * Every data row lands in one bucket: imported, existing (same email, counted only),
     * errors (not imported) or warnings (imported with changes). Notes name the spreadsheet
     * row, with the header as row 1.
     *
     * @param string $file       Path to the CSV file.
     * @param array  $mapping    Column names keyed by emailColumn, firstNameColumn, lastNameColumn, phoneColumn.
     * @param int    $position   Records after the header read by earlier batches (the previous response's `position`).
     * @param int    $batch_size Data rows to process in this batch.
     */
    public function import_from_csv( $file, $mapping, $position = 0, $batch_size = 100 ) {
        if ( ! is_readable( $file ) ) {
            throw new \Exception( esc_html__( 'The file could not be read.', 'bookster' ) );
        }

        $csv = new \SplFileObject( $file, 'r' );
        // Spreadsheet apps write a UTF-8 BOM first. Skip it before parsing: with the BOM in front,
        // a quoted first header keeps its quotes.
        if ( "\xEF\xBB\xBF" !== $csv->fread( 3 ) ) {
            $csv->rewind();
        }
        // No escape character, so `\` is plain text as in spreadsheets. Blank lines are read as
        // records so row numbers match a spreadsheet; the loops below skip them.
        $read_record = function () use ( $csv ) {
            return $csv->fgetcsv( ',', '"', '' );
        };

        // Records read from the top of the file, header and blank lines included.
        $records = 0;
        $header  = null;
        while ( null === $header && ! $csv->eof() ) {
            $row = $read_record();
            ++$records;
            if ( ! $this->is_blank_record( $row ) ) {
                $header = $row;
            }
        }
        if ( null === $header ) {
            throw new \Exception( esc_html__( 'This file has no column names in the first row.', 'bookster' ) );
        }

        $column_map = array_map( 'trim', array_map( 'strval', $header ) );

        $imported = 0;
        $existing = 0;
        $errors   = [];
        $warnings = [];

        // Resume after the header by reading record by record; `seek()` is not used because on
        // PHP < 8.0.1 it counts lines, not CSV records, and quoted cells may span lines.
        $header_records = $records;
        while ( $records - $header_records < $position && ! $csv->eof() ) {
            $read_record();
            ++$records;
        }

        $batch_count = 0;
        while ( $batch_count < $batch_size && ! $csv->eof() ) {
            $row = $read_record();
            ++$records;
            $row_number = $records;

            // Rows with every cell empty are not data, and the client does not count them either.
            if ( $this->is_blank_record( $row ) ) {
                continue;
            }

            ++$batch_count;

            if ( count( $row ) !== count( $column_map ) ) {
                $errors[] = $this->import_note( $row_number, '', __( 'Wrong number of columns.', 'bookster' ) );
                continue;
            }

            // The first column with a given name wins, as in the dialog's preview.
            $row_data = [];
            foreach ( $column_map as $index => $column ) {
                if ( ! array_key_exists( $column, $row_data ) ) {
                    $row_data[ $column ] = trim( (string) $row[ $index ] );
                }
            }
            $email = $this->import_cell( $row_data, $mapping, 'emailColumn' );

            if ( '' === $email ) {
                $errors[] = $this->import_note( $row_number, '', __( 'Email is missing.', 'bookster' ) );
                continue;
            }

            if ( ! is_email( $email ) ) {
                $errors[] = $this->import_note( $row_number, $email, __( 'Email is not valid.', 'bookster' ) );
                continue;
            }

            if ( CustomerModel::find_where( [ 'email' => $email ] ) ) {
                ++$existing;
                continue;
            }

            $phone         = $this->import_cell( $row_data, $mapping, 'phoneColumn' );
            $phone_dropped = false;
            if ( '' !== $phone ) {
                $phone = preg_replace( '/[\s\-\.\(\)]/', '', $phone );
                if ( ! preg_match( '/^\+?[0-9]{8,}$/', $phone ) ) {
                    $phone         = '';
                    $phone_dropped = true;
                }
            }

            try {
                $customer             = new CustomerModel();
                $customer->first_name = $this->import_cell( $row_data, $mapping, 'firstNameColumn' );
                $customer->last_name  = $this->import_cell( $row_data, $mapping, 'lastNameColumn' );
                $customer->email      = $email;
                $customer->phone      = $phone;
                $customer->wp_user_id = null;

                $customer = apply_filters( 'bookster_customer_import_before_save', $customer, $row_data );
                $customer->save();
                ++$imported;
                if ( $phone_dropped ) {
                    $warnings[] = $this->import_note( $row_number, $email, __( 'Phone is not valid; left blank.', 'bookster' ) );
                }
            } catch ( \Exception $e ) {
                /* translators: %s: error message */
                $errors[] = $this->import_note( $row_number, $email, sprintf( __( 'Could not save: %s', 'bookster' ), $e->getMessage() ) );
            }
        }//end while

        return [
            'imported' => $imported,
            'existing' => $existing,
            'errors'   => $errors,
            'warnings' => $warnings,
            'position' => $records - $header_records,
            'has_more' => ! $csv->eof(),
        ];
    }

    private function is_blank_record( $row ): bool {
        return ! is_array( $row ) || '' === trim( implode( '', array_map( 'strval', $row ) ) );
    }

    private function import_cell( array $row_data, array $mapping, string $key ): string {
        $column = $mapping[ $key ] ?? '';
        return '' === $column ? '' : (string) ( $row_data[ $column ] ?? '' );
    }

    private function import_note( int $row_number, string $email, string $message ): array {
        /* translators: %d: row number in the CSV file */
        $item = sprintf( __( 'Row %d', 'bookster' ), $row_number );
        return [
            'item'    => '' === $email ? $item : $item . ' · ' . $email,
            'message' => $message,
        ];
    }

    private function create_builder_find_where_with_info( array $args ): QueryBuilder {
        global $wpdb;
        $builder = CustomerModel::create_where_builder( $this->prepare_where_args( $args ), 'customer' );

        $builder->select( 'customer.*' )
            ->select( "users.`display_name` as 'wp_user_display_name'" )
            ->join(
                "$wpdb->users as `users`",
                [ [ 'raw' => 'customer.wp_user_id = users.ID' ] ],
                'LEFT',
                false
            );

        $builder = apply_filters( 'bookster_customer_info_query_builder', $builder, $args );
        return $builder;
    }

    /**
     * Add-ons attach their per-customer data to a page of raw rows before the models are built.
     *
     * @param array[] $rows
     * @return array[]
     */
    private function hydrate_rows( array $rows ): array {
        return apply_filters( 'bookster_data_model_' . CustomerModel::TABLE . '_rows', $rows );
    }
}
