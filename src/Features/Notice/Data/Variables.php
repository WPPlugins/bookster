<?php
namespace Bookster\Features\Notice\Data;

use Bookster\Features\Notice\Data\Items\AgentItem;
use Bookster\Features\Notice\Data\Items\AppointmentItem;
use Bookster\Features\Notice\Data\Items\BookingItem;
use Bookster\Features\Notice\Data\Items\CustomerItem;
use Bookster\Features\Notice\Data\Items\OrderItem;
use Bookster\Features\Notice\Data\Items\RefundItem;
use Bookster\Features\Notice\Data\Items\ServiceItem;
use Bookster\Features\Notice\Data\Items\SiteItem;
use Bookster\Features\Notice\TriggerCatalog;

/**
 * The variable registry: data items, the scopes triggers carry, and the paths variables read, such as
 * `booking.customer.email`. Saved text holds flat `{tag}`s, each standing for one path.
 *
 * @parity none — the admin reads export().
 */
class Variables {

    public const CHANNEL_EMAIL = 'email';
    public const CHANNEL_SMS   = 'sms';

    public const FORM_TEXT = 'text';
    public const FORM_HTML = 'html';

    /**
     * Every tag saved text may hold, and the path it reads. Per-booking paths read the notice's first
     * booking; `order.*` covers all of its bookings.
     */
    public const TAGS = [
        '{site_title}'          => 'site.title',
        '{site_link}'           => 'site.link',
        '{Bookster}'            => 'site.credit',
        '{appt_number}'         => 'booking.ref',
        '{booking_ref}'         => 'booking.ref',
        '{order_number}'        => 'order.ref',
        '{order_ref}'           => 'order.ref',
        '{appt_url}'            => 'booking.url',
        '{order_url}'           => 'order.url',
        '{appt_datetime}'       => 'order.when',
        '{service_name}'        => 'booking.service.name',
        '{customer_name}'       => 'booking.customer.name',
        '{customer_first_name}' => 'booking.customer.first_name',
        '{customer_email}'      => 'booking.customer.email',
        '{customer_phone}'      => 'booking.customer.phone',
        '{agent_name}'          => 'order.agent_names',
        '{agent_email}'         => 'booking.agent.email',
        '{agent_phone}'         => 'booking.agent.phone',
        '{book_status}'         => 'booking.status',
        '{payment_status}'      => 'booking.payment_status',
        '{customer_note}'       => 'booking.note',
        '{booking_list}'        => 'order.booking_list',
        '{booking_count}'       => 'order.count',
        '{order_total}'         => 'order.total',
        '{contact_name}'        => 'booking.customer.name',
        '{contact_email}'       => 'booking.customer.email',
        '{contact_phone}'       => 'booking.customer.phone',
        '{refund_amount}'       => 'refund.amount',
        '{refund_reason}'       => 'refund.reason',
        '{refund_method}'       => 'refund.method',
        '{refund_how}'          => 'refund.how',
    ];

    /** Other names of a tag: still filled, but the admin lists only the main one, so a path shows once. */
    public const LEGACY_TAGS = [ '{appt_number}', '{order_number}', '{contact_name}', '{contact_email}', '{contact_phone}' ];

    /** An SMS has always named only the first booking's agent. */
    private const CHANNEL_TAGS = [
        self::CHANNEL_SMS => [
            '{agent_name}' => 'booking.agent.name',
        ],
    ];

    /** @var array<string, DataItem>|null */
    private static $items = null;

    /** @var array<string, string[]> By channel. */
    private static $user_text_tags = [];

    /** @return array<string, DataItem> By id. */
    public static function items(): array {
        if ( null === self::$items ) {
            $core = [ new BookingItem(), new OrderItem(), new AppointmentItem(), new CustomerItem(), new AgentItem(), new ServiceItem(), new SiteItem(), new RefundItem() ];
            /**
             * Data items notices can read. An add-on adds its own item, or a relation on its item to a core one.
             *
             * @param DataItem[] $items
             */
            $items       = apply_filters( 'bookster_notice_data_items', $core );
            self::$items = [];
            foreach ( $items as $item ) {
                if ( $item instanceof DataItem ) {
                    self::$items[ $item->id() ] = $item;
                }
            }
        }
        return self::$items;
    }

    /** Forgets the items read through the filter, for a test or an add-on loaded late. */
    public static function reset(): void {
        self::$items          = null;
        self::$user_text_tags = [];
    }

    /**
     * What each trigger scope carries: the items at its root, and where its `items[]` list and `count` are.
     *
     * @return array<string, array{items: string[], list: ?string, count: ?string}>
     */
    public static function scopes(): array {
        $bookings = [
            'items' => [ 'booking', 'order', 'site' ],
            'list'  => 'order.bookings',
            'count' => 'order.count',
        ];
        /**
         * Trigger scopes. An add-on adds one for its own trigger, e.g. a package purchase.
         *
         * @param array $scopes
         */
        return apply_filters(
            'bookster_notice_scopes',
            [
                'booking'     => $bookings,
                'order'       => $bookings,
                // A refund of a booking or an order: its bookings, and the refund.
                'refund'      => [
                    'items' => [ 'booking', 'order', 'refund', 'site' ],
                    'list'  => 'order.bookings',
                    'count' => 'order.count',
                ],
                'appointment' => [
                    'items' => [ 'appointment', 'site' ],
                    'list'  => 'appointment.bookings',
                    'count' => 'appointment.count',
                ],
                'customer'    => [
                    'items' => [ 'customer', 'site' ],
                    'list'  => null,
                    'count' => null,
                ],
            ]
        );
    }

    /**
     * Every variable of a scope: each root item's fields, then those of its relations, one level down.
     *
     * @param string $scope
     * @return array<string, Field> By path.
     */
    public static function of_scope( string $scope ): array {
        $items = self::items();
        $paths = [];
        foreach ( self::scopes()[ $scope ]['items'] ?? [] as $id ) {
            if ( ! isset( $items[ $id ] ) ) {
                continue;
            }
            foreach ( $items[ $id ]->fields() as $field ) {
                $paths[ $id . '.' . $field->name ] = $field;
            }
            foreach ( $items[ $id ]->relations() as $name => $relation ) {
                foreach ( isset( $items[ $relation['item'] ] ) ? $items[ $relation['item'] ]->fields() : [] as $field ) {
                    $paths[ $id . '.' . $name . '.' . $field->name ] = $field;
                }
            }
        }
        return $paths;
    }

    /**
     * The field a path ends at, or null for a path no item has.
     *
     * @param string $path
     */
    public static function field_of( string $path ): ?Field {
        $items    = self::items();
        $segments = explode( '.', $path );
        $name     = array_pop( $segments );
        $item     = $items[ array_shift( $segments ) ] ?? null;
        foreach ( $segments as $segment ) {
            $relation = null === $item ? null : ( $item->relations()[ $segment ] ?? null );
            $item     = null === $relation ? null : ( $items[ $relation['item'] ] ?? null );
        }
        return null === $item ? null : $item->field( $name );
    }

    /**
     * The tags a channel fills, and their paths. A tag the channel can't print stays as typed.
     *
     * @param string $channel
     * @return array<string, string> Tag => path.
     */
    public static function tags( string $channel ): array {
        $tags = array_merge( self::TAGS, self::CHANNEL_TAGS[ $channel ] ?? [] );
        /**
         * Tags saved text may hold. An add-on adds a tag for a path of its own item.
         *
         * @param array<string, string> $tags    Tag => path.
         * @param string                $channel email | sms.
         */
        $tags = apply_filters( 'bookster_notice_tags', $tags, $channel );
        return array_filter(
            $tags,
            function ( $path ) use ( $channel ) {
                $field = self::field_of( $path );
                return null !== $field && $field->prints_in( $channel );
            }
        );
    }

    /**
     * A path's value. A list on the way reads its first item; an HTML field gives the form asked for.
     *
     * @param string $path
     * @param array  $values Item values by item id.
     * @param string $form   text | html.
     * @return mixed Null when the path or a value on it is missing.
     */
    public static function resolve( string $path, array $values, string $form = self::FORM_TEXT ) {
        $value = $values;
        foreach ( explode( '.', $path ) as $segment ) {
            if ( is_array( $value ) && array_key_exists( 0, $value ) ) {
                $value = $value[0];
            }
            if ( ! is_array( $value ) || ! array_key_exists( $segment, $value ) ) {
                return null;
            }
            $value = $value[ $segment ];
        }
        if ( is_array( $value ) && array_key_exists( self::FORM_TEXT, $value ) ) {
            return $value[ $form ] ?? $value[ self::FORM_TEXT ];
        }
        return $value;
    }

    /**
     * The value of every tag the channel fills.
     *
     * @param array  $values  Item values by item id.
     * @param string $channel
     * @param string $form    text | html.
     * @return array<string, string> Tag => value.
     */
    public static function tag_values( array $values, string $channel, string $form ): array {
        $out = [];
        foreach ( self::tags( $channel ) as $tag => $path ) {
            $value = self::resolve( $path, $values, $form );
            if ( null === $value ) {
                // No value for it in this notice: the tag stays as typed.
                continue;
            }
            if ( is_bool( $value ) ) {
                $value = $value ? '1' : '';
            }
            $out[ $tag ] = is_scalar( $value ) ? (string) $value : '';
        }
        return $out;
    }

    /**
     * Tags whose value is text someone typed into a booking.
     *
     * @param string $channel
     * @return string[]
     */
    public static function user_text_tags( string $channel ): array {
        if ( isset( self::$user_text_tags[ $channel ] ) ) {
            return self::$user_text_tags[ $channel ];
        }
        $tags = [];
        foreach ( self::tags( $channel ) as $tag => $path ) {
            if ( Field::USER_TEXT === self::field_of( $path )->type ) {
                $tags[] = $tag;
            }
        }
        self::$user_text_tags[ $channel ] = $tags;
        return $tags;
    }

    /**
     * Sample values for every item a scope carries, for previews and send tests.
     *
     * @param string $scope
     * @return array Item values by item id.
     */
    public static function sample_of_scope( string $scope ): array {
        $items  = self::items();
        $values = [];
        foreach ( self::scopes()[ $scope ]['items'] ?? [] as $id ) {
            if ( isset( $items[ $id ] ) ) {
                $values[ $id ] = $items[ $id ]->sample();
            }
        }
        return $values;
    }

    /**
     * The registry as the admin reads it: items, scopes, triggers, and per channel the tags it lists.
     *
     * @return array
     */
    public static function export(): array {
        $items = [];
        foreach ( self::items() as $id => $item ) {
            $fields = [];
            foreach ( $item->fields() as $field ) {
                $fields[ $field->name ] = [
                    'type'     => $field->type,
                    'label'    => $field->label,
                    'channels' => $field->channels,
                ];
            }
            $items[ $id ] = [
                'label'     => $item->label(),
                // Objects, so an item with none still reads as {} in the admin.
                'fields'    => (object) $fields,
                'relations' => (object) $item->relations(),
            ];
        }

        $tags = [];
        foreach ( [ self::CHANNEL_EMAIL, self::CHANNEL_SMS ] as $channel ) {
            $tags[ $channel ] = [];
            foreach ( self::tags( $channel ) as $tag => $path ) {
                if ( in_array( $tag, self::LEGACY_TAGS, true ) ) {
                    continue;
                }
                $field              = self::field_of( $path );
                $tags[ $channel ][] = [
                    'tag'   => $tag,
                    'path'  => $path,
                    'label' => $field->label,
                    'type'  => $field->type,
                    'group' => explode( '.', $path )[0],
                ];
            }
        }

        return [
            'items'    => $items,
            'scopes'   => self::scopes(),
            'triggers' => TriggerCatalog::entries(),
            'tags'     => $tags,
        ];
    }
}
