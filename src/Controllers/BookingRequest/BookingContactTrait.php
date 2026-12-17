<?php
namespace Bookster\Controllers\BookingRequest;

use Bookster\Features\Auth\CustomerOwnership;
use Bookster\Features\Booking\BookingContact;
use Bookster\Features\Errors\ForbiddenException;
use Bookster\Features\Utils\ArrayUtils;
use Bookster\Models\CustomerModel;

/**
 * The customer a booking request books as. Only a logged-in customer changes their own record.
 */
trait BookingContactTrait {

    /**
     * The customer a guest books as: found by email, or created with what was typed. A guest never
     * changes a record that exists; the booking keeps what was typed (BookingContact).
     *
     * @param string $email The email typed, as the customer is found by it.
     * @param array  $typed BookingContact::from_request().
     * @return array{0: CustomerModel, 1: bool} The customer, and whether it existed before.
     */
    private function customer_for_guest( string $email, array $typed ) {
        $customer = $this->customers_service->find_one_with_info( [ 'email' => $email ] );
        $insert   = BookingContact::guest_customer_insert( null === $customer ? null : $customer->to_array(), $typed );
        if ( null !== $insert ) {
            $insert['email'] = $email;
            return [ $this->customers_service->insert( $insert ), false ];
        }
        return [ $customer, true ];
    }

    /**
     * A guest who booked on an existing customer's email gets back only what they typed, not that record.
     *
     * @param CustomerModel $customer
     * @param array         $values
     *
     * @return array
     */
    private function customer_response_for_guest( CustomerModel $customer, $values ) {
        $arr = $customer->to_array_for_customer_role();
        return array_merge(
            ArrayUtils::pick( $arr, [ 'customer_id', 'email' ] ),
            ArrayUtils::pick( $values, [ 'first_name', 'last_name', 'phone' ] )
        );
    }

    private function update_contact_for_current_customer( $values ) {
        $current_user = wp_get_current_user();
        $customer_id  = $values['customer_id'] ?? null;

        $update_args               = ArrayUtils::pick(
            $values,
            [ 'first_name', 'last_name', 'phone' ]
        );
        $update_args['wp_user_id'] = $current_user->ID;

        if ( null !== $customer_id ) {
            // update record with customer_id
            $customer = $this->customers_service->require_customer_is_current_user( $customer_id );
            $customer->update( $update_args );

            return $customer;
        }

        $customer = $this->customers_service->find_one_with_info( [ 'email' => $current_user->user_email ] );
        if ( null !== $customer && CustomerOwnership::DENY === $this->customers_service->ownership_of( $customer, $current_user ) ) {
            throw new ForbiddenException( esc_html__( 'This email belongs to another account.', 'bookster' ) );
        }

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
}
