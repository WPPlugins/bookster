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
     * Per notice — on: trigger actions (booking or order) · triggers: or these triggers by name · to:
     * recipient · status: only items in this status · by_customer: only when the customer acted · if: only
     * when this root key is true · data: root keys the delivery carries for rendering · claim: the data key
     * whose value makes the delivery once only · scope: the Variables scope its text reads (default
     * `booking`) · channels: the only channels that send it (default all).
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
        'moved_appt_customer'          => [
            'on'     => [ 'moved' ],
            'to'     => self::RECIPIENT_CUSTOMER,
            'status' => BookStatusEnum::APPROVED,
        ],
        'moved_appt_agent'             => [
            'on'     => [ 'moved' ],
            'to'     => self::RECIPIENT_AGENT,
            'status' => BookStatusEnum::APPROVED,
        ],
        // `notify` is the refund dialog's email box; a refund made outside Bookster that a webhook reports has it false.
        'refund_issued_customer'       => [
            'triggers' => [ TriggerCatalog::REFUND_ISSUED ],
            'to'       => self::RECIPIENT_CUSTOMER,
            'if'       => 'notify',
            'data'     => [ 'refund_id' ],
            'claim'    => 'refund_id',
            'scope'    => 'refund',
            'channels' => [ 'email' ],
        ],
    ];

    /**
     * Core notices and the ones add-ons register.
     *
     * @return array<string, array> Notice id => rule, as in NOTICES.
     */
    public static function notices(): array {
        /**
         * Register a notice on an add-on trigger: id => a rule as in NOTICES, with `triggers` and `to`, plus
         * `label`, `after` (the notice id its row follows on Notifications › Messages) and `email` (default
         * enabled, subject, heading, message). A trigger that carries no bookings reaches only a customer
         * notice, sent to its root `customer_id`. Core ids can't be replaced, and a rule without `triggers` or
         * `to` is left out.
         *
         * @param array $notices
         */
        $added = apply_filters( 'bookster_system_notices', [] );
        $valid = array_filter(
            is_array( $added ) ? $added : [],
            function ( $rule ) {
                return is_array( $rule ) && ! empty( $rule['triggers'] ) && is_array( $rule['triggers'] )
                    && in_array( $rule['to'] ?? null, [ self::RECIPIENT_MANAGER, self::RECIPIENT_CUSTOMER, self::RECIPIENT_AGENT ], true );
            }
        );
        return array_merge( $valid, self::NOTICES );
    }

    /**
     * @param string $notice
     * @return array|null Its rule; null for an id no one registered.
     */
    public static function rule_of( string $notice ): ?array {
        return self::notices()[ $notice ] ?? null;
    }

    /**
     * One delivery per notice and recipient. Agents get only the items they work on (agent_groups_of()).
     *
     * @param string   $trigger     TriggerCatalog trigger.
     * @param array[]  $items       booking_id, book_status, customer_id, agent_ids — in date order; none
     *                              for a trigger about a record with no bookings, such as a package purchase.
     * @param bool     $by_customer The customer acted.
     * @param string[] $enabled     Notice ids switched on for the channel.
     * @param array    $root        The TriggerService root, for a rule's `if` and `data`.
     * @return array[] notice, recipient (manager | customer | agent), recipient_ids (customer id, agent ids,
     *                 none for the manager), booking_ids; data and claim when the rule has them.
     */
    public static function deliveries_of( string $trigger, array $items, bool $by_customer, array $enabled, array $root = [] ): array {
        $deliveries = [];

        foreach ( self::notices() as $notice => $rule ) {
            if ( ! in_array( $notice, $enabled, true ) || ! self::listens( $rule, $trigger ) ) {
                continue;
            }
            if ( ! empty( $rule['by_customer'] ) && ! $by_customer ) {
                continue;
            }
            if ( isset( $rule['if'] ) && empty( $root[ $rule['if'] ] ) ) {
                continue;
            }
            $data = array_intersect_key( $root, array_flip( $rule['data'] ?? [] ) );

            $matching = array_values(
                array_filter(
                    $items,
                    function ( $item ) use ( $rule ) {
                        return ! isset( $rule['status'] ) || $rule['status'] === $item['book_status'];
                    }
                )
            );
            $groups   = self::RECIPIENT_AGENT === $rule['to'] ? self::agent_groups_of( $matching ) : self::groups_of( $rule['to'], $matching );
            if ( empty( $items ) && self::RECIPIENT_CUSTOMER === $rule['to'] && ! empty( $root['customer_id'] ) ) {
                $groups = [
                    [
                        'recipient_ids' => [ (int) $root['customer_id'] ],
                        'booking_ids'   => [],
                    ],
                ];
            }
            foreach ( $groups as $group ) {
                $deliveries[] = [
                    'notice'        => $notice,
                    'recipient'     => $rule['to'],
                    'recipient_ids' => $group['recipient_ids'],
                    'booking_ids'   => $group['booking_ids'],
                ] + array_filter(
                    [
                        'data'  => $data,
                        // Per recipient: one order may hold several customers' bookings.
                        'claim' => isset( $rule['claim'] ) ? $notice . ':' . ( $data[ $rule['claim'] ] ?? '' ) . ':' . implode( ',', $group['recipient_ids'] ) : null,
                    ]
                );
            }
        }//end foreach

        return $deliveries;
    }

    /**
     * @param array  $rule    A NOTICES entry.
     * @param string $trigger TriggerCatalog trigger.
     */
    private static function listens( array $rule, string $trigger ): bool {
        if ( isset( $rule['triggers'] ) ) {
            return in_array( $trigger, $rule['triggers'], true );
        }
        return TriggerCatalog::is_core_booking_event( $trigger ) && in_array( TriggerCatalog::action_of( $trigger ), $rule['on'] ?? [], true );
    }

    /**
     * @param string $notice
     * @return string The Variables scope the notice's text reads.
     */
    public static function scope_of( string $notice ): string {
        return self::rule_of( $notice )['scope'] ?? 'booking';
    }

    /**
     * @param string $notice
     * @return string[]|null The only channels that send it; null for every channel.
     */
    public static function channels_of( string $notice ): ?array {
        return self::rule_of( $notice )['channels'] ?? null;
    }

    /**
     * @param string $notice
     * @param string $channel Channel id.
     */
    public static function sends_on( string $notice, string $channel ): bool {
        $channels = self::channels_of( $notice );
        return null === $channels || in_array( $channel, $channels, true );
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
     * Whether any built-in notice listens to the trigger: core booking and order events by action, other
     * triggers only by name. An add-on trigger that carries bookings, such as `package.created`, sends none.
     *
     * @param string $trigger TriggerCatalog trigger.
     */
    public static function has_notices_for( string $trigger ): bool {
        foreach ( self::notices() as $rule ) {
            if ( self::listens( $rule, $trigger ) ) {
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
