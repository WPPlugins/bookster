<?php
namespace Bookster\Controllers;

use Bookster\Services\AppointmentsService;
use Bookster\Services\CustomersService;
use Bookster\Services\TransactionsService;
use Bookster\Services\BookingService;
use Bookster\Services\AppointmentMetasService;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Auth\RestAuth;
use Bookster\Models\CustomerModel;
use Bookster\Models\TransactionModel;
use Bookster\Features\Errors\ForbiddenException;
use Bookster\Features\Utils\ArrayUtils;

/**
 * Booking Controller
 *
 * @method static BookingController get_instance()
 */
class BookingController extends BaseRestController {
    use SingletonTrait;

    /** @var AppointmentsService */
    private $appointments_service;
    /** @var CustomersService */
    private $customers_service;
    /** @var TransactionsService */
    private $transactions_service;
    /** @var AppointmentMetasService */
    private $appointment_metas_service;
    /** @var BookingService */
    private $booking_service;

    protected function __construct() {
        $this->appointments_service      = AppointmentsService::get_instance();
        $this->customers_service         = CustomersService::get_instance();
        $this->transactions_service      = TransactionsService::get_instance();
        $this->appointment_metas_service = AppointmentMetasService::get_instance();
        $this->booking_service           = BookingService::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        register_rest_route(
            self::REST_NAMESPACE,
            'booking/appointment',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'exec_book_appointment' ],
                    'permission_callback' => [ $this, 'user_can_book_appointment' ],
                ],
            ]
        );

        $appointment_id_args = [
            'appointment_id' => [
                'type'     => 'number',
                'required' => true,
            ],
        ];
        register_rest_route(
            self::REST_NAMESPACE,
            'booking/appointment/(?P<appointment_id>\d+)/trigger-new-booking-event',
            [
                [
                    'methods'             => 'PATCH',
                    'callback'            => [ $this, 'exec_trigger_new_booking_event' ],
                    'permission_callback' => '__return_true',
                    'args'                => $appointment_id_args,
                ],
            ]
        );
    }

    public function book_appointment( \WP_REST_Request $request ) {
        $booking_input = $request->get_json_params();

        $details                                      = $this->booking_service->make_booking_details( $booking_input );
        $booking_input['apptInput']['total_amount']   = $details->tax->total->to_string();
        $booking_input['metaInput']['bookingDetails'] = $details->to_json();

        /**
         * Some data need to be prepared in the backend, e.g: total_amount, payment gateway, ...
         */
        $booking_input = apply_filters( 'bookster_prepare_booking_input', $booking_input );

        /**
         * Validate input before saving to database, e.g: payment is valid, ...
         */
        $booking_input = apply_filters( 'bookster_validate_booking_input', $booking_input );

        $appt_input    = $booking_input['apptInput'];
        $contact_input = $booking_input['contactInput'];
        $meta_input    = $booking_input['metaInput'];

        if ( true === $contact_input['isNewCustomer'] ) {
            // check customer exist with email -> create new customer
            $customer                   = $this->update_contact_for_new_customer( $contact_input['values'] );
            $appt_input['customer_ids'] = [ $customer->customer_id ];
        } else {
            $customer                   = $this->update_contact_for_current_customer( $contact_input['values'] );
            $appt_input['customer_ids'] = [ $contact_input['values']['customer_id'] ];
        }

        $appointment                     = $this->appointments_service->insert( $appt_input );
        $customer_name                   = $customer->first_name . ' ' . $customer->last_name;
        $meta_input['displayActivities'] = [
            [
                'title'     => 'Booked by Customer ' . $customer_name,
                'timestamp' => get_date_from_gmt( $appointment->created_at ),
            ],
        ];

        /** @var TransactionModel|null */
        $transaction = apply_filters( 'bookster_create_book_transaction', null, $booking_input, $appointment, $customer );
        if ( null !== $transaction ) {
            $meta_input['displayActivities'][] = [
                'title'     => 'Payment ' . $transaction->transaction_status,
                'timestamp' => $appointment->created_at,
            ];
            $transaction                       = $transaction->toArray();
        }

        /**
         * Additional meta data for appointment
         */
        $meta_input['newBookingEventTriggered'] = false;
        $meta_input                             = apply_filters( 'bookster_prepare_booking_meta_input', $meta_input, $appointment, $transaction, $customer );
        $this->appointment_metas_service->upsert_multiple( $appointment->appointment_id, $meta_input );

        /**
         * Do something after new booking, blocking the response, e.g: save meta, validate ...
         */
        do_action( 'bookster_after_new_booking', $appointment, $transaction, $customer );

        return [
            'appointment' => $appointment->toArray(),
            'transaction' => $transaction,
            'customer'    => $customer->to_array_for_customer_role(),
        ];
    }

    public function trigger_new_booking_event( \WP_REST_Request $request ) {
        $appointment_id = $request->get_param( 'appointment_id' );
        $payload        = $request->get_json_params();
        $transaction_id = isset( $payload['transaction_id'] ) ? $payload['transaction_id'] : null;
        $customer_id    = $payload['customer_id'];

        $appointment = $this->appointments_service->find_by_id_with_info( $appointment_id );
        $customer    = $this->customers_service->find_by_id_with_info( $customer_id );

        $trigger_once_flag = $this->appointment_metas_service->get_by_meta_key( $appointment->appointment_id, 'newBookingEventTriggered' );
        if ( null === $trigger_once_flag ) {
            throw new \Exception( 'New Booking Event Already Triggered!' );
        }

        if ( is_user_logged_in() ) {
            $current_user_id = get_current_user_id();
            if ( $customer->wp_user_id !== $current_user_id ) {
                throw new ForbiddenException( 'You are not allowed to perform this action!' );
            }
        }

        $transaction     = $transaction_id ? $this->transactions_service->get_by_id( $transaction_id ) : null;
        $booking_details = $this->appointment_metas_service->get_by_meta_key( $appointment->appointment_id, 'bookingDetails' );

        /**
         * Do something after new booking, without blocking the response, e.g: send email, send sms, call webhook ...
         */
        do_action( 'bookster_new_booking_event', $appointment, $transaction, $customer, $booking_details );

        $trigger_once_flag->delete();
    }

    public function exec_book_appointment( $request ) {
        return $this->exec_write( [ $this, 'book_appointment' ], $request );
    }

    public function exec_trigger_new_booking_event( $request ) {
        return $this->exec_write( [ $this, 'trigger_new_booking_event' ], $request );
    }

    public function user_can_book_appointment( \WP_REST_Request $request ) {
        $args         = $request->get_json_params();
        $contact_data = $args['contactInput'];

        return $contact_data['isNewCustomer'] ? true : RestAuth::require_login();
    }

    private function update_contact_for_new_customer( $values ) {
        $email      = $values['email'];
        $first_name = $values['first_name'];
        $last_name  = $values['last_name'];

        $wp_user_id = $this->customers_service->connect( $email, $first_name, $last_name );

        $update_args               = ArrayUtils::pick(
            $values,
            [ 'first_name', 'last_name', 'phone' ]
        );
        $update_args['wp_user_id'] = $wp_user_id;

        $customer = $this->customers_service->find_one_with_info( [ 'email' => $email ] );

        if ( null === $customer ) {
            // create new customer record
            $update_args['email'] = $email;
            $customer             = $this->customers_service->insert( $update_args );
        } else {
            // customer record existed
            $customer->update( $update_args );
        }

        return $customer;
    }

    private function update_contact_for_current_customer( $values ) {
        $current_user = wp_get_current_user();
        $customer_id  = $values['customer_id'];

        $update_args               = ArrayUtils::pick(
            $values,
            [ 'first_name', 'last_name', 'phone' ]
        );
        $update_args['wp_user_id'] = $current_user->ID;

        if ( null !== $customer_id ) {
            // update record with customer_id
            $customer = $this->require_customer_is_current_user( $customer_id );
            $customer->update( $update_args );

            return $customer;
        }

        $customer = $this->customers_service->find_one_with_info( [ 'email' => $current_user->user_email ] );

        if ( null === $customer ) {
            // create new customer record
            $update_args['email'] = $current_user->user_email;
            $customer             = $this->customers_service->insert( $update_args );
        } else {
            // customer record existed
            $customer->update( $update_args );
        }

        return $customer;
    }

    private function require_customer_is_current_user( int $customer_id ): CustomerModel {
        if ( ! is_user_logged_in() ) {
            throw new ForbiddenException( 'Please Login !!' );
        }

        $customer = $this->customers_service->find_by_id_with_info( $customer_id );

        if ( get_current_user_id() !== $customer->wp_user_id ) {
            throw new ForbiddenException( "You don't have Permisson to do this !!" );
        }

        return $customer;
    }
}
