<?php
namespace Bookster\Features\Notice;

use Bookster\Features\Enums\BookStatusEnum;

/**
 * The built-in notices: which trigger sends which notice to whom — no WP calls, no DB access. Ids are the
 * keys of the email and Twilio notification settings.
 *
 * @parity none — server-only rule.
 */
class SystemNotices {

    public const RECIPIENT_MANAGER  = 'manager';
    public const RECIPIENT_CUSTOMER = 'customer';
    public const RECIPIENT_AGENT    = 'agent';

    /**
     * Per notice — on: trigger actions (booking or order) · to: recipient · status: only items in this status ·
     * by_customer: only when the customer acted.
     */
    public const NOTICES = [
        'new_booking_manager'          => [
            'on'          => [ 'created' ],
            'to'          => self::RECIPIENT_MANAGER,
            'by_customer' => true,
        ],
        'new_pending_booking_customer' => [
            'on'     => [ 'created' ],
            'to'     => self::RECIPIENT_CUSTOMER,
            'status' => BookStatusEnum::PENDING,
        ],
        'approved_appt_customer'       => [
            'on'     => [ 'created', 'approved' ],
            'to'     => self::RECIPIENT_CUSTOMER,
            'status' => BookStatusEnum::APPROVED,
        ],
        'approved_appt_agent'          => [
            'on'     => [ 'created', 'approved' ],
            'to'     => self::RECIPIENT_AGENT,
            'status' => BookStatusEnum::APPROVED,
        ],
        'canceled_appt_customer'       => [
            'on'     => [ 'canceled' ],
            'to'     => self::RECIPIENT_CUSTOMER,
            'status' => BookStatusEnum::CANCELED,
        ],
        'canceled_appt_agent'          => [
            'on'     => [ 'canceled' ],
            'to'     => self::RECIPIENT_AGENT,
            'status' => BookStatusEnum::CANCELED,
        ],
    ];

    /**
     * One delivery per notice and recipient. Agents get only the items they work on (agent_groups_of()).
     *
     * @param string   $trigger     TriggerCatalog trigger.
     * @param array[]  $items       booking_id, book_status, customer_id, agent_ids — in date order.
     * @param bool     $by_customer The customer acted.
     * @param string[] $enabled     Notice ids switched on for the channel.
     * @return array[] notice, recipient (manager | customer | agent), recipient_ids (customer id, agent ids,
     *                 none for the manager), booking_ids.
     */
    public static function deliveries_of( string $trigger, array $items, bool $by_customer, array $enabled ): array {
        $action     = TriggerCatalog::action_of( $trigger );
        $deliveries = [];

        foreach ( self::NOTICES as $notice => $rule ) {
            if ( ! in_array( $notice, $enabled, true ) || ! in_array( $action, $rule['on'], true ) ) {
                continue;
            }
            if ( ! empty( $rule['by_customer'] ) && ! $by_customer ) {
                continue;
            }

            $matching = array_values(
                array_filter(
                    $items,
                    function ( $item ) use ( $rule ) {
                        return ! isset( $rule['status'] ) || $rule['status'] === $item['book_status'];
                    }
                )
            );
            $groups   = self::RECIPIENT_AGENT === $rule['to'] ? self::agent_groups_of( $matching ) : self::groups_of( $rule['to'], $matching );
            foreach ( $groups as $group ) {
                $deliveries[] = [
                    'notice'        => $notice,
                    'recipient'     => $rule['to'],
                    'recipient_ids' => $group['recipient_ids'],
                    'booking_ids'   => $group['booking_ids'],
                ];
            }
        }//end foreach

        return $deliveries;
    }

    /**
     * Each agent once, with only the items they work on. Agents with the same items share one delivery,
     * as a single booking's notice goes to all of its agents at once.
     *
     * @param array[] $items See deliveries_of().
     * @return array[] recipient_ids (agent ids, ascending), booking_ids.
     */
    public static function agent_groups_of( array $items ): array {
        $by_agent = [];
        foreach ( $items as $item ) {
            foreach ( array_unique( array_map( 'intval', $item['agent_ids'] ?? [] ) ) as $agent_id ) {
                $by_agent[ $agent_id ][] = (int) $item['booking_id'];
            }
        }
        ksort( $by_agent );

        $groups = [];
        foreach ( $by_agent as $agent_id => $booking_ids ) {
            $key = implode( ',', $booking_ids );
            if ( ! isset( $groups[ $key ] ) ) {
                $groups[ $key ] = [
                    'recipient_ids' => [],
                    'booking_ids'   => $booking_ids,
                ];
            }
            $groups[ $key ]['recipient_ids'][] = $agent_id;
        }
        return array_values( $groups );
    }

    /**
     * Whether any built-in notice listens to the trigger.
     *
     * @param string $trigger TriggerCatalog trigger.
     */
    public static function has_notices_for( string $trigger ): bool {
        $action = TriggerCatalog::action_of( $trigger );
        foreach ( self::NOTICES as $rule ) {
            if ( in_array( $action, $rule['on'], true ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param string  $recipient manager | customer.
     * @param array[] $items     See deliveries_of().
     * @return array[] recipient_ids, booking_ids.
     */
    private static function groups_of( string $recipient, array $items ): array {
        $groups = [];
        foreach ( $items as $item ) {
            $recipient_ids = self::RECIPIENT_CUSTOMER === $recipient && isset( $item['customer_id'] ) ? [ (int) $item['customer_id'] ] : [];
            $key           = implode( ',', $recipient_ids );
            if ( ! isset( $groups[ $key ] ) ) {
                $groups[ $key ] = [
                    'recipient_ids' => $recipient_ids,
                    'booking_ids'   => [],
                ];
            }
            $groups[ $key ]['booking_ids'][] = (int) $item['booking_id'];
        }
        return array_values( $groups );
    }
}
