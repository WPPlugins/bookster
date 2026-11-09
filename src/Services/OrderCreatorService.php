<?php
namespace Bookster\Services;

use Bookster\Features\Booking\BookingsInputMatch;
use Bookster\Features\Errors\SlotUnavailableException;
use Bookster\Features\License\ProFeatures;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Order\OrderItem;
use Bookster\Features\Order\OrderKinds;
use Bookster\Features\Order\SeriesItems;
use Bookster\Features\Slot\PlacementCore;
use Bookster\Features\Slot\ServiceLength;
use Bookster\Features\Slot\StaffWriteCheck;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AppointmentModel;
use Bookster\Models\OrderModel;
use Bookster\Models\ServiceModel;

/**
 * The one entry point that creates several appointments as one order. All-or-nothing: callers
 * run it inside one DB transaction and AgentLock (SeriesItems::agent_ids()), and fire events
 * after COMMIT.
 *
 * @parity none — WP-dependent (DB + settings reads).
 * @method static OrderCreatorService get_instance()
 */
class OrderCreatorService extends BaseService {
    use SingletonTrait;

    /** Order source of a series staff create. */
    public const SOURCE_STAFF = 'staff';

    /** @var AppointmentsService */
    private $appointments_service;
    /** @var OrdersService */
    private $orders_service;
    /** @var OrderGuardService */
    private $order_guard;
    /** @var ServicesService */
    private $services_service;
    /** @var StaffSlotCheckService */
    private $staff_slot_check;
    /** @var SettingsService */
    private $settings_service;
    /** @var BookingRequestService */
    private $booking_request_service;
    /** @var BookingMetasService */
    private $booking_metas_service;

    protected function __construct() {
        $this->appointments_service    = AppointmentsService::get_instance();
        $this->orders_service          = OrdersService::get_instance();
        $this->order_guard             = OrderGuardService::get_instance();
        $this->services_service        = ServicesService::get_instance();
        $this->staff_slot_check        = StaffSlotCheckService::get_instance();
        $this->settings_service        = SettingsService::get_instance();
        $this->booking_request_service = BookingRequestService::get_instance();
        $this->booking_metas_service   = BookingMetasService::get_instance();
    }

    /**
     * Conflicts of every appointment of a staff series, before anything is written.
     *
     * @param array $appt_input     Shared apptInput from the appointment form.
     * @param mixed $bookings_input The one booking (SeriesItems::booking()).
     * @param mixed $items          Item overrides (SeriesItems::expand()).
     * @return array{items: array<int, array{index: int, datetime_start: string, datetime_end: string, total_amount: string, booking_details: array|null, conflicts: array, policy: array}>}
     */
    public function check_staff_series( array $appt_input, $bookings_input, $items ): array {
        $booking = SeriesItems::booking( $bookings_input );
        SeriesItems::reject_seats_for_own_services( $booking, $items );
        [ $series ] = $this->prepare( $appt_input, $items, $booking );

        return [ 'items' => $this->check_inputs( $series, $booking ) ];
    }

    /**
     * Create a staff series after its conflicts are acknowledged.
     *
     * @param array    $appt_input         Shared apptInput from the appointment form.
     * @param mixed    $bookings_input     The one booking (SeriesItems::booking()).
     * @param mixed    $items              Item overrides (SeriesItems::expand()).
     * @param string[] $acknowledged_codes Conflict codes from the check, or ["manager_override"] to book anyway.
     * @return array{order: OrderModel, appointments: AppointmentModel[]}
     * @throws SlotUnavailableException 409 listing the items whose conflicts are not acknowledged.
     */
    public function create_staff_series( array $appt_input, $bookings_input, $items, array $acknowledged_codes ): array {
        $booking = SeriesItems::booking( $bookings_input );
        SeriesItems::reject_seats_for_own_services( $booking, $items );
        [ $series, $kind ] = $this->prepare( $appt_input, $items, $booking );

        if ( ! in_array( AppointmentMoveService::MANAGER_OVERRIDE, $acknowledged_codes, true ) ) {
            $this->reject_unacknowledged( $this->check_inputs( $series, $booking ), $acknowledged_codes, $appt_input );
        }

        $order   = $this->orders_service->create(
            [
                'customer_id' => (int) $booking['customer_id'],
                'source'      => self::SOURCE_STAFF,
                'kind'        => $kind,
            ]
        );
        $booking = array_merge( $booking, [ 'order_id' => (int) $order->order_id ] );

        $appointments = $this->order_guard->as_order(
            function () use ( $series, $booking ) {
                return array_map( fn( $item ) => $this->create_item( $item, $booking, $this->item_meta_keys() ), $series );
            }
        );

        return [
            'order'        => $order,
            'appointments' => $appointments,
        ];
    }

    /**
     * Each item's apptInput with stored times and capacity, its service, its own booking fields,
     * and the order kind. An item with its own service takes that service's length through
     * `bookster_booking_duration` and is priced like a customer booking.
     *
     * @param array $appt_input
     * @param mixed $items
     * @param array $booking SeriesItems::booking() result.
     * @return array{0: array<int, array{input: array, service: ServiceModel, booking: array, own_service: bool, request: array}>, 1: string}
     */
    private function prepare( array $appt_input, $items, array $booking ): array {
        $expanded = SeriesItems::expand( $appt_input, $items );
        $bookings = SeriesItems::item_bookings( $items, $this->item_meta_keys() );
        $services = [];
        $series   = [];
        foreach ( $expanded as $index => $input ) {
            $service_id = (int) ( $input['service_id'] ?? 0 );
            if ( ! isset( $services[ $service_id ] ) ) {
                $services[ $service_id ] = $this->services_service->find_by_id( $service_id );
                ProFeatures::require_for_new_booking( $services[ $service_id ] );
            }
            $series[] = [
                'input'       => $input,
                'service'     => $services[ $service_id ],
                'booking'     => $bookings[ $index ],
                'own_service' => SeriesItems::has_own_service( $items[ $index ] ),
            ];
        }

        // As for a customer request, the kind reads each item at its service's own length.
        $kind       = OrderKinds::kind_of(
            array_map( fn( $item ) => $this->staff_slot_check->with_time_fields( $item['input'], null, $item['service'] )[0], $series ),
            array_map( [ $this, 'request_of' ], $series )
        );
        $registered = OrderKinds::registered();
        $count      = count( $series );
        $agent_ids  = array_map( fn( $item ) => (int) ( $item['input']['agent_ids'][0] ?? 0 ), array_values( $series ) );
        foreach ( $series as $index => $item ) {
            $item['request'] = array_merge( $this->request_of( $item ), [ 'orderItem' => OrderItem::context( $index, $count, $kind, $registered, $agent_ids ) ] );
            if ( $item['own_service'] ) {
                $item['input'] = $this->with_service_length( $item['input'], $item['service'], $item['request'] );
            }
            $series[ $index ] = $item;
        }

        /**
         * Staff order items before they are checked: add-ons may change an item's times and its
         * own booking fields, or throw InvalidArgumentException to refuse the order.
         *
         * @param array $series     Items as prepare() returns them, without stored times yet.
         * @param array $appt_input Shared apptInput.
         * @param array $booking    The shared booking every item starts from.
         */
        $filtered = apply_filters( 'bookster_staff_order_items', $series, $appt_input, $booking );
        if ( ! is_array( $filtered ) || count( $filtered ) !== $count ) {
            throw new InvalidArgumentException( 'Staff order items were changed into another list.' );
        }

        $series = [];
        foreach ( array_values( $filtered ) as $item ) {
            [ $item['input'] ] = $this->staff_slot_check->with_time_fields( $item['input'], null, $item['service'] );
            if ( $item['own_service'] ) {
                $item['request']['apptInput']        = $item['input'];
                $item['request']['bookingMetaInput'] = SeriesItems::item_metas( $item['booking'] );
                $details                             = $this->booking_request_service->make_booking_details( $item['request'] );
                $item['booking']['booking_details']  = $details->to_json();
                $item['booking']['total_amount']     = $details->tax->total->to_string();
            }
            // Set here so the stored row and the seats check use the same capacity.
            $item['input']['capacity'] = isset( $item['input']['capacity'] ) && is_numeric( $item['input']['capacity'] )
                ? (int) $item['input']['capacity']
                : StaffSlotCheckService::service_capacity( $item['service'] );
            $series[]                  = $item;
        }

        SeriesItems::reject_overlaps( array_column( $series, 'input' ) );
        return [ $series, $kind ];
    }

    /**
     * An item as a booking request, the shape the kind, length and price filters read.
     *
     * @param array $item
     * @return array
     */
    private function request_of( array $item ): array {
        return [
            'apptInput'        => $item['input'],
            'bookingMetaInput' => SeriesItems::item_metas( $item['booking'] ),
        ];
    }

    /**
     * The item's end and buffers at its service's length, as a customer booking of it gets
     * (e.g. a bundle part's own minutes). A day service keeps the whole date.
     *
     * @param array        $input
     * @param ServiceModel $service
     * @param array        $request request_of() with `orderItem`.
     * @return array
     */
    private function with_service_length( array $input, ServiceModel $service, array $request ): array {
        $duration = $this->booking_request_service->booking_duration( $service, null, $request );
        if ( ServiceLength::UNIT_SLOT !== $duration['unit'] ) {
            return $input;
        }
        $start = StaffWriteCheck::minutes_of( $input['datetime_start'], 'datetime_start' );
        return array_merge(
            $input,
            [
                'datetime_end'  => gmdate( 'Y-m-d H:i:s', ( $start + (int) $duration['duration'] ) * 60 ),
                'buffer_before' => (int) $duration['buffer_before'],
                'buffer_after'  => (int) $duration['buffer_after'],
            ]
        );
    }

    /**
     * One item's appointment and booking, with the booking meta the item sets.
     *
     * @param array    $item      prepare() item.
     * @param array    $booking   The shared booking, with the order.
     * @param string[] $meta_keys item_meta_keys().
     * @return AppointmentModel As stored, with the item's meta.
     */
    private function create_item( array $item, array $booking, array $meta_keys ): AppointmentModel {
        // An item with its own service has only its own add-on meta, never the shared booking's.
        $row         = $item['own_service'] ? array_diff_key( $booking, array_flip( $meta_keys ) ) : $booking;
        $appointment = $this->appointments_service->create_new( $item['input'], [ SeriesItems::item_booking( $row, $item['booking'] ) ] );
        $metas       = SeriesItems::item_metas( $item['booking'] );
        if ( empty( $metas ) ) {
            return $appointment;
        }
        $created = $appointment->bookings[0];
        $this->booking_metas_service->upsert_multiple_by_booking_id( $created->booking_id, $appointment->appointment_id, $created->customer_id, $metas );
        return $this->appointments_service->find_by_id_with_info( (int) $appointment->appointment_id );
    }

    /** @return string[] Booking meta keys an order item may set (`bookster_booking_item_meta_keys`). */
    private function item_meta_keys(): array {
        return (array) apply_filters( 'bookster_booking_item_meta_keys', [] );
    }

    /**
     * The staff check per item. Items are checked before any is written, so they don't see each
     * other; prepare() rejects items that overlap.
     *
     * @param array $series  prepare() result.
     * @param array $booking SeriesItems::booking() result.
     * @return array<int, array{index: int, datetime_start: string, conflicts: array, policy: array}>
     */
    private function check_inputs( array $series, array $booking ): array {
        $occupancy = StaffWriteCheck::active_occupancy(
            StaffWriteCheck::resulting_bookings( [], BookingsInputMatch::plan( [], [ $booking ] ), $this->settings_service->get_default_book_status() )['bookings']
        );

        $checked = [];
        foreach ( $series as $index => $item ) {
            $input = $item['input'];
            $check = $this->staff_slot_check->check(
                array_merge( $input, [ 'agent_ids' => SeriesItems::agent_ids( [ $input ] ) ] ),
                $item['service'],
                $occupancy,
                [],
                (int) $input['capacity'],
                false,
                true
            );

            /**
             * Conflicts of one staff order item, e.g. a bundle part whose agent doesn't take the bundle.
             *
             * @param array $conflicts
             * @param int   $index
             * @param array $series prepare() items.
             */
            $conflicts = apply_filters( 'bookster_staff_order_item_conflicts', $check['conflicts'], $index, $series );
            $conflicts = is_array( $conflicts ) ? array_values( $conflicts ) : $check['conflicts'];
            $checked[] = [
                'index'           => $index,
                'datetime_start'  => $input['datetime_start'],
                'datetime_end'    => $input['datetime_end'],
                // The form shows these: a part's server price, a stay's later day without its first-day extras.
                'total_amount'    => (string) ( $item['booking']['total_amount'] ?? $booking['total_amount'] ?? '0' ),
                'booking_details' => $item['own_service'] ? $item['booking']['booking_details'] : null,
                'conflicts'       => $conflicts,
                'policy'          => $conflicts === $check['conflicts'] ? $check['policy'] : $this->staff_slot_check->policy( $conflicts, true ),
            ];
        }//end foreach
        return $checked;
    }

    /**
     * @param array    $checked            check_inputs() result.
     * @param string[] $acknowledged_codes
     * @param array    $appt_input         Shared apptInput, logged with the reject.
     * @throws SlotUnavailableException When an item has a conflict that is not acknowledged.
     */
    private function reject_unacknowledged( array $checked, array $acknowledged_codes, array $appt_input ): void {
        $rejected = [];
        $codes    = [];
        foreach ( $checked as $item ) {
            $missing = PlacementCore::acknowledgement_missing( $item['conflicts'], $acknowledged_codes, false );
            if ( ! empty( $missing ) ) {
                $rejected[] = [
                    'index'          => $item['index'],
                    'datetime_start' => $item['datetime_start'],
                    'conflicts'      => $missing,
                ];
                $codes      = array_merge( $codes, $missing );
            }
        }
        if ( empty( $rejected ) ) {
            return;
        }

        throw SlotUnavailableException::conflict(
            __( 'Some appointments in this series are not available.', 'bookster' ),
            $codes,
            [
                'service_id' => (int) ( $appt_input['service_id'] ?? 0 ),
                'agent_ids'  => array_map( 'intval', (array) ( $appt_input['agent_ids'] ?? [] ) ),
                'items'      => $rejected,
                'trigger_by' => 'manager',
            ],
            [ 'items' => $rejected ]
        );
    }
}
