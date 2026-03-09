<?php
namespace Bookster\Features\Constants;

use Bookster\Features\Enums\AddonStatusEnum;
use Bookster\Features\License\LicenseHelper;

/**
 * Addon Data
 */
class AddonData {

    const SUPPORTED_ADDONS = [
        [
            'slug'          => 'bookster-template',
            'eddItemId'     => 18649,
            'title'         => 'Booking Template',
            'description'   => 'Customize each booking form step Layout, and Design.',
            'tags'          => [ 'Design', 'Customize' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-template.svg',
        ],
        [
            'slug'          => 'bookster-discounts-fees',
            'title'         => 'Discounts, Coupons and Fees',
            'description'   => 'Add Discounts, Coupons, Special Offers, Fees, Happy Hours, and more to your Customers.',
            'tags'          => [ 'Booking', 'Marketing' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-discounts-fees.svg',
        ],
        [
            'slug'          => 'bookster-extra-options',
            'title'         => 'Bookster Extra Options',
            'description'   => 'Offer Extra Products, Equipment, Variances to your Customers with Additional Fees.',
            'tags'          => [ 'Booking' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-extra-options.svg',
        ],
        [
            'slug'          => 'bookster-stripe',
            'title'         => 'Payment Gateway Stripe',
            'description'   => 'Accept Payment with Stripe Gateway.',
            'tags'          => [ 'Payment', 'Integration' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => LicenseHelper::IS_LOCAL ? 71 : 15389,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-stripe.svg',
        ],
        [
            'slug'          => 'bookster-paypal',
            'title'         => 'Payment Gateway Paypal',
            'description'   => 'Accept Payment with Paypal Gateway.',
            'tags'          => [ 'Payment', 'Integration' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-paypal.svg',
        ],
        [
            'slug'          => 'bookster-process',
            'title'         => 'Booking Process',
            'description'   => 'Change the Steps Order, Auto select specific Services, Agents, and Locations.',
            'tags'          => [ 'Booking' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => LicenseHelper::IS_LOCAL ? 75 : 17007,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-process.svg',
        ],
        [
            'slug'          => 'bookster-taxation',
            'title'         => 'Tax',
            'description'   => 'Calculate Tax Rates for Services and Appointments.',
            'tags'          => [ 'Booking' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-taxation.svg',
        ],
        [
            'slug'          => 'bookster-custom-fields',
            'title'         => 'Custom Fields',
            'description'   => 'Gather Additional Information from your Customers with Custom Fields.',
            'tags'          => [ 'Booking' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => 16091,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-custom-fields.svg',
        ],
        [
            'slug'          => 'bookster-location',
            'title'         => 'Location',
            'description'   => 'Offer Services at Multiple Locations with Maps Integration.',
            'tags'          => [ 'Booking' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => 16113,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-location.svg',
        ],
        [
            'slug'          => 'bookster-reminder',
            'title'         => 'Reminder',
            'description'   => 'Send Reminder Emails to your Customers for their Appointments.',
            'tags'          => [ 'Integration' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => 17208,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-reminder.svg',
        ],
        [
            'slug'          => 'bookster-group',
            'title'         => 'Group Booking',
            'description'   => 'Timeslot accepts multiple bookings. Useful for classes, workshops, and events.',
            'tags'          => [ 'Booking' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => 17190,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-group.svg',
        ],
        [
            'slug'          => 'bookster-google',
            'title'         => 'Google Calendar and Meet',
            'description'   => 'Sync Agent Bookings with Google Calendar and Meet.',
            'tags'          => [ 'Integration' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => 17168,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-google.svg',
        ],
        [
            'slug'          => 'bookster-twilio',
            'title'         => 'SMS Notifications via Twilio',
            'description'   => 'Support SMS Notifications with Twilio',
            'tags'          => [ 'Integration' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => 17231,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-twilio.svg',
        ],
        [
            'slug'          => 'bookster-features',
            'title'         => 'Advanced Features',
            'description'   => 'Enable recaptcha, brand logo, timezone selector, and more for your booking system.',
            'tags'          => [ 'Booking', 'Customize' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-quickstart.svg',
        ],

    ];
}
