<?php
namespace Bookster\Services;

use Bookster\Features\Notice\NoticeTextStore;
use Bookster\Features\Notice\SystemNotices;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Email Settings Service
 *
 * @method static EmailSettingsService get_instance()
 */
class EmailSettingsService extends BaseService {
    use SingletonTrait;

    public const CORE_SETTINGS_EMAIL_OPTION = 'bookster_core_settings_email';

    public function get_email_settings() {
        return array_replace_recursive(
            $this->get_default_email_settings(),
            get_option( self::CORE_SETTINGS_EMAIL_OPTION, [] )
        );
    }

    public function update_general_options( $options ) {
        $saved                    = $this->saved();
        $saved['general_options'] = $options;
        $this->store( $saved );
    }

    public function update_notice_options( $notice_event, $notice_options, $manager_email = null ) {
        $saved                                   = $this->saved();
        $saved['notifications'][ $notice_event ] = $notice_options;
        if ( $manager_email ) {
            $saved['manager_email'] = $manager_email;
        }
        $this->store( $saved );
    }

    public function update_notice_enabled( $notice_event, $enabled ) {
        $saved = $this->saved();
        $saved['notifications'][ $notice_event ]['enabled'] = $enabled;
        $this->store( $saved );
    }

    /** Drops saved notice text equal to a default in a language it could have been saved in. */
    public function drop_saved_defaults() {
        $saved = $this->saved();
        if ( empty( $saved['notifications'] ) || ! is_array( $saved['notifications'] ) ) {
            return;
        }
        $saved['notifications'] = NoticeTextStore::edits_only(
            $saved['notifications'],
            NoticeTextStore::in_saved_languages( fn() => $this->get_default_email_settings()['notifications'] )
        );
        update_option( self::CORE_SETTINGS_EMAIL_OPTION, $saved );
    }

    private function saved(): array {
        $saved = get_option( self::CORE_SETTINGS_EMAIL_OPTION, [] );
        return is_array( $saved ) ? $saved : [];
    }

    private function store( array $saved ) {
        if ( isset( $saved['notifications'] ) && is_array( $saved['notifications'] ) ) {
            $saved['notifications'] = NoticeTextStore::edits_only( $saved['notifications'], [ $this->get_default_email_settings()['notifications'] ] );
        }
        update_option( self::CORE_SETTINGS_EMAIL_OPTION, $saved );
    }

    public function get_default_email_settings() {
        $defaults = [
            'general_options' => [
                'sender_name'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
                'sender_email'    => get_bloginfo( 'admin_email' ),
                'mail_footer'     => '{site_link} - Powered by {Bookster}',

                'primary_color'   => '#2563EB',
                'text_color'      => '#1F2937',
                'mail_background' => '#F3F4F5',
                'body_background' => '#FFFFFF',
            ],
            'notifications'   => [
                'new_booking_manager'          => [
                    'enabled' => true,
                    'subject' => __( '[{site_title}]: New appointment {booking_ref}', 'bookster' ),
                    'heading' => __( 'New appointment: {booking_ref}', 'bookster' ),
                    'message' => __( "Hi <strong>Manager</strong>,\nYou have received a new appointment from {customer_name}.", 'bookster' ),
                ],

                'new_pending_booking_customer' => [
                    'enabled' => true,
                    'subject' => __( 'Your {site_title} appointment request has been received!', 'bookster' ),
                    'heading' => __( 'Appointment received {booking_ref}', 'bookster' ),
                    'message' => __( "Hi <strong>{customer_name}</strong>,\nThank you for booking with us. We are working on your schedule.", 'bookster' ),
                ],
                'approved_appt_customer'       => [
                    'enabled' => true,
                    'subject' => __( 'Your {site_title} appointment has been confirmed!', 'bookster' ),
                    'heading' => __( 'Appointment confirmed {booking_ref}', 'bookster' ),
                    'message' => __( "Hi <strong>{customer_name}</strong>,\nYour {service_name} appointment has been confirmed.", 'bookster' ),
                ],
                'canceled_appt_customer'       => [
                    'enabled' => false,
                    'subject' => __( 'Your {site_title} appointment has been canceled!', 'bookster' ),
                    'heading' => __( 'Appointment canceled {booking_ref}', 'bookster' ),
                    'message' => __( "Hi <strong>{customer_name}</strong>,\nYour {service_name} appointment has been canceled.", 'bookster' ),
                ],

                'approved_appt_agent'          => [
                    'enabled' => true,
                    'subject' => __( '[{site_title}]: Approved appointment {booking_ref}', 'bookster' ),
                    'heading' => __( 'Approved appointment: {booking_ref}', 'bookster' ),
                    'message' => __( "Hi <strong>{agent_name}</strong>,\nCongratulation on the {service_name} appointment with {customer_name}!", 'bookster' ),
                ],
                'canceled_appt_agent'          => [
                    'enabled' => false,
                    'subject' => __( '[{site_title}]: Canceled appointment {booking_ref}', 'bookster' ),
                    'heading' => __( 'Canceled appointment: {booking_ref}', 'bookster' ),
                    'message' => __( "Hi <strong>{agent_name}</strong>,\nYour {service_name} appointment with {customer_name} has been canceled.", 'bookster' ),
                ],
                'moved_appt_customer'          => [
                    'enabled' => false,
                    'subject' => __( 'Your {site_title} appointment has a new time', 'bookster' ),
                    'heading' => __( 'Appointment moved {booking_ref}', 'bookster' ),
                    'message' => __( "Hi <strong>{customer_name}</strong>,\nYour {service_name} appointment has moved to {appt_datetime}.", 'bookster' ),
                ],
                'moved_appt_agent'             => [
                    'enabled' => false,
                    'subject' => __( '[{site_title}]: Moved appointment {booking_ref}', 'bookster' ),
                    'heading' => __( 'Moved appointment: {booking_ref}', 'bookster' ),
                    'message' => __( "Hi <strong>{agent_name}</strong>,\nYour {service_name} appointment with {customer_name} has moved to {appt_datetime}.", 'bookster' ),
                ],
                'refund_issued_customer'       => [
                    'enabled' => true,
                    'subject' => __( 'Refund issued: {refund_amount}', 'bookster' ),
                    'heading' => __( 'Your refund is on its way', 'bookster' ),
                    'message' => __( 'Hi {customer_first_name}, we have refunded {refund_amount}. {refund_reason} {refund_how}', 'bookster' ),
                ],

                'manual_resend_appt_customer'  => [
                    'subject' => __( 'Details for appointment {booking_ref} on {site_title}', 'bookster' ),
                    'heading' => __( 'Details for appointment {booking_ref}', 'bookster' ),
                    'message' => __( "Hi <strong>{customer_name}</strong>,\nYou have a {service_name} appointment with {agent_name}.", 'bookster' ),
                ],
                'manual_resend_appt_agent'     => [
                    'subject' => __( '[{site_title}]: Details for appointment {booking_ref}', 'bookster' ),
                    'heading' => __( 'Details for appointment {booking_ref}', 'bookster' ),
                    'message' => __( "Hi <strong>{agent_name}</strong>,\nYou have a {service_name} appointment with {customer_name}.", 'bookster' ),
                ],
            ],
            'manager_email'   => [
                'recipient' => get_bloginfo( 'admin_email' ),
                'cc_emails' => [],
            ],
        ];
        foreach ( SystemNotices::notices() as $notice => $rule ) {
            if ( ! isset( SystemNotices::NOTICES[ $notice ] ) && isset( $rule['email'] ) && is_array( $rule['email'] ) ) {
                $defaults['notifications'][ $notice ] = $rule['email'] + [ 'enabled' => true ];
            }
        }
        return $defaults;
    }
}
