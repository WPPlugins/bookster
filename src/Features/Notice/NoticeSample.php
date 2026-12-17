<?php
namespace Bookster\Features\Notice;

use Bookster\Features\Notice\Data\Items\AgentItem;
use Bookster\Features\Notice\Data\Items\BookingItem;
use Bookster\Features\Notice\Data\Items\CustomerItem;
use Bookster\Features\Notice\Data\Items\OrderItem;
use Bookster\Features\Notice\Data\Items\ServiceItem;
use Bookster\Features\Notice\Data\Variables;
use Bookster\Features\Order\BookingDates;
use Bookster\Models\AgentModel;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\CustomerModel;

/**
 * Bookings built from the data items' samples, for the Notifications page's preview and Send test. The
 * loaders that send real notices render them, so a preview is what gets sent.
 *
 * Ids are negative and the refs are set, so the loaders write no ref rows; add-on filters may still look
 * the ids up and find nothing. Models go through init_from_data(), so add-ons' init filters give them the
 * attributes their notice hooks read, as on a booking loaded from the database. An order needs a positive id to show its ref; ORDER_ID stands in.
 *
 * @parity none — WP-dependent glue.
 */
class NoticeSample {

    public const ORDER_ID = 2147483647;

    /** @var AppointmentModel */
    public $appointment;

    /** @var BookingModel */
    public $booking;

    /** @var NoticeScope|null Two bookings of one order; null for one booking. */
    public $scope;

    /**
     * @param bool $many An order with two bookings.
     */
    public function __construct( bool $many ) {
        $booking = ( new BookingItem() )->sample();
        $order   = ( new OrderItem() )->sample();
        $first   = wp_date( 'Y-m-d', strtotime( '+7 days' ) );
        $second  = wp_date( 'Y-m-d', strtotime( '+14 days' ) );

        [ $this->appointment, $this->booking ] = $this->pair( 1, $first, $booking, $many ? $order : null );
        if ( ! $many ) {
            return;
        }

        $other       = $this->pair( 2, $second, array_merge( $booking, [ 'ref' => $order['bookings'][1]['ref'] ] ), $order );
        $total       = (float) preg_replace( '/[^0-9.]/', '', (string) $order['total'] );
        $paid        = 'complete' === $booking['payment_status'] ? $total : 0;
        $this->scope = new NoticeScope(
            [ $this->booking, $other[1] ],
            [
                (int) $this->appointment->appointment_id => $this->appointment,
                (int) $other[0]->appointment_id          => $other[0],
            ],
            BookingDates::dates_of( [ $this->appointment->datetime_start, $other[0]->datetime_start ], false ),
            [
                'total_amount' => $total,
                'paid_amount'  => $paid,
                'due_amount'   => $total - $paid,
            ],
            self::ORDER_ID,
            (string) $order['label']
        );
    }

    /**
     * Samples of the items a notice's scope carries beyond the bookings', such as a refund.
     *
     * @param string $notice
     * @return array Item values by item id.
     */
    public function values_for( string $notice ): array {
        $booking = Variables::scopes()['booking']['items'];
        $items   = Variables::items();
        $values  = [];
        foreach ( Variables::scopes()[ SystemNotices::scope_of( $notice ) ]['items'] ?? [] as $id ) {
            if ( ! in_array( $id, $booking, true ) && isset( $items[ $id ] ) ) {
                $values[ $id ] = $items[ $id ]->sample();
            }
        }
        return $values;
    }

    /**
     * @param int        $n       1 or 2.
     * @param string     $date    Y-m-d, site time.
     * @param array      $booking BookingItem values.
     * @param array|null $order   OrderItem values; null for a booking without an order.
     * @return array{0: AppointmentModel, 1: BookingModel}
     */
    private function pair( int $n, string $date, array $booking, ?array $order ): array {
        $agent    = ( new AgentItem() )->sample();
        $customer = ( new CustomerItem() )->sample();
        $service  = ( new ServiceItem() )->sample();

        $appointment = AppointmentModel::init_from_data(
            [
                'appointment_id' => -$n,
                'datetime_start' => $date . ' 10:00:00',
                'datetime_end'   => $date . ' 11:00:00',
                'abs_min_start'  => 600,
                'abs_min_end'    => 660,
                'agents'         => [
                    AgentModel::init_from_data(
                        [
                            'agent_id'   => -1,
                            'first_name' => $agent['first_name'],
                            'last_name'  => $agent['last_name'],
                            'email'      => $agent['email'],
                            'phone'      => $agent['phone'],
                        ]
                    ),
                ],
                'service'        => (object) [ 'name' => $service['name'] ],
            ]
        );
        $model       = BookingModel::init_from_data(
            [
                'booking_id'      => -$n,
                'appointment_id'  => -$n,
                'customer_id'     => -1,
                'ref'             => self::code_of( (string) $booking['ref'] ),
                'order_id'        => null === $order ? null : self::ORDER_ID,
                'order_ref'       => null === $order ? null : self::code_of( (string) $order['ref'] ),
                'book_status'     => $booking['status'],
                'payment_status'  => $booking['payment_status'],
                'customer_note'   => $booking['note'],
                // Notices read the booking's contact (BookingModel::contact_or_customer()).
                'contact'         => [
                    'first_name' => $customer['first_name'],
                    'last_name'  => $customer['last_name'],
                    'email'      => $customer['email'],
                    'phone'      => $customer['phone'],
                ],
                'customer'        => CustomerModel::init_from_data(
                    [
                        'customer_id' => -1,
                        'first_name'  => $customer['first_name'],
                        'last_name'   => $customer['last_name'],
                        'email'       => $customer['email'],
                        'phone'       => $customer['phone'],
                    ]
                ),
                'booking_details' => [
                    'booking' => [
                        'items'    => [
                            [
                                'id'        => 'sample',
                                'title'     => $service['name'],
                                'quantity'  => 1,
                                'unitPrice' => 80,
                                'amount'    => 80,
                            ],
                        ],
                        'subtotal' => 80,
                    ],
                ],
                'total_amount'    => 80,
                'paid_amount'     => 'complete' === $booking['payment_status'] ? '80' : '0',
                'seats'           => (int) $booking['seats'],
            ]
        );
        return [ $appointment, $model ];
    }

    /**
     * A display ref without its prefix: `BK-7F3K9Q` → `7F3K9Q`.
     *
     * @param string $ref
     */
    private static function code_of( string $ref ): string {
        $dash = strpos( $ref, '-' );
        return false === $dash ? $ref : substr( $ref, $dash + 1 );
    }
}
