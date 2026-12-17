<?php
namespace Bookster\Services;

use Bookster\Features\Booking\Details;
use Bookster\Features\Booking\Details\Booking;
use Bookster\Features\Booking\Details\Adjustment;
use Bookster\Features\Booking\Details\BookingItem;
use Bookster\Features\Booking\Details\Tax;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\ServicesService;
use Bookster\Features\Utils\Decimal;
use Bookster\Features\Utils\RandomUtils;
use Bookster\Features\Enums\VisibilityEnum;
use Bookster\Features\Enums\PaymentStatusEnum;
use Bookster\Features\Errors\WpErrorException;
use Bookster\Models\CustomerModel;
use Bookster\Models\ServiceModel;
use Bookster\Features\License\ProFeatures;
use Bookster\Features\Slot\ServiceLength;
use Bookster\Features\Order\OrderKinds;
/**
 * Logic for Booking Request from Customer
 *
 * @method static BookingRequestService get_instance()
 */
class BookingRequestService extends BaseService {
    use SingletonTrait;

    /** @var ServicesService */
    private $services_service;
    /** @var AgentsService */
    private $agents_service;
    /** @var SettingsService */
    private $settings_service;
    /** @var AppointmentsService */
    private $appointments_service;

    protected function __construct() {
        $this->services_service     = ServicesService::get_instance();
        $this->agents_service       = AgentsService::get_instance();
        $this->settings_service     = SettingsService::get_instance();
        $this->appointments_service = AppointmentsService::get_instance();
    }

    /**
     * Adding transient fields booking details, total amount, book datetime
     *
     * @param array $booking_request_input The booking input from payload.
     * @return array Adding transient fields booking details, total amount, book datetime.
     * @throws \InvalidArgumentException When the booking input is invalid.
     */
    public function validate_and_prepare_transient_booking_request_input( $booking_request_input ): array {
        $appt_input    = $booking_request_input['apptInput'];
        $contact_input = $booking_request_input['contactInput'];

        $service_id = $appt_input['service_id'];
        $service    = $this->services_service->find_by_id_with_info( $service_id );
        $agent_id   = $appt_input['agent_ids'][0];
        $agent      = $this->agents_service->find_by_id( $agent_id );

        // Validate service and agent
        if ( false === $service->activated || VisibilityEnum::PUBLIC !== $service->visibility ) {
            throw new \InvalidArgumentException( __( 'Sorry. This service is not available right now.', 'bookster' ) );
        }
        if ( false === $agent->activated || VisibilityEnum::PUBLIC !== $agent->visibility ) {
            throw new \InvalidArgumentException( __( 'Sorry. This agent is not available right now.', 'bookster' ) );
        }

        ProFeatures::require_for_new_booking( $service );
        $this->require_known_row( $service, $appt_input['advanced_duration_id'] ?? null );

        // Set DB Model once
        $appt_input['service'] = $service;
        $appt_input['agents']  = [ $agent ];

        // Prepare transient datetime fields
        $booking_duration                   = $this->booking_duration( $service, $appt_input['advanced_duration_id'] ?? null, $booking_request_input );
        $appt_input['advanced_duration_id'] = $booking_duration['advanced_duration_id'];
        $appt_input['buffer_before']        = $booking_duration['buffer_before'];
        $appt_input['buffer_after']         = $booking_duration['buffer_after'];

        $appt_input = array_merge(
            $appt_input,
            PlacementService::get_instance()->time_fields(
                (string) $appt_input['datetime_start'],
                (int) $booking_duration['duration'],
                (int) $booking_duration['buffer_before'],
                (int) $booking_duration['buffer_after']
            )
        );

        $booking_input                = [];
        $booking_input['book_status'] = $this->settings_service->get_default_book_status();

        // Prepare details, amount
        $blueprint_details = $this->make_blueprint_details( $service, $appt_input['advanced_duration_id'] );
        $details           = $this->extend_booking_details( $blueprint_details, $booking_request_input );

        $booking_input['booking_details'] = $details->to_json();
        $booking_input['total_amount']    = $details->tax->total->to_string();
        $booking_input['paid_amount']     = '0.00';
        $booking_input['payment_status']  = PaymentStatusEnum::INCOMPLETE;
        if ( isset( $contact_input['values']['customer_note'] ) ) {
            $booking_input['customer_note'] = $contact_input['values']['customer_note'];
        }

        $booking_request_input['apptInput']    = $appt_input;
        $booking_request_input['bookingInput'] = $booking_input;
        return $booking_request_input;
    }

    /**
     * A form still showing a row the service no longer has, e.g. deleted while the customer was booking.
     * Falling back to the default row would book another length at another price without saying so.
     *
     * @param ServiceModel $service
     * @param mixed        $advanced_duration_id
     * @throws WpErrorException 409 `duration_unavailable`.
     */
    private function require_known_row( $service, $advanced_duration_id ): void {
        if ( ! ProFeatures::on() || ! is_string( $advanced_duration_id ) || '' === $advanced_duration_id ) {
            return;
        }
        $length = ServiceLength::for_service( $service, $advanced_duration_id, true )['length'];
        if ( ServiceLength::UNIT_SLOT === $length['unit'] && null === $length['advanced_duration_id'] ) {
            throw new WpErrorException(
                new \WP_Error( 'duration_unavailable', __( 'This duration is no longer available. Please go back and choose another.', 'bookster' ), [ 'status' => 409 ] )
            );
        }
    }

    /**
     * The length one booking request books: the service's own, then `bookster_booking_duration`.
     * A day holds the whole date; extra minutes (e.g. service extras) only lengthen slots.
     *
     * @param ServiceModel $service
     * @param mixed        $advanced_duration_id
     * @param array        $booking_request_input
     * @return array{advanced_duration_id: mixed, unit: string, duration: int, buffer_before: int, buffer_after: int}
     */
    public function booking_duration( $service, $advanced_duration_id, array $booking_request_input ): array {
        $length   = ServiceLength::for_service( $service, $advanced_duration_id, ProFeatures::on() )['length'];
        $duration = [
            'duration'      => $length['duration'],
            'buffer_before' => $length['buffer_before'],
            'buffer_after'  => $length['buffer_after'],
        ];
        if ( ServiceLength::UNIT_SLOT === $length['unit'] ) {
            $duration = apply_filters( 'bookster_booking_duration', $duration, $booking_request_input, $service );
        }
        return array_merge(
            $duration,
            [
                'advanced_duration_id' => $length['advanced_duration_id'],
                'unit'                 => $length['unit'],
            ]
        );
    }

    /**
     * The kind of the order a request with `bookings[]` will make, read before the items are
     * prepared, so each item can be priced by its place in that order. The kind filters see each
     * item's times at its service's own length: add-on minutes (extras) never change a kind.
     *
     * @param array[] $inputs BookingRequestItems::inputs(), not prepared.
     * @return string Empty when no add-on names it, or when an item can't be read; preparing it then throws.
     */
    public function order_kind_before_prepare( array $inputs ): string {
        $appt_inputs = [];
        $services    = [];
        foreach ( $inputs as $input ) {
            $appt_input = $input['apptInput'] ?? null;
            if ( ! is_array( $appt_input ) || ! is_numeric( $appt_input['service_id'] ?? null ) || ! is_string( $appt_input['datetime_start'] ?? null ) ) {
                return '';
            }
            $service_id              = (int) $appt_input['service_id'];
            $service                 = $services[ $service_id ] ?? $this->services_service->find_by_id_with_info( $service_id );
            $services[ $service_id ] = $service;
            $length                  = ServiceLength::for_service( $service, $appt_input['advanced_duration_id'] ?? null, ProFeatures::on() )['length'];
            $appt_inputs[]           = array_merge(
                $appt_input,
                PlacementService::get_instance()->time_fields(
                    $appt_input['datetime_start'],
                    (int) $length['duration'],
                    (int) $length['buffer_before'],
                    (int) $length['buffer_after']
                )
            );
        }
        return OrderKinds::kind_of( $appt_inputs, $inputs );
    }

    /**
     * Additional validation for contact information.
     * Call when guest customer enter contact information after browse the booking steps.
     *
     * @param array              $booking_request_input
     * @param string             $email
     * @param CustomerModel|null $customer
     * @return bool|string
     */
    public function validate_contact( $booking_request_input, $email, $customer ) {
        $valid = true;
        return apply_filters( 'bookster_booking_request_validate_contact', $valid, $booking_request_input, $email, $customer );
    }

    /**
     * Generate Booking Details when Customer is making a booking
     *
     * @param array $booking_request_input
     * @return Details
     */
    public function make_booking_details( $booking_request_input ): Details {
        $appt_input = $booking_request_input['apptInput'];

        $service_id = $appt_input['service_id'];
        $service    = $this->services_service->find_by_id( $service_id );

        $blueprint_details = $this->make_blueprint_details( $service, $appt_input['advanced_duration_id'] ?? null );
        $details           = $this->extend_booking_details( $blueprint_details, $booking_request_input );

        return $details;
    }

    /**
     * The booking line a service (or its advanced duration row) is priced at, before extras and adjustments.
     *
     * @param ServiceModel $service
     * @param mixed        $advanced_duration_id
     */
    public function service_line( $service, $advanced_duration_id ): BookingItem {
        $row = ServiceLength::for_service( $service, $advanced_duration_id, ProFeatures::on() )['row'];
        return new BookingItem(
            RandomUtils::gen_unique_id(),
            $service->name,
            1,
            Decimal::from_string( null === $row ? $service->price : (string) $row['price'] ),
            Decimal::zero(),
            [
                'code' => 'service',
                'id'   => $service->service_id,
            ]
        );
    }

    /**
     * @param ServiceModel $service
     * @param mixed        $advanced_duration_id
     */
    private function make_blueprint_details( $service, $advanced_duration_id ): Details {
        $service_item = $this->service_line( $service, $advanced_duration_id );

        $booking    = new Booking( [ $service_item ], Decimal::zero() );
        $adjustment = new Adjustment( [], Decimal::zero() );
        $tax        = new Tax( [], Decimal::zero() );

        $blueprint_details = new Details( $booking, $adjustment, $tax );
        return $blueprint_details;
    }

    private function extend_booking_details( $blueprint_details, $booking_request_input ): Details {
        /** @var Details $details */
        $details = apply_filters( 'bookster_make_booking_details', $blueprint_details, $booking_request_input );
        $details->calculate();
        $details->clean();

        return $details;
    }

    /**
     * Calculate deposit amount based on total amount and booking request input.
     * Public for Payment Addon validation
     *
     * @param array $booking_request_input
     * @return Decimal
     */
    public function calculate_deposit_amount( array $booking_request_input ) {
        if ( isset( $booking_request_input['bookingInput']['total_amount'] ) ) {
            $total_amount = Decimal::from_string( $booking_request_input['bookingInput']['total_amount'] );
        } else {
            $details      = $this->make_booking_details( $booking_request_input );
            $total_amount = $details->tax->total;
        }

        // An advanced row's deposit replaces the full amount; an empty deposit means full payment.
        $appt_input = $booking_request_input['apptInput'];
        $service    = $appt_input['service'] ?? $this->services_service->find_by_id( $appt_input['service_id'] );
        $deposit    = ServiceLength::for_service( $service, $appt_input['advanced_duration_id'] ?? null, ProFeatures::on() )['deposit'];
        if ( null !== $deposit ) {
            $total_amount = Decimal::from_string( $deposit );
        }

        return apply_filters( 'bookster_calculate_deposit_amount', $total_amount, $booking_request_input );
    }
}
