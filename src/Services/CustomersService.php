<?php
namespace Bookster\Services;

use Bookster\Features\Enums\ObjectTypeEnum;
use Bookster\Models\CustomerModel;
use Bookster\Models\AppointmentAgentModel;
use Bookster\Models\AppointmentCustomerModel;
use Bookster\Models\AppointmentModel;
use Bookster\Models\AppointmentMetaModel;
use Bookster\Models\CustomerMetaModel;
use Bookster\Models\TransactionModel;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Errors\ForbiddenException;
use TenQuality\WP\Database\QueryBuilder;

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

    public function find_where( array $args ): array {
        $builder = CustomerModel::create_where_builder( $this->prepare_where_args( $args ), 'c' );
        $builder->select( 'c.*' );

        $customers = $builder->get( ARRAY_A );
        $this->validate_wpdb_query();

        return array_map( [ $this, 'map_model_with_info' ], $customers );
    }

    public function count_where( array $args ): int {
        $count = CustomerModel::count( $this->prepare_count_args( $args ) );
        $this->validate_wpdb_query();

        return $count;
    }

    public function find_where_with_info( array $args ): array {
        $builder   = $this->create_builder_find_where_with_info( $this->prepare_where_args( $args ) );
        $customers = $builder->get( ARRAY_A );
        $this->validate_wpdb_query();

        return array_map( [ $this, 'map_model_with_info' ], $customers );
    }

    /**
     * @param array $args
     * @return CustomerModel|null
     */
    public function find_one_with_info( array $args ) {
        $customers = $this->find_where_with_info( $args );
        return ! empty( $customers ) ? $customers[0] : null;
    }

    public function find_by_id( int $customer_id ): CustomerModel {
        $customer = CustomerModel::find( $customer_id );
        if ( ! $customer ) {
            throw new NotFoundException( 'Customer Not Found', ObjectTypeEnum::CUSTOMER, $customer_id );
        }
        return $customer;
    }

    public function find_by_id_with_info( int $customer_id ): CustomerModel {
        $builder    = $this->create_builder_find_where_with_info( [ 'c.customer_id' => $customer_id ] );
        $attributes = $builder->first();
        $this->validate_wpdb_query();

        if ( ! $attributes ) {
            throw new NotFoundException( 'Customer Not Found', ObjectTypeEnum::CUSTOMER, $customer_id );
        }

        return $this->map_model_with_info( (array) $attributes );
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

        $appointment_customer_table = AppointmentCustomerModel::get_tablename();
        $appointment_table          = AppointmentModel::get_tablename();
        $appointment_agent_table    = AppointmentAgentModel::get_tablename();
        $appointment_meta_table     = AppointmentMetaModel::get_tablename();
        $transaction_table          = TransactionModel::get_tablename();

        global $wpdb;
        $query = $wpdb->prepare(
            "DELETE customer, customer_meta,
                appointment, appointment_customer_of_appointment, appointment_agent_of_appointment, appointment_meta_of_appointment, transaction_of_appointment
            FROM $customer_table as customer
            LEFT JOIN $customer_meta_table as customer_meta ON customer_meta.customer_id = customer.customer_id

            LEFT JOIN $appointment_customer_table as appointment_customer ON appointment_customer.customer_id = customer.customer_id
            LEFT JOIN $appointment_table as appointment ON appointment.appointment_id = appointment_customer.appointment_id

            LEFT JOIN $appointment_customer_table as appointment_customer_of_appointment ON appointment_customer_of_appointment.appointment_id = appointment.appointment_id
            LEFT JOIN $appointment_agent_table as appointment_agent_of_appointment ON appointment_agent_of_appointment.appointment_id = appointment.appointment_id
            LEFT JOIN $appointment_meta_table as appointment_meta_of_appointment ON appointment_meta_of_appointment.appointment_id = appointment.appointment_id
            LEFT JOIN $transaction_table as transaction_of_appointment ON transaction_of_appointment.appointment_id = appointment.appointment_id
            WHERE customer.customer_id=%d",
            $customer_id
        );
        return $this->exec_wpdb_query( $query, 'Deleting Customer' );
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

        $wp_user = wp_get_current_user();
        if ( isset( $customer->wp_user_id ) && $wp_user->ID !== $customer->wp_user_id ) {
            throw new ForbiddenException( "You don't have Permisson to do this !!" );

        } elseif ( ! isset( $customer->wp_user_id ) ) {
            if ( $wp_user->user_email !== $customer->email ) {
                throw new ForbiddenException( "You don't have Permisson to do this !!" );
            } else {
                // Link registered customer with the same email
                $customer->update( [ 'wp_user_id' => $wp_user->ID ] );
            }
        }

        return $customer;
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

    private function create_builder_find_where_with_info( array $args ): QueryBuilder {
        global $wpdb;
        $builder = CustomerModel::create_where_builder( $this->prepare_where_args( $args ), 'c' );

        $builder->select( 'c.*' )
            ->select( "users.`display_name` as 'wp_user_display_name'" )
            ->join(
                "$wpdb->users as `users`",
                [ [ 'raw' => 'c.wp_user_id = users.ID' ] ],
                'LEFT',
                false
            );
        $builder = apply_filters( 'bookster_customer_info_query_builder', $builder, $args );
        return $builder;
    }

    public function map_model_with_info( array $attributes ): CustomerModel {
        $customer = new CustomerModel( $attributes );

        $customer = apply_filters( 'data_model_' . CustomerModel::TABLE, $customer );

        return $customer;
    }
}
