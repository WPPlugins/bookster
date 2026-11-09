<?php
namespace Bookster\Features\Constants;

use Bookster\Features\Enums\AddonStatusEnum;

/**
 * Addon Data
 */
class AddonData {

    // `?ver=` gives each release new logo URLs: a CDN in front of a site caches these files for a year.
    const SUPPORTED_ADDONS = [
        [
            'slug'          => 'bookster-template',
            'eddItemId'     => 18649,
            'title'         => 'Booking Template',
            'tags'          => [ 'Booking' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-template.svg?ver=' . BOOKSTER_VERSION,
            'link'          => 'https://wpbookster.com/downloads/bookster-template/',
            'docsLink'      => 'https://docs.yaycommerce.com/bookster/addons/booking-template',
            'settingsPath'  => '/customize/template/templates',
        ],
        [
            'slug'          => 'bookster-discounts-fees',
            'title'         => 'Discounts, Coupons and Fees',
            'tags'          => [ 'Payment' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-discounts-fees.svg?ver=' . BOOKSTER_VERSION,
            'link'          => 'https://wpbookster.com/downloads/discounts-fees/',
            'docsLink'      => 'https://docs.yaycommerce.com/bookster/addons/discounts',
            'settingsPath'  => '/settings/discounts-fees',
        ],
        [
            'slug'          => 'bookster-extra-options',
            'title'         => 'Extra Options',
            'tags'          => [ 'Booking' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-extra-options.svg?ver=' . BOOKSTER_VERSION,
            'link'          => 'https://wpbookster.com/downloads/extra-options/',
            'docsLink'      => 'https://docs.yaycommerce.com/bookster/addons/extra-options',
            'settingsPath'  => '/services/extras',
        ],
        [
            'slug'          => 'bookster-stripe',
            'title'         => 'Payment Gateway Stripe',
            'tags'          => [ 'Payment' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => 15389,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-stripe.svg?ver=' . BOOKSTER_VERSION,
            'link'          => 'https://wpbookster.com/downloads/stripe-payments/',
            'docsLink'      => 'https://docs.yaycommerce.com/bookster/addons/stripe',
            'settingsPath'  => '/settings/payment',
        ],
        [
            'slug'          => 'bookster-paypal',
            'title'         => 'Payment Gateway PayPal',
            'tags'          => [ 'Payment' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-paypal.svg?ver=' . BOOKSTER_VERSION,
            'link'          => 'https://wpbookster.com/downloads/paypal-payments/',
            'docsLink'      => 'https://docs.yaycommerce.com/bookster/addons/paypal',
            'settingsPath'  => '/settings/payment',
        ],
        [
            'slug'          => 'bookster-process',
            'title'         => 'Booking Process',
            'tags'          => [ 'Booking' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => 17007,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-process.svg?ver=' . BOOKSTER_VERSION,
            'link'          => 'https://wpbookster.com/downloads/booking-process-enhancer/',
            'docsLink'      => 'https://docs.yaycommerce.com/bookster/addons/booking-process',
            'settingsPath'  => '/customize/template/templates',
        ],
        [
            'slug'          => 'bookster-taxation',
            'title'         => 'Tax',
            'tags'          => [ 'Payment' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-taxation.svg?ver=' . BOOKSTER_VERSION,
            'link'          => 'https://wpbookster.com/downloads/taxation/',
            'docsLink'      => 'https://docs.yaycommerce.com/bookster/addons/taxation',
            'settingsPath'  => '/settings/tax',
        ],
        [
            'slug'          => 'bookster-custom-fields',
            'title'         => 'Custom Fields',
            'tags'          => [ 'Booking' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => 16091,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-custom-fields.svg?ver=' . BOOKSTER_VERSION,
            'link'          => 'https://wpbookster.com/downloads/custom-fields/',
            'docsLink'      => 'https://docs.yaycommerce.com/bookster/addons/custom-fields',
            'settingsPath'  => '/settings/custom-fields',
        ],
        [
            'slug'          => 'bookster-location',
            'title'         => 'Location',
            'tags'          => [ 'Booking' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => 16113,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-location.svg?ver=' . BOOKSTER_VERSION,
            'link'          => 'https://wpbookster.com/downloads/multiple-locations/',
            'docsLink'      => 'https://docs.yaycommerce.com/bookster/addons/location',
            'settingsPath'  => '/locations',
        ],
        [
            'slug'          => 'bookster-reminder',
            'title'         => 'Reminder',
            'tags'          => [ 'Integration' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => 17208,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-reminder.svg?ver=' . BOOKSTER_VERSION,
            'link'          => 'https://wpbookster.com/downloads/reminder/',
            'docsLink'      => 'https://docs.yaycommerce.com/bookster/addons/reminder',
            'settingsPath'  => '/integrations/email/reminder',
        ],
        [
            'slug'          => 'bookster-group',
            'title'         => 'Group Booking',
            'tags'          => [ 'Booking' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => 17190,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-group.svg?ver=' . BOOKSTER_VERSION,
            'link'          => 'https://wpbookster.com/downloads/group-booking/',
            'docsLink'      => 'https://docs.yaycommerce.com/bookster/addons/group-booking',
            'settingsPath'  => '/services/list',
        ],
        [
            'slug'          => 'bookster-google',
            'title'         => 'Google Calendar and Meet',
            'tags'          => [ 'Integration' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => 17168,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-google.svg?ver=' . BOOKSTER_VERSION,
            'link'          => 'https://wpbookster.com/downloads/google-calendar-and-meet/',
            'docsLink'      => 'https://docs.yaycommerce.com/bookster/addons/google-calendar-and-meet',
            'settingsPath'  => '/integrations/google',
        ],
        [
            'slug'          => 'bookster-twilio',
            'title'         => 'SMS Notifications via Twilio',
            'tags'          => [ 'Integration' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => 17231,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-twilio.svg?ver=' . BOOKSTER_VERSION,
            'link'          => 'https://wpbookster.com/downloads/sms-with-twilio/',
            'docsLink'      => 'https://docs.yaycommerce.com/bookster/addons/twilio-sms',
            'settingsPath'  => '/integrations/twilio',
        ],
        [
            'slug'          => 'bookster-recurring',
            'title'         => 'Recurring Appointments',
            'tags'          => [ 'Booking' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => 20677,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-recurring.svg?ver=' . BOOKSTER_VERSION,
            'link'          => 'https://wpbookster.com/downloads/recurring-appointments/',
            'docsLink'      => 'https://docs.yaycommerce.com/bookster/orders-and-packages/repeat-booking',
            'settingsPath'  => '/services/list',
        ],
        [
            'slug'          => 'bookster-bundles',
            'title'         => 'Bundles',
            'tags'          => [ 'Booking' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => 20675,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-bundles.svg?ver=' . BOOKSTER_VERSION,
            'link'          => 'https://wpbookster.com/downloads/bundles/',
            'docsLink'      => 'https://docs.yaycommerce.com/bookster/orders-and-packages/bundles',
            'settingsPath'  => '/services/list',
        ],

    ];

    /**
     * Card descriptions, the only source: translated at runtime, which the constant above can't do.
     *
     * @return array<string, string> Description per add-on slug.
     */
    public static function descriptions(): array {
        return [
            'bookster-template'       => __( 'Choose a layout and style for each booking form step.', 'bookster' ),
            'bookster-discounts-fees' => __( 'Offer coupons, discounts and extra fees at checkout.', 'bookster' ),
            'bookster-extra-options'  => __( 'Let customers add extra products, equipment or upgrades to an appointment.', 'bookster' ),
            'bookster-stripe'         => __( 'Take card payments online with Stripe.', 'bookster' ),
            'bookster-paypal'         => __( 'Take payments online with PayPal.', 'bookster' ),
            'bookster-process'        => __( 'Reorder the booking steps and preselect services, agents or locations.', 'bookster' ),
            'bookster-taxation'       => __( 'Add tax rates to your prices and show the tax on every appointment.', 'bookster' ),
            'bookster-custom-fields'  => __( 'Ask customers extra questions on the booking form.', 'bookster' ),
            'bookster-location'       => __( 'Offer services at several locations, each with its own map.', 'bookster' ),
            'bookster-reminder'       => __( 'Send automatic reminder emails before each appointment.', 'bookster' ),
            'bookster-group'          => __( 'Let several people book the same time slot, for classes, workshops and events.', 'bookster' ),
            'bookster-google'         => __( 'Sync appointments with Google Calendar and add Google Meet links.', 'bookster' ),
            'bookster-twilio'         => __( 'Send appointment notifications by SMS with Twilio.', 'bookster' ),
            'bookster-recurring'      => __( 'Let customers book a repeating series or several days in a row as one booking.', 'bookster' ),
            'bookster-bundles'        => __( 'Sell several services as one menu item, booked in one visit at one price.', 'bookster' ),
        ];
    }
}
