<?php
namespace Bookster\Features\Email\EmailLoader;

use Bookster\Services\BookingsService;
use Bookster\Services\PaymentService;
use Bookster\Services\SettingsService;
use Bookster\Services\FormatService;
use Bookster\Services\AppointmentPreviewService;
use Bookster\Features\Email\EmailLoader;
use Bookster\Models\AppointmentModel;
use Bookster\Models\BookingModel;
use Bookster\Models\AgentModel;
use Bookster\Models\CustomerModel;
use Bookster\Features\Booking\Details;
use Bookster\Features\Email\DTOs\GeneralOptions;
use Bookster\Features\Email\DTOs\TemplateOptions;
use Bookster\Engine\BEPages\ManagerPage;
use Bookster\Engine\BEPages\AgentPage;
use Bookster\Features\Notice\NoticeScope;
use Bookster\Features\Notice\NoticeText;

/**
 * Send Appointment Details Email
 */
class ApptNoticeEmailLoader implements EmailLoader {

    private const TYPED_TEXT_PLACEHOLDERS = [
        '{customer_name}',
        '{customer_email}',
        '{customer_phone}',
        '{customer_note}',
        '{agent_name}',
        '{agent_email}',
        '{agent_phone}',
    ];

    /** @var array */
    public $placeholders;

    /** @var AppointmentModel */
    protected $appointment;
    /** @var BookingModel */
    protected $booking;
    /** @var Details */
    protected $details;
    /** @var AgentModel */
    protected $agent;
    /** @var CustomerModel|null A booking may have neither a customer nor guest info. */
    protected $customer;

    /** @var NoticeScope|null Several bookings, earliest first; null for one. */
    protected $scope;

    /** @var bool */
    protected $message_has_booking_list = false;

    /** @var GeneralOptions */
    public $general_options;
    /** @var TemplateOptions */
    public $template_options;

    /** @var string[] */
    protected $recipients;
    /** @var array */
    protected $headers;

    /** @var BookingsService */
    protected $bookings_service;
    /** @var PaymentService */
    protected $payment_service;
    /** @var SettingsService */
    protected $settings_service;
    /** @var FormatService */
    protected $format_service;
    /** @var AppointmentPreviewService */
    protected $appointment_preview_service;

    /**
     * @param AppointmentModel $appointment
     * @param BookingModel     $booking
     * @param GeneralOptions   $general_options
     * @param TemplateOptions  $template_options
     * @param string[]         $recipients
     * @param array            $copy_recipients
     * @param array            $headers
     * @param NoticeScope|null $scope
     */
    public function __construct( $appointment, $booking, $general_options, $template_options, $recipients, $copy_recipients = [], $headers = [], $scope = null ) {
        $this->bookings_service            = BookingsService::get_instance();
        $this->payment_service             = PaymentService::get_instance();
        $this->settings_service            = SettingsService::get_instance();
        $this->format_service              = FormatService::get_instance();
        $this->appointment_preview_service = AppointmentPreviewService::get_instance();

        $this->appointment = $appointment;
        $this->booking     = $booking;
        $this->scope       = $scope;
        $this->details     = Details::from_booking_details( $booking->booking_details, $booking->total_amount );
        $this->agent       = $this->appointment->agents[0];
        $this->customer    = $this->booking->customer;

        $this->general_options  = $general_options;
        $this->template_options = $template_options;
        $this->recipients       = $recipients;

        $headers[] = 'Content-Type: text/html; charset=UTF-8';
        $headers[] = 'From: ' . $this->general_options->sender_name . ' <' . $this->general_options->sender_email . '>';
        $headers[] = 'Reply-To: ' . $this->general_options->sender_email;
        foreach ( $copy_recipients as $recipient ) {
            $headers[] = 'Cc: ' . $recipient;
        }
        $this->headers = $headers;

        $this->load_placeholders();
        do_action( 'bookster_appt_notice_email_loader', $this );
    }

    /** The message places {booking_list} itself, so the list is not printed under the date as well. */
    public function message_has_booking_list(): bool {
        return $this->message_has_booking_list;
    }

    protected function load_placeholders() {
        $this->message_has_booking_list = false !== strpos( (string) $this->template_options->message, '{booking_list}' );
        $placeholders                   = array_merge( $this->get_site_placeholders(), $this->get_appointment_placeholders() );
        $this->placeholders             = apply_filters( 'bookster_appt_notice_email_loader_placeholders', $placeholders, $this );
        $short_list                     = (string) ( $this->placeholders['{appt_datetime}'] ?? '' );
        if ( null !== $this->scope && null !== $this->scope->visit ) {
            $short_list                            = $this->format_service->format_appt_datetime( $this->scope->visit );
            $this->placeholders['{appt_datetime}'] = $short_list;
        } elseif ( null !== $this->scope ) {
            $first_text                            = $short_list;
            $this->placeholders['{appt_datetime}'] = NoticeText::appt_datetime( $this->scope->dates, $first_text, [ $this, 'format_date' ] );
            $short_list                            = NoticeText::short_list( $this->scope->dates, $first_text, [ $this, 'format_date' ] );
        }
        if ( ! isset( $this->placeholders['{booking_list}'] ) ) {
            $this->placeholders['{booking_list}'] = null === $this->scope ? $short_list : $this->get_booking_list_html();
        }

        $text_placeholders                   = $this->placeholders;
        $text_placeholders['{booking_list}'] = $short_list;
        $text_placeholders['{site_link}']    = $this->placeholders['{site_title}'];
        $text_placeholders['{Bookster}']     = 'Bookster';

        $this->template_options->subject    = strtr( $this->template_options->subject, $text_placeholders );
        $this->template_options->heading    = strtr( $this->template_options->heading, self::html_placeholders( $text_placeholders ) );
        $html_placeholders                  = self::html_placeholders( $this->placeholders );
        $this->template_options->message    = strtr( $this->template_options->message, $html_placeholders );
        $this->general_options->mail_footer = strtr( $this->general_options->mail_footer, $html_placeholders );
    }

    /**
     * The message is HTML, and `wp_kses_post` keeps links and images: text people type into a
     * booking (names, contact, note) is escaped so it can't add them to a staff email.
     *
     * @param array<string, mixed> $placeholders
     * @return array<string, mixed>
     */
    public static function html_placeholders( array $placeholders ): array {
        foreach ( self::TYPED_TEXT_PLACEHOLDERS as $key ) {
            if ( isset( $placeholders[ $key ] ) ) {
                $placeholders[ $key ] = esc_html( (string) $placeholders[ $key ] );
            }
        }
        return $placeholders;
    }

    protected function get_site_placeholders() {
        $site_title = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );

        return [
            '{site_title}' => $site_title,
            '{site_link}'  => '<a href="' . home_url() . '" target="_blank" style="font-size: inherit;font-weight: inherit; text-decoration: underline; color: ' . esc_attr( $this->general_options->primary_color ) . '">' . $site_title . '</a>',
            '{Bookster}'   => '<a href="https://wpbookster.com" target="_blank" style="font-size: inherit;font-weight: inherit; text-decoration: underline; color: ' . esc_attr( $this->general_options->primary_color ) . '">Bookster</a>',
        ];
    }

    protected function get_appointment_placeholders() {
        $appt_datetime = $this->format_service->format_appt_datetime( $this->appointment );

        $customer = $this->customer;

        return [
            '{appt_number}'    => $this->appointment->appointment_id,
            '{appt_url}'       => $this->get_appt_url(),

            '{appt_datetime}'  => $appt_datetime,
            '{service_name}'   => $this->appointment->service->name,

            '{customer_name}'  => $customer ? trim( $customer->first_name . ' ' . $customer->last_name ) : '',
            '{customer_email}' => $customer ? $customer->email : '',
            '{customer_phone}' => $customer ? $customer->phone : '',

            '{agent_name}'     => $this->agent_names(),
            '{agent_email}'    => $this->agent->email,
            '{agent_phone}'    => $this->agent->phone,

            '{book_status}'    => $this->booking->book_status,
            '{payment_status}' => $this->booking->payment_status,
            '{customer_note}'  => $this->booking->customer_note,

            '{booking_count}'  => (string) ( null === $this->scope ? 1 : $this->scope->count() ),
            '{order_number}'   => (string) ( $this->booking->order_id ?? '' ),
            '{order_total}'    => null === $this->scope || null === $this->scope->order ? '' : $this->payment_service->format_price( $this->scope->order['total_amount'] ),
        ];
    }

    /**
     * A site-time date in the site date format.
     *
     * @param string $site_time
     */
    public function format_date( string $site_time ): string {
        return gmdate( $this->format_service->get_date_format(), strtotime( $site_time ) );
    }

    public function get_scope(): ?NoticeScope {
        return $this->scope;
    }

    /** Customers read what they bought ("Your stay"); staff read the order number. */
    public function get_scope_heading(): string {
        $is_staff = 'new_booking_manager' === $this->template_options->notice_event || false !== strpos( $this->template_options->notice_event, '_agent' );
        if ( $is_staff && null !== $this->scope->order_id ) {
            /* translators: %d: order number */
            return sprintf( __( 'Order #%d', 'bookster' ), $this->scope->order_id );
        }
        return $this->scope->label;
    }

    /**
     * The agent, or for an order of several parts done by different agents, each of them once
     * ("Alison James, Dennis Castro").
     */
    protected function agent_names(): string {
        $agents = [ $this->agent ];
        if ( null !== $this->scope && $this->scope->count() > 1 ) {
            foreach ( $this->scope->bookings as $booking ) {
                $agent = $this->scope->appointment_of( $booking )->agents[0] ?? null;
                if ( $agent ) {
                    $agents[] = $agent;
                }
            }
        }
        return self::names_of( $agents );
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

    /** One line per booking: date and time · service · agent. */
    public function get_booking_list_html(): string {
        $rows = '';
        foreach ( $this->scope->bookings as $booking ) {
            $appointment = $this->scope->appointment_of( $booking );
            $agent       = $appointment->agents[0] ?? null;
            $parts       = array_filter(
                [
                    $this->format_service->format_appt_datetime( $appointment ),
                    $appointment->service->name,
                    $agent ? trim( $agent->first_name . ' ' . $agent->last_name ) : '',
                ]
            );
            $rows       .= '<li style="margin: 0 0 4px;">' . esc_html( implode( ' · ', $parts ) ) . '</li>';
        }
        return '<ul style="margin: 0; padding: 0 0 0 20px;">' . $rows . '</ul>';
    }

    /**
     * Get Appointment Url
     *
     * @return string
     */
    protected function get_appt_url() {
        switch ( $this->template_options->notice_event ) {
            case 'new_booking_manager':
                return admin_url(
                    'admin.php?page=' . ManagerPage::MENU_SLUG . '#/appointments?code=' . $this->appointment->appointment_id
                );

            case 'approved_appt_agent':
            case 'canceled_appt_agent':
            case 'manual_resend_appt_agent':
                return admin_url(
                    'admin.php?page=' . AgentPage::MENU_SLUG . '#/appointments?code=' . $this->appointment->appointment_id
                );

            case 'new_pending_booking_customer':
            case 'approved_appt_customer':
            case 'canceled_appt_customer':
            case 'manual_resend_appt_customer':
            default:
                return $this->appointment_preview_service->get_appt_url_for_customer( $this->appointment, $this->booking );
        }//end switch
    }

    public function get_recipients(): array {
        return $this->recipients;
    }

    public function get_subject(): string {
        return $this->template_options->subject;
    }

    public function get_headers(): array {
        return $this->headers;
    }

    public function get_message(): string {
        $appt_notice_template_file = BOOKSTER_PLUGIN_PATH . 'templates/emails/appt-notification.php';
        $appt_notice_template_file = apply_filters( 'bookster_appt_notice_template_file', $appt_notice_template_file );

        ob_start();
        require $appt_notice_template_file;
        return ob_get_clean();
    }

    /**
     * Print Text Input
     *
     * @param string $input
     */
    protected function print_text_input( $input ) {
        $input = wptexturize( $input );
        echo wp_kses_post( $input );
    }

    /**
     * Print Textarea Input
     *
     * @param string $input
     */
    protected function print_textarea_input( $input ) {
        $input = wpautop( wptexturize( $input ) );
        $input = str_replace( '<p>', '<p style="margin: 0 0 16px; color: inherit; font-size: inherit; font-weight: inherit;">', $input );
        echo wp_kses_post( $input );
    }

    /**
     * Get the appointment model
     *
     * @return AppointmentModel
     */
    public function get_appointment(): AppointmentModel {
        return $this->appointment;
    }

    /**
     * Get the booking model
     *
     * @return BookingModel
     */
    public function get_booking(): BookingModel {
        return $this->booking;
    }

    /**
     * Get the agent model
     *
     * @return AgentModel
     */
    public function get_agent(): AgentModel {
        return $this->agent;
    }

    /**
     * Get the customer model
     *
     * @return CustomerModel|null
     */
    public function get_customer(): ?CustomerModel {
        return $this->customer;
    }

    /**
     * Get the general email options
     *
     * @return GeneralOptions
     */
    public function get_general_options(): GeneralOptions {
        return $this->general_options;
    }
}
