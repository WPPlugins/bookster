<?php
namespace Bookster\Features\Notice;

use Bookster\Features\Notice\Data\Variables;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Services\FormatService;
use Bookster\Services\PaymentService;

/**
 * The one tag set of email and SMS notices: reads a notice's records into data item values, gives each
 * channel its tags, and fills saved text. Saved text holds flat `{tag}`s only.
 *
 * The loaders keep their order of steps, since add-ons filter in between: tag values, then the loader's
 * placeholder filter, then the dates of several bookings (scope_dates()), then render().
 *
 * @parity none — WP-dependent glue.
 */
class NoticeRenderer {

    /**
     * Item values of one notice, keyed by item id (Data\Variables).
     *
     * @param AppointmentModel $appointment The first booking's appointment.
     * @param BookingModel     $booking     The first booking.
     * @param NoticeScope|null $scope       Several bookings; null for one.
     * @param string           $appt_url    Where the recipient opens the booking.
     * @param string           $link_color  Color of links in an email.
     * @param array            $more        Item values beyond the bookings', such as a refund's, by item id.
     * @return array
     */
    public static function values_of( $appointment, $booking, ?NoticeScope $scope, string $appt_url, string $link_color = '', array $more = [] ): array {
        $format     = FormatService::get_instance();
        $refs       = NoticeRefs::of_booking( $booking, (int) $appointment->appointment_id );
        $first_text = $format->format_appt_datetime( $appointment );
        $agent      = self::agent_of( $appointment->agents[0] ?? null );
        $contact    = $booking->contact_or_customer();
        // A walk-in logged without a name reads as "Guest", as the booking's customer label does.
        if ( null !== $contact && empty( $booking->customer_id ) && '' === $contact['first_name'] . $contact['last_name'] ) {
            $contact['first_name'] = __( 'Guest', 'bookster' );
        }

        $booking_values = [
            'ref'            => $refs['{booking_ref}'],
            'datetime'       => $first_text,
            'status'         => $booking->book_status,
            'payment_status' => $booking->payment_status,
            'note'           => $booking->customer_note,
            'url'            => $appt_url,
            'seats'          => (int) $booking->seats,
            'customer'       => [
                'name'       => $contact ? trim( $contact['first_name'] . ' ' . $contact['last_name'] ) : '',
                'first_name' => $contact ? $contact['first_name'] : '',
                'last_name'  => $contact ? $contact['last_name'] : '',
                'email'      => $contact ? $contact['email'] : '',
                'phone'      => $contact ? $contact['phone'] : '',
            ],
            'agent'          => $agent,
            'service'        => [ 'name' => $appointment->service->name ],
        ];

        $agents = [ $appointment->agents[0] ?? null ];
        if ( null !== $scope ) {
            foreach ( $scope->bookings as $one ) {
                $agents[] = $scope->appointment_of( $one )->agents[0] ?? null;
            }
        }

        $values = [
            'site'    => self::site_values( $link_color ),
            'booking' => $booking_values,
            'order'   => [
                'ref'          => $refs['{order_ref}'],
                'virtual'      => null === ( null === $scope ? $booking->order_id : $scope->order_id ),
                'label'        => null === $scope ? '' : $scope->label,
                // The first booking's page until the customer dashboard has an order view.
                'url'          => $appt_url,
                // Dates of several bookings come in scope_dates(), after the loader's placeholder filter.
                'when'         => $first_text,
                'count'        => null === $scope ? 1 : $scope->count(),
                'booking_list' => [
                    'text' => $first_text,
                    'html' => null === $scope ? $first_text : self::booking_list_html( $scope ),
                ],
                'total'        => null === $scope || null === $scope->order ? '' : PaymentService::get_instance()->format_price( (string) $scope->order['total_amount'] ),
                'agent_names'  => self::names_of( array_filter( $agents ) ),
                'bookings'     => [ $booking_values ],
                'customer'     => $booking_values['customer'],
            ],
        ] + $more;
        /**
         * Item values of one notice. An add-on that registers an item and tags fills its values here.
         *
         * @param array            $values      Item values by item id.
         * @param AppointmentModel $appointment
         * @param BookingModel     $booking
         * @param NoticeScope|null $scope
         */
        return apply_filters( 'bookster_notice_values', $values, $appointment, $booking, $scope );
    }

    /**
     * @param string $link_color Color of links in an email.
     * @return array The `site` item's values.
     */
    public static function site_values( string $link_color = '' ): array {
        $site_title = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
        $link_style = 'font-size: inherit;font-weight: inherit; text-decoration: underline; color: ' . esc_attr( $link_color );
        return [
            'title'  => $site_title,
            'link'   => [
                'text' => $site_title,
                'html' => '<a href="' . home_url() . '" target="_blank" style="' . $link_style . '">' . $site_title . '</a>',
            ],
            'credit' => [
                'text' => 'Bookster',
                'html' => '<a href="https://wpbookster.com" target="_blank" style="' . $link_style . '">Bookster</a>',
            ],
        ];
    }

    /**
     * Tags a channel fills, from item values: HTML forms for an email, text for an SMS.
     *
     * @param array  $values  From values_of().
     * @param string $channel email | sms.
     * @return array<string, string>
     */
    public static function tags_of( array $values, string $channel ): array {
        return Variables::tag_values( $values, $channel, Variables::CHANNEL_EMAIL === $channel ? Variables::FORM_HTML : Variables::FORM_TEXT );
    }

    /**
     * `{appt_datetime}` and the short `{booking_list}` of several bookings, from the first booking's text
     * as the placeholder filter left it (e.g. in the customer's timezone).
     *
     * @param string        $first_text
     * @param NoticeScope   $scope
     * @param string|null   $visit_text  One span for an order attended as one visit, e.g. a bundle.
     * @param callable|null $format_date fn( string $site_time ): string; format_date() by default.
     * @return array{0: string, 1: string} When, short list.
     */
    public static function scope_dates( string $first_text, NoticeScope $scope, ?string $visit_text = null, ?callable $format_date = null ): array {
        if ( null !== $visit_text ) {
            return [ $visit_text, $visit_text ];
        }
        $format_date = $format_date ?? [ self::class, 'format_date' ];
        return [ NoticeText::appt_datetime( $scope->dates, $first_text, $format_date ), NoticeText::short_list( $scope->dates, $first_text, $format_date ) ];
    }

    /**
     * Fills saved text. A `#` right before a ref tag goes, since a ref brings its own prefix.
     *
     * @param string $text
     * @param array  $placeholders Tag => value.
     * @param bool   $html         The text is HTML: typed text is escaped, so it can't add links or images.
     */
    public static function render( string $text, array $placeholders, bool $html ): string {
        return strtr( NoticeRefs::without_hash( $text ), $html ? self::escaped( $placeholders ) : $placeholders );
    }

    /**
     * @param array<string, mixed> $placeholders
     * @return array<string, mixed> With the values of typed-text tags escaped.
     */
    public static function escaped( array $placeholders ): array {
        foreach ( Variables::user_text_tags( Variables::CHANNEL_EMAIL ) as $tag ) {
            if ( isset( $placeholders[ $tag ] ) ) {
                $placeholders[ $tag ] = esc_html( (string) $placeholders[ $tag ] );
            }
        }
        return $placeholders;
    }

    /**
     * A site-time date in the site date format.
     *
     * @param string $site_time
     */
    public static function format_date( string $site_time ): string {
        return gmdate( FormatService::get_instance()->get_date_format(), strtotime( $site_time ) );
    }

    /**
     * @param object[] $agents Agents with `agent_id`, `first_name`, `last_name`.
     * @return string Each agent once, in the order given: "Alison James, Dennis Castro".
     */
    public static function names_of( array $agents ): string {
        $names = [];
        foreach ( $agents as $agent ) {
            $names[ (int) $agent->agent_id ] = trim( $agent->first_name . ' ' . $agent->last_name );
        }
        return implode( ', ', $names );
    }

    /**
     * One line per booking: date and time · service · agent.
     *
     * @param NoticeScope $scope
     */
    public static function booking_list_html( NoticeScope $scope ): string {
        $format = FormatService::get_instance();
        $rows   = '';
        foreach ( $scope->bookings as $booking ) {
            $appointment = $scope->appointment_of( $booking );
            $agent       = $appointment->agents[0] ?? null;
            $parts       = array_filter(
                [
                    $format->format_appt_datetime( $appointment ),
                    $appointment->service->name,
                    $agent ? trim( $agent->first_name . ' ' . $agent->last_name ) : '',
                ]
            );
            $rows       .= '<li style="margin: 0 0 4px;">' . esc_html( implode( ' · ', $parts ) ) . '</li>';
        }
        return '<ul style="margin: 0; padding: 0 0 0 20px;">' . $rows . '</ul>';
    }

    /**
     * @param object|null $agent
     * @return array<string, string>
     */
    private static function agent_of( $agent ): array {
        return [
            'name'       => $agent ? trim( $agent->first_name . ' ' . $agent->last_name ) : '',
            'first_name' => $agent ? (string) $agent->first_name : '',
            'last_name'  => $agent ? (string) $agent->last_name : '',
            'email'      => $agent ? (string) $agent->email : '',
            'phone'      => $agent ? (string) $agent->phone : '',
        ];
    }
}
