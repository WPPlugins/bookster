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

/**
 * Booking Logic Service
 *
 * @method static BookingService get_instance()
 */
class BookingService extends BaseService {
    use SingletonTrait;

    /** @var ServicesService */
    private $services_service;

    protected function __construct() {
        $this->services_service = ServicesService::get_instance();
    }

    /**
     * Calculate the total price of a booking
     *
     * @param array             $appt_input
     * @param ServiceModel|null $service
     *
     * @return Decimal
     */
    public function calculate_book_total( $appt_input, $service = null ) {
        if ( null === $service ) {
            $service_id = $appt_input['service_id'];
            $service    = $this->services_service->find_by_id( $service_id );
        }

        $total_amount = Decimal::from_string( $service->price );
        return apply_filters( 'bookster_calculate_book_total', $total_amount, $appt_input, $service );
    }

    /**
     * Generate Booking Details when Customer is making a booking
     *
     * @param array $booking_input
     * @return Details
     */
    public function make_booking_details( $booking_input ): Details {
        $appt_input = $booking_input['apptInput'];

        $service_id = $appt_input['service_id'];
        $service    = $this->services_service->find_by_id( $service_id );

        $service_item = new BookingItem(
            RandomUtils::gen_unique_id(),
            $service->name,
            1,
            Decimal::from_string( $service->price ),
            Decimal::zero()
        );

        $booking    = new Booking( [ $service_item ], Decimal::zero() );
        $adjustment = new Adjustment( [], Decimal::zero() );
        $tax        = new Tax( [], Decimal::zero() );

        $blueprint_details = new Details( $booking, $adjustment, $tax );

        /** @var Details $details */
        $details = apply_filters( 'bookster_make_booking_details', $blueprint_details, $booking_input );
        $details->calculate();
        $details->clean();

        return $details;
    }
}
