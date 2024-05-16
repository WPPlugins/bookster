<?php
namespace Bookster\Features\Constants;

use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Services\EmailsService;
use Bookster\Services\AuthService;

/**
 * Settings Data
 */
class SettingsData {

    const DEFAULT_GENERAL_SETTINGS = [
        'time_slot_step'             => 30,
        'default_appointment_status' => BookStatusEnum::PENDING,
        'items_per_page'             => 20,
        'phone_country_code'         => 'us',
        'time_system'                => '12h',
        'date_format'                => 'YYYY-MM-DD',
        'book_restriction_earliest'  => [ 'no_restriction' ],
        'book_restriction_latest'    => [ 'no_restriction' ],
    ];

    const DEFAULT_WEEKLY_SETTINGS = [
        0 => [
            'working' => false,
            'periods' => [],
        ],
        1 => [
            'working' => true,
            'periods' => [
                [
                    'start' => [
                        'hour'      => 8,
                        'minute'    => 0,
                        'absMinute' => 480,
                    ],
                    'end'   => [
                        'hour'      => 17,
                        'minute'    => 0,
                        'absMinute' => 1020,
                    ],
                ],
            ],
        ],
        2 => [
            'working' => true,
            'periods' => [
                [
                    'start' => [
                        'hour'      => 8,
                        'minute'    => 0,
                        'absMinute' => 480,
                    ],
                    'end'   => [
                        'hour'      => 17,
                        'minute'    => 0,
                        'absMinute' => 1020,
                    ],
                ],
            ],
        ],
        3 => [
            'working' => true,
            'periods' => [
                [
                    'start' => [
                        'hour'      => 8,
                        'minute'    => 0,
                        'absMinute' => 480,
                    ],
                    'end'   => [
                        'hour'      => 17,
                        'minute'    => 0,
                        'absMinute' => 1020,
                    ],
                ],
            ],
        ],
        4 => [
            'working' => true,
            'periods' => [
                [
                    'start' => [
                        'hour'      => 8,
                        'minute'    => 0,
                        'absMinute' => 480,
                    ],
                    'end'   => [
                        'hour'      => 17,
                        'minute'    => 0,
                        'absMinute' => 1020,
                    ],
                ],
            ],
        ],
        5 => [
            'working' => true,
            'periods' => [
                [
                    'start' => [
                        'hour'      => 8,
                        'minute'    => 0,
                        'absMinute' => 480,
                    ],
                    'end'   => [
                        'hour'      => 17,
                        'minute'    => 0,
                        'absMinute' => 1020,
                    ],
                ],
            ],
        ],
        6 => [
            'working' => true,
            'periods' => [
                [
                    'start' => [
                        'hour'      => 8,
                        'minute'    => 0,
                        'absMinute' => 480,
                    ],
                    'end'   => [
                        'hour'      => 17,
                        'minute'    => 0,
                        'absMinute' => 1020,
                    ],
                ],
            ],
        ],

    ];

    const DEFAULT_PERMISSION_SETTINGS = [
        'agents_link_wp_users'               => 'auto',
        'agents_allow_edit_appointment'      => false,
        'agents_allow_edit_settings'         => false,
        'customers_link_wp_users'            => 'manual',
        'customers_allow_cancel_appointment' => false,
        'customer_dashboard_page_id'         => null,
    ];

    const DEFAULT_PAYMENT_SETTINGS = [
        'currency'          => 'USD',
        'currency_symbol'   => '$',
        'currency_position' => 'before',
        // 'enable_pay_deposit'          => false,
        // 'deposit_percentage'          => 50,
        'payment-later'     => [
            'enabled' => true,
        ],
    ];

    public static function get_default_holidays_settings() {
        return [
            'every_year'    => null,
            'specific_year' => null,
        ];
    }

    public static function get_default_email_layout( $header = false, $content = false ) {
        $default_new_booking_template = EmailsService::get_instance()->get_template( 'default-new-booking-template' );

        if ( $header ) {
            $default_new_booking_template = str_replace( '{header}', $header, $default_new_booking_template );
        }

        if ( $content ) {
            $default_new_booking_template = str_replace( '{content}', $content, $default_new_booking_template );
        }

        return $default_new_booking_template;
    }

    public static function get_default_sent_content_customer() {
        $header = '<p style="margin: 0px;">' . esc_html__( 'Thank you for your booking', 'bookster' ) . '</p>';

        $content  = '<p>' . esc_html__( 'Hi', 'bookster' ) . ' <b>{customer_firstname}</b></p>';
        $content .= '<p>' . esc_html__( 'You have a new appointment', 'bookster' ) . ' <b>#{appointment_id}</b></p>';
        $content .= '<p>{appointment_detail}</p>';
        $content .= '<p>' . esc_html__( 'Thanks for using our service!', 'bookster' ) . '</p>';

        $default_template = self::get_default_email_layout( $header, $content );

        return $default_template;
    }

    public static function get_default_sent_content_agent() {
        $header = '<p style="margin: 0px;">' . esc_html__( 'New booking', 'bookster' ) . ': <b>#{appointment_id}</b></p>';

        $content  = '<p>' . esc_html__( 'You have received the following order from', 'bookster' ) . ' <b>{customer_firstname} {customer_lastname}</b></p>';
        $content .= '<p>{appointment_detail}</p>';
        $content .= '<p>' . esc_html__( 'Congratulations on the book service.', 'bookster' ) . '</p>';

        $default_template = self::get_default_email_layout( $header, $content );

        return $default_template;
    }

    public static function get_default_footer_template() {
        $footer = '<p style="margin: 0px;">' . esc_html__( 'Question? Contact ', 'bookster' ) . '<a href="' . get_bloginfo( 'url' ) . '">' . get_bloginfo( 'name' ) . '</a></p>';
        return $footer;
    }

    public static function get_default_notice_settings() {
        return [
            'notice_email_test'      => AuthService::get_instance()->get_wp_user_info()['email'],
            'notice_templates_part'  => [
                'footer'      => self::get_default_footer_template(),
                'appt_detail' => EmailsService::get_instance()->get_template( 'parts/appointment-detail' ),
            ],
            'notice_templates_email' => [
                'apptnew' => [
                    [
                        'to'      => 'customer',
                        'label'   => __( 'Send notice new appointment to customer', 'bookster' ),
                        'send'    => true,
                        'subject' => __( 'Your booking has been received', 'bookster' ),
                        'content' => self::get_default_sent_content_customer(),
                    ],
                    [
                        'to'      => 'agent',
                        'label'   => __( 'Send notice new appointment to agent', 'bookster' ),
                        'send'    => true,
                        'subject' => __( 'New Booking', 'bookster' ),
                        'content' => self::get_default_sent_content_agent(),
                    ],
                ],
            ],

        ];
    }

    const DEFAULT_CUSTOMIZE_SETTINGS = [
        'content' => [
            'steps' => [
                'service'      => [
                    'title'       => 'Service Selection',
                    'description' => 'Please select a service for your appointment',
                ],
                'agent'        => [
                    'title'       => 'Agent',
                    'description' => 'Please select an agent for your appointment',
                ],
                'datetime'     => [
                    'title'       => 'Date & Time',
                    'description' => 'Please select a date and time for your appointment',
                ],
                'contact'      => [
                    'title'       => 'Contact',
                    'description' => 'Please enter your contact information',
                ],
                'checkout'     => [
                    'title'       => 'Checkout',
                    'description' => 'Please enter your payment information',
                ],
                'confirmation' => [
                    'title'       => 'Confimation',
                    'description' => 'Your appointment has been booked',
                ],
            ],
            'help'  => 'Need help? Call Us Now',
        ],
        'theme'   => [
            'primaryColor'   => '#000000',
            'secondaryColor' => '#000000',
            'warningColor'   => '#000000',
        ],
    ];
}
