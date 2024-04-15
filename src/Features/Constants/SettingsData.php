<?php
namespace Bookster\Features\Constants;

use Bookster\Features\Enums\BookStatusEnum;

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
            'working' => false,
            'periods' => [],
        ],
        3 => [
            'working' => false,
            'periods' => [],
        ],
        4 => [
            'working' => false,
            'periods' => [],
        ],
        5 => [
            'working' => false,
            'periods' => [],
        ],
        6 => [
            'working' => false,
            'periods' => [],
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

    const DEFAULT_NOTICE_SETTINGS = [
        'sent_notice_to_customer'  => true,
        'sent_content_to_customer' => '',
        'sent_notice_to_agent'     => true,
        'sent_content_to_agent'    => '',
        'enable_email'             => false,
    ];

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
