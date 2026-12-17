<?php
namespace Bookster\Engine;

use Bookster\Features\Record\RecordTypes;
use Bookster\Features\Record\RefBackfill;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\BookingModel;
use Bookster\Models\Database\DataModel;
use Bookster\Models\OrderModel;
use Bookster\Services\RecordRefsService;

/**
 * Creates a missing ref when a row is read, so nothing waits for the backfill.
 *
 * @method static RecordRefs get_instance()
 */
class RecordRefs {
    use SingletonTrait;

    protected function __construct() {
        add_filter( 'bookster_run_handlers', [ $this, 'register_backfills' ] );
        add_filter( 'bookster_data_model_' . BookingModel::TABLE . '_rows', [ $this, 'fill_booking_rows' ] );
        add_filter( 'bookster_data_model_' . BookingModel::TABLE . '_init', [ $this, 'fill_booking' ] );
        add_filter( 'bookster_data_model_' . OrderModel::TABLE . '_init', [ $this, 'fill_order' ] );
    }

    /** @param array $handlers */
    public function register_backfills( array $handlers ): array {
        foreach ( [ RecordTypes::BOOKING, RecordTypes::ORDER ] as $type ) {
            $handlers[ RefBackfill::name( $type ) ] = new RefBackfill( $type );
        }
        return $handlers;
    }

    /**
     * A query that didn't select `ref` has no key for it and is left alone.
     *
     * @param array[] $rows
     */
    public function fill_booking_rows( array $rows ): array {
        foreach ( $rows as &$row ) {
            if ( array_key_exists( 'ref', $row ) && null === $row['ref'] && ! empty( $row['booking_id'] ) ) {
                $row['ref'] = RecordRefsService::get_instance()->ensure( RecordTypes::BOOKING, (int) $row['booking_id'] );
            }
            if ( array_key_exists( 'order_ref', $row ) && null === $row['order_ref'] && ! empty( $row['order_id'] ) ) {
                $row['order_ref'] = RecordRefsService::get_instance()->ensure( RecordTypes::ORDER, (int) $row['order_id'] );
            }
        }
        unset( $row );
        return $rows;
    }

    /** @param DataModel $booking */
    public function fill_booking( DataModel $booking ): DataModel {
        $order_id = (int) $booking->order_id;
        if ( $order_id > 0 && $booking->has_attribute( 'order_ref' ) && null === $booking->order_ref ) {
            $booking->order_ref = RecordRefsService::get_instance()->ensure( RecordTypes::ORDER, $order_id );
        }
        return $this->fill( $booking, RecordTypes::BOOKING, (int) $booking->booking_id );
    }

    /** @param DataModel $order */
    public function fill_order( DataModel $order ): DataModel {
        return $this->fill( $order, RecordTypes::ORDER, (int) $order->order_id );
    }

    /**
     * @param DataModel $model
     * @param string    $type
     * @param int       $id
     */
    private function fill( DataModel $model, string $type, int $id ): DataModel {
        if ( $id > 0 && $model->has_attribute( 'ref' ) && null === $model->ref ) {
            $model->ref = RecordRefsService::get_instance()->ensure( $type, $id );
        }
        return $model;
    }
}
