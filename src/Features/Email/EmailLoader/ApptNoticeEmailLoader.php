<?php
namespace Bookster\Features\Email\EmailLoader;

use Bookster\Features\Record\RecordTypes;
use Bookster\Services\RecordRefsService;
use Bookster\Features\Notice\NoticeRefs;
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
use Bookster\Features\Notice\NoticeRenderer;
use Bookster\Features\Notice\Data\Variables;

/**
 * Send Appointment Details Email
 */
class ApptNoticeEmailLoader implements EmailLoader {

    /** @var array */
    public $placeholders;

    /** @var array Item values of this notice, NoticeRenderer::values_of(). */
    protected $values = [];

    /** @var array<string, string> Email tags from $values, before the placeholder filter. */
    protected $tags = [];

    /** @var array Item values beyond the bookings', such as a refund's, by item id. */
    protected $more_values = [];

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
    /** @var string[] */
    protected $copy_recipients = [];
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
     * @param array            $more_values Item values beyond the bookings', such as a refund's, by item id.
     */
    public function __construct( $appointment, $booking, $general_options, $template_options, $recipients, $copy_recipients = [], $headers = [], $scope = null, array $more_values = [] ) {
        $this->bookings_service            = BookingsService::get_instance();
        $this->payment_service             = PaymentService::get_instance();
        $this->settings_service            = SettingsService::get_instance();
        $this->format_service              = FormatService::get_instance();
        $this->appointment_preview_service = AppointmentPreviewService::get_instance();

        $this->appointment = $appointment;
        $this->booking     = $booking;
        $this->scope       = $scope;
        $this->more_values = $more_values;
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
        $this->copy_recipients = $copy_recipients;
        $this->headers         = $headers;

        $this->load_placeholders();
        do_action( 'bookster_appt_notice_email_loader', $this );
    }

    /** The message places {booking_list} itself, so the list is not printed under the date as well. */
    public function message_has_booking_list(): bool {
        return $this->message_has_booking_list;
    }

    protected function load_placeholders() {
        $this->message_has_booking_list = false !== strpos( (string) $this->template_options->message, '{booking_list}' );
        $this->values                   = NoticeRenderer::values_of( $this->appointment, $this->booking, $this->scope, $this->get_appt_url(), (string) $this->general_options->primary_color, $this->more_values );
        $this->tags                     = NoticeRenderer::tags_of( $this->values, Variables::CHANNEL_EMAIL );
        $placeholders                   = array_merge( $this->get_site_placeholders(), $this->get_appointment_placeholders() );
        $this->placeholders             = apply_filters( 'bookster_appt_notice_email_loader_placeholders', $placeholders, $this );
        $short_list                     = (string) ( $this->placeholders['{appt_datetime}'] ?? '' );
        if ( null !== $this->scope ) {
            $visit_text = null === $this->scope->visit ? null : $this->format_service->format_appt_datetime( $this->scope->visit );
            [ $this->placeholders['{appt_datetime}'], $short_list ] = NoticeRenderer::scope_dates( $short_list, $this->scope, $visit_text, [ $this, 'format_date' ] );
        }
        if ( ! isset( $this->placeholders['{booking_list}'] ) ) {
            $this->placeholders['{booking_list}'] = null === $this->scope ? $short_list : $this->get_booking_list_html();
        }

        $text_placeholders                   = $this->placeholders;
        $text_placeholders['{booking_list}'] = $short_list;
        $text_placeholders['{site_link}']    = $this->placeholders['{site_title}'] ?? '';
        $text_placeholders['{Bookster}']     = 'Bookster';

        $this->template_options->subject    = NoticeRenderer::render( $this->template_options->subject, $text_placeholders, false );
        $this->template_options->heading    = NoticeRenderer::render( $this->template_options->heading, $text_placeholders, true );
        $this->template_options->message    = NoticeRenderer::render( $this->template_options->message, $this->placeholders, true );
        $this->general_options->mail_footer = NoticeRenderer::render( $this->general_options->mail_footer, $this->placeholders, true );
    }

    /**
     * The message is HTML, and `wp_kses_post` keeps links and images: text people type into a
     * booking (names, contact, note) is escaped so it can't add them to a staff email.
     *
     * @param array<string, mixed> $placeholders
     * @return array<string, mixed>
     */
    public static function html_placeholders( array $placeholders ): array {
        return NoticeRenderer::escaped( $placeholders );
    }

    protected function get_site_placeholders() {
        return array_intersect_key( $this->tags, array_flip( [ '{site_title}', '{site_link}', '{Bookster}' ] ) );
    }

    /** Tags of the first booking. The dates and list of several bookings come after the placeholder filter. */
    protected function get_appointment_placeholders() {
        return array_diff_key( $this->tags, array_flip( [ '{site_title}', '{site_link}', '{Bookster}', '{booking_list}' ] ) );
    }

    /**
     * A site-time date in the site date format.
     *
     * @param string $site_time
     */
    public function format_date( string $site_time ): string {
        return NoticeRenderer::format_date( $site_time );
    }

    public function get_scope(): ?NoticeScope {
        return $this->scope;
    }

    /** Customers read what they bought ("Your stay"); staff read the order number. */
    public function get_scope_heading(): string {
        $is_staff = 'new_booking_manager' === $this->template_options->notice_event || false !== strpos( $this->template_options->notice_event, '_agent' );
        if ( $is_staff && null !== $this->scope->order_id ) {
            // The first booking's order is the scope's, and its ref is already read; the Notifications preview's order has no row.
            $ref = (int) $this->booking->order_id === (int) $this->scope->order_id ? (string) Variables::resolve( 'order.ref', $this->values ) : '';
            if ( '' === $ref ) {
                $ref = NoticeRefs::values( null, 0, RecordRefsService::get_instance()->ensure( RecordTypes::ORDER, $this->scope->order_id ), $this->scope->order_id )['{order_ref}'];
            }
            /* translators: %s: order reference, e.g. OR-7F3K9Q */
            return sprintf( __( 'Order reference %s', 'bookster' ), $ref );
        }
        return $this->scope->label;
    }

    /**
     * @param object[] $agents Agents with `agent_id`, `first_name`, `last_name`.
     * @return string Each agent once, in the order given: "Alison James, Dennis Castro".
     */
    public static function names_of( array $agents ): string {
        return NoticeRenderer::names_of( $agents );
    }

    /** One line per booking: date and time · service · agent. */
    public function get_booking_list_html(): string {
        return (string) Variables::resolve( 'order.booking_list', $this->values, Variables::FORM_HTML );
    }

    /** The agent, or for an order of several parts each of them once ("Alison James, Dennis Castro"). */
    protected function agent_names(): string {
        return (string) Variables::resolve( 'order.agent_names', $this->values );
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
            case 'moved_appt_agent':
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

    /** @return string[] */
    public function get_copy_recipients(): array {
        return $this->copy_recipients;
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

        $level = ob_get_level();
        ob_start();
        try {
            require $appt_notice_template_file;
        } catch ( \Throwable $ex ) {
            // A template or add-on hook that throws, maybe inside its own buffer, must not leave half an email in the response.
            while ( ob_get_level() > $level ) {
                ob_end_clean();
            }
            throw $ex;
        }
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
