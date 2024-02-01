<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\ServicesService;
use Bookster\Features\Utils\Decimal;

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
}
