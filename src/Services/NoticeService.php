<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Logger;
use Bookster\Features\Notice\NoticeScope;
use Bookster\Features\Notice\SystemNotices;
use Bookster\Features\Order\BookingDates;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Order\OrderKinds;
use Bookster\Models\OrderModel;

/**
 * Sends the built-in notices of each trigger through every registered channel, once per recipient.
 *
 * A channel registers through `bookster_notice_channels`: id => [ 'enabled' => callable(): string[]
 * (notice ids switched on), 'send' => callable( array $delivery, array $trigger ) ]. A delivery is
 * SystemNotices::deliveries_of() plus appointment_id (of its earliest booking) and order_id. Only the
 * listed recipients get it: an agent delivery may cover some of an appointment's agents.
 *
 * @method static NoticeService get_instance()
 */
class NoticeService extends BaseService {
    use SingletonTrait;

    /** @var BookingEventService */
    private $booking_event_service;
    /** @var BookingsService */
    private $bookings_service;
    /** @var AppointmentsService */
    private $appointments_service;

    /** @var array bookings_of() results of the trigger being sent. */
    private $loaded = [];

    /** @var bool A trigger is being sent, so bookings_of() may share its results. */
    private $in_trigger = false;

    protected function __construct() {
        $this->booking_event_service = BookingEventService::get_instance();
        $this->bookings_service      = BookingsService::get_instance();
        $this->appointments_service  = AppointmentsService::get_instance();

        // Bookings are loaded once per trigger and shared with its other listeners.
        add_action( 'bookster_trigger', [ $this, 'start_trigger' ], 0 );
        add_action( 'bookster_trigger', [ $this, 'send' ] );
        add_action( 'bookster_trigger', [ $this, 'end_trigger' ], PHP_INT_MAX );
    }

    public function start_trigger() {
        $this->loaded     = [];
        $this->in_trigger = true;
    }

    public function end_trigger() {
        $this->loaded     = [];
        $this->in_trigger = false;
    }

    /**
     * Task args of a delivery. One booking queues what a single-booking notice always did, plus the agents
     * it is for.
     *
     * @param array $delivery See the class doc.
     */
    public static function task_args( array $delivery ): array {
        $args = [
            'appt_id'      => $delivery['appointment_id'],
            'booking_id'   => $delivery['booking_ids'][0],
            'notice_event' => $delivery['notice'],
        ];
        if ( count( $delivery['booking_ids'] ) > 1 ) {
            $args['booking_ids'] = $delivery['booking_ids'];
            $args['order_id']    = $delivery['order_id'];
        }
        if ( SystemNotices::RECIPIENT_AGENT === $delivery['recipient'] ) {
            $args['recipient_ids'] = $delivery['recipient_ids'];
        }
        return $args;
    }

    /**
     * The scope a task's args describe; null for one booking.
     *
     * @param array $args             From task_args(), or a reminder's booking_ids + order_id.
     * @param bool  $with_order_total False for agents.
     */
    public function scope_of_args( array $args, bool $with_order_total ): ?NoticeScope {
        return isset( $args['booking_ids'] ) ? $this->scope_of( $args['booking_ids'], $args['order_id'] ?? null, $with_order_total ) : null;
    }

    /**
     * Every booking of an order with its appointment, earliest first.
     *
     * @param int $order_id
     * @return array{0: BookingModel[], 1: AppointmentModel[]}
     */
    public function order_bookings( int $order_id ): array {
        $ids = array_map(
            function ( $booking ) {
                return (int) $booking->booking_id;
            },
            OrdersService::get_instance()->get_bookings( $order_id )
        );
        return empty( $ids ) ? [ [], [] ] : $this->bookings_of( $ids );
    }

    /**
     * @param array $trigger TriggerService root: trigger, order_id, booking_ids, trigger_by.
     */
    public function send( array $trigger ) {
        $trigger_by = $trigger['trigger_by'];
        if ( ! $this->booking_event_service->is_trigger_by_bookster_user( $trigger_by ) || ! SystemNotices::has_notices_for( $trigger['trigger'] ) ) {
            return;
        }
        $channels = apply_filters( 'bookster_notice_channels', [] );
        if ( empty( $channels ) ) {
            return;
        }
        try {
            [ $bookings, $appointments ] = $this->bookings_of( $trigger['booking_ids'] );
        } catch ( \Throwable $ex ) {
            Logger::log_throwable( $ex );
            return;
        }
        if ( empty( $bookings ) ) {
            return;
        }

        $items          = array_map(
            function ( BookingModel $booking ) use ( $appointments ) {
                return [
                    'booking_id'  => (int) $booking->booking_id,
                    'book_status' => $booking->book_status,
                    'customer_id' => null === $booking->customer_id ? null : (int) $booking->customer_id,
                    'agent_ids'   => $appointments[ (int) $booking->appointment_id ]->agent_ids,
                ];
            },
            $bookings
        );
        $appointment_of = array_column( array_map( fn( $b ) => [ (int) $b->booking_id, (int) $b->appointment_id ], $bookings ), 1, 0 );
        $by_customer    = $this->booking_event_service->is_trigger_by_customer( $trigger_by );

        foreach ( $channels as $channel ) {
            // One failing channel must not stop the others.
            try {
                $deliveries = SystemNotices::deliveries_of( $trigger['trigger'], $items, $by_customer, call_user_func( $channel['enabled'] ) );
                foreach ( $deliveries as $delivery ) {
                    $delivery['appointment_id'] = $appointment_of[ $delivery['booking_ids'][0] ];
                    $delivery['order_id']       = $trigger['order_id'];
                    call_user_func( $channel['send'], $delivery, $trigger );
                }
            } catch ( \Throwable $ex ) {
                Logger::log_throwable( $ex );
            }
        }
    }

    /**
     * The scope of a notice about several bookings; null for one booking, which renders as it always has.
     *
     * @param int[]    $booking_ids
     * @param int|null $order_id
     * @param bool     $with_order_total False for agents, who see only their own bookings.
     */
    public function scope_of( array $booking_ids, ?int $order_id, bool $with_order_total ): ?NoticeScope {
        if ( count( $booking_ids ) < 2 ) {
            return null;
        }
        [ $bookings, $appointments ] = $this->bookings_of( $booking_ids );
        if ( count( $bookings ) < 2 ) {
            return null;
        }

        $starts = array_map(
            function ( BookingModel $booking ) use ( $appointments ) {
                return $appointments[ (int) $booking->appointment_id ]->datetime_start;
            },
            $bookings
        );
        $first  = $appointments[ (int) $bookings[0]->appointment_id ];
        $dates  = BookingDates::dates_of( $starts, $first->is_all_day() );
        $order  = null !== $order_id && $with_order_total ? OrdersService::get_instance()->get_details( $order_id ) : null;

        return new NoticeScope( $bookings, $appointments, $dates, $order, $order_id, $this->label_of( $dates['kind'], $order_id ), $this->visit_of( $order_id, $bookings, $appointments ) );
    }

    /**
     * A timed order of a kind attended as one visit (a bundle): its first appointment still on, ending when
     * the last one still on ends, so the notice reads one time span. Null otherwise: a series lists its
     * dates, a stay its days.
     *
     * @param int|null           $order_id
     * @param BookingModel[]     $bookings     Earliest first.
     * @param AppointmentModel[] $appointments By id.
     */
    private function visit_of( ?int $order_id, array $bookings, array $appointments ): ?AppointmentModel {
        if ( null === $order_id ) {
            return null;
        }
        $on    = array_values( array_filter( $bookings, fn( BookingModel $booking ) => BookStatusEnum::CANCELED !== $booking->book_status ) );
        $appts = array_map( fn( BookingModel $booking ) => $appointments[ (int) $booking->appointment_id ], empty( $on ) ? $bookings : $on );
        if ( $appts[0]->is_all_day() ) {
            return null;
        }
        $order = OrderModel::find( $order_id );
        if ( ! $order || ! in_array( (string) $order->kind, OrderKinds::grouped(), true ) ) {
            return null;
        }
        $last = $appts[0];
        foreach ( $appts as $appt ) {
            if ( $appt->datetime_end > $last->datetime_end ) {
                $last = $appt;
            }
        }
        $visit               = clone $appts[0];
        $visit->datetime_end = $last->datetime_end;
        $visit->abs_min_end  = $last->abs_min_end;
        return $visit;
    }

    /**
     * What the customer bought, in their words. Add-ons that create orders name their own kinds.
     *
     * @param string   $kind     BookingDates kind.
     * @param int|null $order_id
     */
    private function label_of( string $kind, ?int $order_id ): string {
        $label = BookingDates::STAY === $kind ? __( 'Your stay', 'bookster' ) : __( 'Your bookings', 'bookster' );
        return (string) apply_filters( 'bookster_order_label', $label, $kind, $order_id );
    }

    /**
     * Bookings with their appointments, earliest first. Bookings deleted since the trigger are left out.
     *
     * @param int[] $booking_ids
     * @return array{0: BookingModel[], 1: AppointmentModel[]}
     */
    public function bookings_of( array $booking_ids ): array {
        if ( ! $this->in_trigger ) {
            return $this->load( $booking_ids );
        }
        $key = implode( ',', $booking_ids );
        if ( ! isset( $this->loaded[ $key ] ) ) {
            $this->loaded[ $key ] = $this->load( $booking_ids );
        }
        return $this->loaded[ $key ];
    }

    /**
     * @param int[] $booking_ids
     * @return array{0: BookingModel[], 1: AppointmentModel[]}
     */
    private function load( array $booking_ids ): array {
        $bookings = [];
        foreach ( $booking_ids as $booking_id ) {
            try {
                $bookings[] = $this->bookings_service->get_booking( (int) $booking_id );
            } catch ( \Bookster\Features\Errors\NotFoundException $ex ) {
                continue;
            }
        }
        if ( empty( $bookings ) ) {
            return [ [], [] ];
        }

        $appointments = [];
        $ids          = array_values( array_unique( array_map( fn( $b ) => (int) $b->appointment_id, $bookings ) ) );
        foreach ( $this->appointments_service->find_by_ids_with_info( $ids ) as $appointment ) {
            $appointments[ (int) $appointment->appointment_id ] = $appointment;
        }
        $bookings = array_values(
            array_filter(
                $bookings,
                function ( BookingModel $booking ) use ( $appointments ) {
                    return isset( $appointments[ (int) $booking->appointment_id ] );
                }
            )
        );
        usort(
            $bookings,
            function ( BookingModel $a, BookingModel $b ) use ( $appointments ) {
                return [ $appointments[ (int) $a->appointment_id ]->datetime_start, (int) $a->booking_id ]
                    <=> [ $appointments[ (int) $b->appointment_id ]->datetime_start, (int) $b->booking_id ];
            }
        );
        return [ $bookings, $appointments ];
    }
}
