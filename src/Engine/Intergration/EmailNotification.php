<?php
namespace Bookster\Engine\Intergration;

use Bookster\Features\Utils\Decimal;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\SettingsService;
use Bookster\Services\PaymentService;
use Bookster\Services\EmailService;
use Bookster\Services\EmailSettingsService;
use Bookster\Features\Email\EmailLoader;
use Bookster\Features\Email\EmailLoader\ApptNoticeEmailLoader;
use Bookster\Features\Email\EmailLoader\RecordNoticeEmailLoader;
use Bookster\Features\Email\DTOs\GeneralOptions;
use Bookster\Features\Email\DTOs\TemplateOptions;
use Bookster\Features\Notice\Data\Variables;
use Bookster\Features\Notice\NoticeCatalog;
use Bookster\Features\Notice\NoticeRenderer;
use Bookster\Features\Notice\SystemNotices;
use Bookster\Models\CustomerModel;
use Bookster\Features\Notice\NoticeSample;
use Bookster\Features\Notice\NoticeMessage;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Services\NoticeService;

/**
 * The email channel of the built-in notices (NoticeService decides who gets which notice).
 */
class EmailNotification {
    use SingletonTrait;

    /** @var SettingsService */
    private $settings_service;

    /** Hooks Initialization */
    protected function __construct() {
        $this->settings_service = SettingsService::get_instance();

        add_filter( 'bookster_notice_channels', [ $this, 'register_channel' ] );
        add_action( 'bookster_appt_notice_email_after_datetime', [ $this, 'print_booking_list' ] );
        add_action( 'bookster_appt_notice_email_after_booking_details', [ $this, 'print_order_total' ] );
    }

    /**
     * Under the date of a notice about several bookings: every booking, earliest first.
     *
     * @param ApptNoticeEmailLoader $loader
     */
    public function print_booking_list( $loader ) {
        if ( null === $loader->get_scope() || $loader->message_has_booking_list() ) {
            return;
        }
        ?>
        <p style="margin: 16px 0 4px; font-size: 14px; font-weight: 600; color: inherit;">
            <?php echo esc_html( $loader->get_scope_heading() ); ?> (<?php echo esc_html( (string) $loader->get_scope()->count() ); ?>)
        </p>
        <?php
        echo wp_kses_post( $loader->get_booking_list_html() );
    }

    /**
     * Under the booking details of a notice about several bookings: what they cost together. Not for agents.
     *
     * @param ApptNoticeEmailLoader $loader
     */
    public function print_order_total( $loader ) {
        $scope = $loader->get_scope();
        if ( null === $scope || null === $scope->order ) {
            return;
        }
        $payment_service = PaymentService::get_instance();
        $refunded        = Decimal::from_string( (string) ( $scope->order['refunded_amount'] ?? '0' ) );
        $rows            = [
            /* translators: %d: number of bookings */
            sprintf( __( 'Total for all %d bookings', 'bookster' ), $scope->count() ) => $scope->order['total_amount'],
            // What was received: a refund shows beside it and never makes money owed.
            __( 'Paid Amount', 'bookster' ) => Decimal::from_string( (string) $scope->order['paid_amount'] )->add( $refunded )->to_string(),
        ];
        if ( $refunded->greater_than( Decimal::zero() ) ) {
            $rows[ __( 'Refunded', 'bookster' ) ] = $refunded->to_string();
        }
        $rows[ __( 'Due', 'bookster' ) ] = $scope->order['due_amount'];
        ?>
        <table style="border: 0; border-spacing: 0; width: 100%; margin: 16px 0 0;">
            <?php foreach ( $rows as $label => $amount ) : ?>
                <tr>
                    <td style="padding: 4px 0 0; margin: 0; font-weight: 600;"><?php echo esc_html( $label ); ?></td>
                    <td style="padding: 4px 0 0; margin: 0; font-weight: 600; text-align: right;"><?php echo esc_html( $payment_service->format_price( (string) $amount ) ); ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php
    }

    /**
     * @param array $channels
     */
    public function register_channel( $channels ) {
        $channels['email'] = [
            'enabled' => [ $this, 'enabled_notices' ],
            'deliver' => [ $this, 'deliver' ],
            'editor'  => [
                'label'     => __( 'Email', 'bookster' ),
                'fields'    => [ $this, 'editor_fields' ],
                'values'    => [ $this, 'editor_values' ],
                'defaults'  => [ $this, 'editor_defaults' ],
                'save'      => [ $this, 'editor_save' ],
                'render'    => [ $this, 'editor_render' ],
                'send_test' => [ $this, 'editor_send_test' ],
            ],
        ];
        return $channels;
    }

    /**
     * @param string $notice
     * @return array[]
     */
    public function editor_fields( string $notice ): array {
        $fields = [
            [
                'key'      => 'subject',
                'label'    => __( 'Subject', 'bookster' ),
                'type'     => 'text',
                'tags'     => true,
                'required' => true,
                'max'      => 100,
            ],
            [
                'key'      => 'heading',
                'label'    => __( 'Heading', 'bookster' ),
                'type'     => 'text',
                'tags'     => true,
                'required' => true,
                'max'      => 100,
            ],
            [
                'key'      => 'message',
                'label'    => __( 'Message', 'bookster' ),
                'type'     => 'textarea',
                'tags'     => true,
                'required' => true,
                'max'      => 500,
            ],
        ];
        if ( 'new_booking_manager' === $notice ) {
            $fields[] = [
                'key'   => 'recipient',
                'label' => __( 'Recipient', 'bookster' ),
                'type'  => 'email',
                'tags'  => false,
            ];
        }
        return $fields;
    }

    /** @return array Notice id => subject, heading, message, enabled; the manager notice adds its recipient. */
    public function editor_values(): array {
        return $this->editor_fields_of( EmailSettingsService::get_instance()->get_email_settings() );
    }

    /** @return array */
    public function editor_defaults(): array {
        return array_map(
            fn( $values ) => array_diff_key( $values, [ 'enabled' => true ] ),
            $this->editor_fields_of( EmailSettingsService::get_instance()->get_default_email_settings() )
        );
    }

    /**
     * Writes today's keys: `notifications.<notice>` and, for the manager notice, `manager_email.recipient`.
     *
     * @param string $notice
     * @param array  $values enabled and / or subject, heading, message (and recipient).
     */
    public function editor_save( string $notice, array $values ) {
        $settings_service = EmailSettingsService::get_instance();
        if ( ! isset( $values['subject'] ) ) {
            $settings_service->update_notice_enabled( $notice, $values['enabled'] );
            return;
        }
        $settings = $settings_service->get_email_settings();
        $options  = array_merge(
            $settings['notifications'][ $notice ] ?? [],
            array_intersect_key( $values, array_flip( [ 'enabled', 'subject', 'heading', 'message' ] ) )
        );
        $manager  = isset( $values['recipient'] ) ? array_merge( $settings['manager_email'], [ 'recipient' => $values['recipient'] ] ) : null;
        $settings_service->update_notice_options( $notice, $options, $manager );
        do_action(
            'bookster_update_email_notice_options',
            array_filter(
                [
                    'notice_event'   => $notice,
                    'notice_options' => $options,
                    'manager_email'  => $manager,
                ]
            )
        );
    }

    /**
     * @param string       $notice
     * @param array        $fields
     * @param NoticeSample $sample
     * @return array subject, body (the whole email's HTML).
     */
    public function editor_render( string $notice, array $fields, NoticeSample $sample ): array {
        $loader = $this->preview_loader( $notice, $fields, $sample, [] );
        return [
            'subject' => $loader->get_subject(),
            'body'    => $loader->get_message(),
        ];
    }

    /**
     * @param string       $notice
     * @param array        $fields
     * @param NoticeSample $sample
     * @param string       $to
     */
    public function editor_send_test( string $notice, array $fields, NoticeSample $sample, string $to ): bool {
        return true === EmailService::get_instance()->send_mail_loader( $this->preview_loader( $notice, $fields, $sample, [ $to ] ) );
    }

    /**
     * @param string       $notice
     * @param array        $fields
     * @param NoticeSample $sample
     * @param string[]     $recipients
     */
    public function preview_loader( string $notice, array $fields, NoticeSample $sample, array $recipients ): EmailLoader {
        $template = array_intersect_key( $fields, array_flip( [ 'subject', 'heading', 'message' ] ) );
        if ( ! self::is_about_bookings( $notice ) ) {
            return $this->record_loader( $notice, $template, $recipients, Variables::sample_of_scope( SystemNotices::scope_of( $notice ) ) );
        }
        return EmailService::get_instance()->notice_loader(
            $sample->appointment,
            $sample->booking,
            $notice,
            array_intersect_key( $fields, array_flip( [ 'subject', 'heading', 'message' ] ) ),
            $recipients,
            [],
            $sample->scope,
            $sample->values_for( $notice )
        );
    }

    /**
     * @param array $settings Email settings.
     * @return array Notice id => editor values.
     */
    private function editor_fields_of( array $settings ): array {
        $out = [];
        foreach ( NoticeCatalog::ids() as $notice ) {
            $saved          = $settings['notifications'][ $notice ] ?? [];
            $out[ $notice ] = [
                'subject' => (string) ( $saved['subject'] ?? '' ),
                'heading' => (string) ( $saved['heading'] ?? '' ),
                'message' => (string) ( $saved['message'] ?? '' ),
            ];
            if ( ! NoticeCatalog::is_manual( $notice ) ) {
                $out[ $notice ]['enabled'] = true === ( $saved['enabled'] ?? false );
            }
            if ( 'new_booking_manager' === $notice ) {
                $out[ $notice ]['recipient'] = (string) ( $settings['manager_email']['recipient'] ?? '' );
            }
        }
        return $out;
    }

    /** @return string[] */
    public function enabled_notices(): array {
        $notifications = $this->settings_service->get_manager_data()['emailSettings']['notifications'];
        return array_keys(
            array_filter(
                $notifications,
                function ( $notification ) {
                    return true === ( $notification['enabled'] ?? false );
                }
            )
        );
    }

    /**
     * The email of one delivery, from the booking as it is now.
     *
     * @param array $delivery See NoticeService.
     * @param array $trigger  See TriggerService::emit().
     * @throws NotFoundException When the booking or its appointment is gone.
     */
    public function deliver( array $delivery, array $trigger ): NoticeMessage {
        if ( empty( $delivery['booking_ids'] ) ) {
            return $this->deliver_record( $delivery );
        }
        [ $appt, $booking, $scope, $agent_ids, $values ] = NoticeService::get_instance()->context_of( $delivery );

        $email  = EmailService::get_instance();
        $loader = $email->appt_notice_loader( $appt, $booking, $delivery['notice'], $scope, $agent_ids, $values );
        if ( null === $loader ) {
            return NoticeMessage::skip( __( 'No email address', 'bookster' ) );
        }
        return NoticeMessage::ready(
            array_merge( $loader->get_recipients(), $loader->get_copy_recipients() ),
            fn() => $email->send_mail_loader( $loader )
        );
    }

    /**
     * The email of a delivery about a record with no bookings, such as a package purchase: to its customer.
     *
     * @param array $delivery See NoticeService.
     * @throws NotFoundException When the record is gone.
     */
    private function deliver_record( array $delivery ): NoticeMessage {
        $notice = (string) $delivery['notice'];
        // Its add-on was switched off since: its saved text stays, but nothing fills its tags.
        if ( null === SystemNotices::rule_of( $notice ) ) {
            return NoticeMessage::skip( 'The notice is no longer registered: ' . $notice );
        }
        $email    = $this->settings_service->get_manager_data()['emailSettings'];
        $settings = $email['notifications'][ $notice ] ?? null;
        $customer = SystemNotices::RECIPIENT_CUSTOMER === $delivery['recipient'] ? CustomerModel::find( (int) ( $delivery['recipient_ids'][0] ?? 0 ) ) : null;
        $address  = $customer ? (string) $customer->email : '';
        if ( null === $settings || '' === $address ) {
            return NoticeMessage::skip( __( 'No email address', 'bookster' ) );
        }
        $values = NoticeService::values_of_data( (array) ( $delivery['data'] ?? [] ) ) + [ 'site' => NoticeRenderer::site_values( (string) ( $email['general_options']['primary_color'] ?? '' ) ) ];
        $loader = $this->record_loader( $notice, $settings, [ $address ], $values );
        return NoticeMessage::ready( [ $address ], fn() => EmailService::get_instance()->send_mail_loader( $loader ) );
    }

    /**
     * @param string   $notice
     * @param array    $template   subject, heading, message.
     * @param string[] $recipients
     * @param array    $values     Item values by item id.
     */
    private function record_loader( string $notice, array $template, array $recipients, array $values ): RecordNoticeEmailLoader {
        return new RecordNoticeEmailLoader(
            GeneralOptions::from_json( $this->settings_service->get_manager_data()['emailSettings']['general_options'] ),
            TemplateOptions::from_json( $template, $notice ),
            $recipients,
            $values
        );
    }

    /**
     * A notice whose text reads bookings; one about a record with none, such as a package purchase, is not.
     *
     * @param string $notice
     */
    private static function is_about_bookings( string $notice ): bool {
        return in_array( 'booking', Variables::scopes()[ SystemNotices::scope_of( $notice ) ]['items'] ?? [], true );
    }
}
