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
            'settingsPath'  => '/settings/discounts',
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
            'settingsPath'  => '/addons/bookster-stripe/settings',
        ],
        [
            'slug'          => 'bookster-paypal',
            'title'         => 'Payment Gateway PayPal',
            'tags'          => [ 'Payment' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-paypal.svg?ver=' . BOOKSTER_VERSION,
            'link'          => 'https://wpbookster.com/downloads/paypal-payments/',
            'docsLink'      => 'https://docs.yaycommerce.com/bookster/addons/paypal',
            'settingsPath'  => '/addons/bookster-paypal/settings',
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
            'settingsPath'  => '/notifications/reminders',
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
            'settingsPath'  => '/addons/bookster-google/settings',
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
            'settingsPath'  => '/addons/bookster-twilio/settings',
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
        [
            'slug'          => 'bookster-packages',
            'title'         => 'Packages',
            'tags'          => [ 'Booking' ],
            'releaseStatus' => AddonStatusEnum::RELEASED,
            'eddItemId'     => 21468,
            'logo'          => BOOKSTER_PLUGIN_URL . 'assets/images/logos/addons/bookster-packages.svg?ver=' . BOOKSTER_VERSION,
            'link'          => 'https://wpbookster.com/downloads/packages/',
            'docsLink'      => 'https://docs.yaycommerce.com/bookster/orders-and-packages/packages',
            'settingsPath'  => '/services/packages',
        ],

    ];

    /**
     * Where each add-on sits on the Add-ons page and how an owner turns it on or off.
     * `switch`: one master switch the add-on reports as `enabled`; `per_item`: each record has its own;
     * `per_service`: set in each service's form; `none`: nothing to turn off, its page is the control.
     */
    const DIRECTORY = [
        'bookster-template'       => [
            'category' => 'feature',
            'control'  => 'none',
        ],
        'bookster-discounts-fees' => [
            'category' => 'feature',
            'control'  => 'per_item',
        ],
        'bookster-extra-options'  => [
            'category' => 'feature',
            'control'  => 'switch',
        ],
        'bookster-stripe'         => [
            'category' => 'integration',
            'control'  => 'switch',
        ],
        'bookster-paypal'         => [
            'category' => 'integration',
            'control'  => 'switch',
        ],
        'bookster-process'        => [
            'category' => 'feature',
            'control'  => 'switch',
        ],
        'bookster-taxation'       => [
            'category' => 'feature',
            'control'  => 'per_item',
        ],
        'bookster-custom-fields'  => [
            'category' => 'feature',
            'control'  => 'per_item',
        ],
        'bookster-location'       => [
            'category' => 'feature',
            'control'  => 'per_item',
        ],
        'bookster-reminder'       => [
            'category' => 'feature',
            'control'  => 'per_item',
        ],
        'bookster-group'          => [
            'category' => 'feature',
            'control'  => 'per_service',
        ],
        'bookster-google'         => [
            'category' => 'integration',
            'control'  => 'switch',
        ],
        'bookster-twilio'         => [
            'category' => 'integration',
            'control'  => 'switch',
        ],
        'bookster-recurring'      => [
            'category' => 'feature',
            'control'  => 'per_service',
        ],
        'bookster-bundles'        => [
            'category' => 'feature',
            'control'  => 'per_item',
        ],
        'bookster-packages'       => [
            'category' => 'feature',
            'control'  => 'per_item',
        ],
    ];

    /**
     * The Bookster Pro card: first on the Addons page, under each of its tags.
     */
    const PRO = [
        'slug'     => 'bookster-pro',
        'title'    => 'Bookster Pro',
        'tags'     => [ 'Booking', 'Payment', 'Integration' ],
        'link'     => 'https://wpbookster.com/downloads/bookster-core-pro/',
        'docsLink' => 'https://docs.yaycommerce.com/bookster/',
    ];

    /**
     * Each addon page's text: a welcome line, the highlights (three per addon, four for Pro) and the places it
     * shows up. A `path` is an admin route; null names a place with no admin page, such as the booking form.
     * Highlights and places link only once the addon runs.
     *
     * @return array<string, array{about: string, highlights: array<int, array{icon: string, title: string, text: string, path: ?string}>, places: array<int, array{label: string, description: string, path: ?string}>}>
     */
    public static function pages(): array {
        $booking_form = static fn( string $description ) => [
            'label'       => __( 'Booking form', 'bookster' ),
            'description' => $description,
            'path'        => null,
        ];
        $highlight    = static fn( string $icon, string $title, string $text, ?string $path = null ) => [
            'icon'  => $icon,
            'title' => $title,
            'text'  => $text,
            'path'  => $path,
        ];
        $place        = static fn( string $label, string $description, ?string $path ) => [
            'label'       => $label,
            'description' => $description,
            'path'        => $path,
        ];

        return [
            'bookster-pro'            => [
                'about'      => __( 'Welcome to Bookster Pro. Here is what you can do now: shape your services, grow your team and make every page feel like your brand.', 'bookster' ),
                'highlights' => [
                    $highlight( 'clock', __( 'Services that fit your business', 'bookster' ), __( 'Offer several durations, full-day bookings and deposits.', 'bookster' ), '/services/list' ),
                    $highlight( 'users', __( 'Grow with a team', 'bookster' ), __( 'Add more agents and sort your services into categories.', 'bookster' ), '/agents' ),
                    $highlight( 'pen', __( 'Your brand on every page', 'bookster' ), __( 'Add your logo and colors, and use Pro blocks on your site.', 'bookster' ), '/settings/branding' ),
                    $highlight( 'lock', __( 'Safer bookings', 'bookster' ), __( 'Set a booking policy, block spam and let people sign in with social accounts.', 'bookster' ), '/settings/security' ),
                ],
                'places'     => [],
            ],
            'bookster-template'       => [
                'about'      => __( 'Make the booking form look like your business, step by step, without touching code.', 'bookster' ),
                'highlights' => [
                    $highlight( 'pen', __( 'Ready-made looks', 'bookster' ), __( 'Pick a template, then adjust its colors and fonts.', 'bookster' ), '/customize/template/templates' ),
                    $highlight( 'check', __( 'Each step its own layout', 'bookster' ), __( 'Choose how services, agents and times are shown.', 'bookster' ), '/customize/template/templates' ),
                    $highlight( 'mobile', __( 'Good on any screen', 'bookster' ), __( 'Every template fits phones as well as desktops.', 'bookster' ) ),
                ],
                'places'     => [
                    $place( __( 'Templates', 'bookster' ), __( 'Choose a template and style each step of the form.', 'bookster' ), '/customize/template/templates' ),
                    $booking_form( __( 'Customers book in the look you picked.', 'bookster' ) ),
                ],
            ],
            'bookster-discounts-fees' => [
                'about'      => __( 'Bring customers back with a coupon, and cover your costs with a fee, right in the booking form.', 'bookster' ),
                'highlights' => [
                    $highlight( 'receipt', __( 'Coupons that bring them back', 'bookster' ), __( 'Give a code for a price off or a percentage.', 'bookster' ), '/settings/discounts' ),
                    $highlight( 'wallet', __( 'Fees added for you', 'bookster' ), __( 'Add a booking or service fee to the total.', 'bookster' ), '/settings/discounts' ),
                    $highlight( 'check', __( 'Each one its own switch', 'bookster' ), __( 'Turn a discount, coupon or fee on or off at any time.', 'bookster' ), '/settings/discounts' ),
                ],
                'places'     => [
                    $place( __( 'Discounts', 'bookster' ), __( 'Create discounts, coupons and fees, and set when they apply.', 'bookster' ), '/settings/discounts' ),
                    $booking_form( __( 'Customers enter a coupon and see the new total.', 'bookster' ) ),
                ],
            ],
            'bookster-extra-options'  => [
                'about'      => __( 'Earn more from every booking by offering extras like a longer massage or a product to take home.', 'bookster' ),
                'highlights' => [
                    $highlight( 'wallet', __( 'Bigger bookings', 'bookster' ), __( 'Customers add paid options while they book.', 'bookster' ), '/services/extras' ),
                    $highlight( 'clock', __( 'Time is counted for you', 'bookster' ), __( 'An option can add minutes to the appointment.', 'bookster' ) ),
                    $highlight( 'pen', __( 'Your menu, your prices', 'bookster' ), __( 'Set the options and the price for each service.', 'bookster' ), '/services/list' ),
                ],
                'places'     => [
                    $place( __( 'Extras', 'bookster' ), __( 'Add the extras you offer and set their prices.', 'bookster' ), '/services/extras' ),
                    $place( __( 'Service form', 'bookster' ), __( 'Pick which extras each service offers.', 'bookster' ), '/services/list' ),
                ],
            ],
            'bookster-stripe'         => [
                'about'      => __( 'Let customers pay by card while they book, and get your money straight into your Stripe account.', 'bookster' ),
                'highlights' => [
                    $highlight( 'wallet', __( 'Paid before they arrive', 'bookster' ), __( 'Customers pay by card when they book, so fewer people skip.', 'bookster' ), '/settings/payment' ),
                    $highlight( 'receipt', __( 'Money in your account', 'bookster' ), __( 'Payments go straight to your own Stripe account.', 'bookster' ), '/settings/payment' ),
                    $highlight( 'lock', __( 'Safe card payments', 'bookster' ), __( 'Card details stay with Stripe, never on your site.', 'bookster' ) ),
                ],
                'places'     => [
                    $place( __( 'Payment methods', 'bookster' ), __( 'Turn card payments on or off.', 'bookster' ), '/settings/payment' ),
                    $booking_form( __( 'Customers pay by card right after they book.', 'bookster' ) ),
                ],
            ],
            'bookster-paypal'         => [
                'about'      => __( 'Give customers the payment method they already trust, right inside your booking form.', 'bookster' ),
                'highlights' => [
                    $highlight( 'wallet', __( 'A payment people trust', 'bookster' ), __( 'Customers pay with their PayPal balance or card.', 'bookster' ), '/settings/payment' ),
                    $highlight( 'check', __( 'Quick checkout', 'bookster' ), __( 'No forms to fill in, so more bookings get finished.', 'bookster' ) ),
                    $highlight( 'receipt', __( 'Paid and recorded', 'bookster' ), __( 'Every payment shows up next to its booking.', 'bookster' ), '/appointments' ),
                ],
                'places'     => [
                    $place( __( 'Payment methods', 'bookster' ), __( 'Turn PayPal on or off.', 'bookster' ), '/settings/payment' ),
                    $booking_form( __( 'Customers pay with PayPal right after they book.', 'bookster' ) ),
                ],
            ],
            'bookster-process'        => [
                'about'      => __( 'Fewer clicks to a booking: skip choices that have one answer and put steps in your order.', 'bookster' ),
                'highlights' => [
                    $highlight( 'check', __( 'Auto-select', 'bookster' ), __( 'A step with one choice picks it and moves on.', 'bookster' ), '/customize/steps/step-booking' ),
                    $highlight( 'repeat', __( 'Your step order', 'bookster' ), __( 'Ask for the agent before the service, or the date first.', 'bookster' ), '/customize/steps/step-booking' ),
                    $highlight( 'users', __( 'Any agent', 'bookster' ), __( 'Customers can let Bookster pick a random free agent.', 'bookster' ), '/customize/steps/step-booking' ),
                ],
                'places'     => [
                    $place( __( 'Customize', 'bookster' ), __( 'Set auto-select, step order and random agent for the form.', 'bookster' ), '/customize/steps/step-booking' ),
                    $place( __( 'Booking form block', 'bookster' ), __( 'Preselect a service, agent or location in the block settings.', 'bookster' ), null ),
                ],
            ],
            'bookster-taxation'       => [
                'about'      => __( 'Add the right tax to every booking, so the price customers see is the price they pay.', 'bookster' ),
                'highlights' => [
                    $highlight( 'receipt', __( 'Tax added for you', 'bookster' ), __( 'Set your rate once and it applies to every booking.', 'bookster' ), '/settings/tax' ),
                    $highlight( 'check', __( 'No surprises at checkout', 'bookster' ), __( 'Customers see the total with tax before they pay.', 'bookster' ) ),
                    $highlight( 'pen', __( 'Different rates', 'bookster' ), __( 'Use a different rate for each service when you need to.', 'bookster' ), '/settings/tax' ),
                ],
                'places'     => [
                    $place( __( 'Tax', 'bookster' ), __( 'Set your tax rates and how prices are shown to customers.', 'bookster' ), '/settings/tax' ),
                    $booking_form( __( 'Customers see the tax in the total before they pay.', 'bookster' ) ),
                ],
            ],
            'bookster-custom-fields'  => [
                'about'      => __( 'Know your customer before they arrive by asking the questions that matter to your work.', 'bookster' ),
                'highlights' => [
                    $highlight( 'pen', __( 'Ask what you need', 'bookster' ), __( 'Add questions to the booking form: text, choices, dates and more.', 'bookster' ), '/settings/custom-fields' ),
                    $highlight( 'check', __( 'Come prepared', 'bookster' ), __( 'Answers appear on the booking, ready before the visit.', 'bookster' ), '/appointments' ),
                    $highlight( 'users', __( 'Per service', 'bookster' ), __( 'Show different questions for different services.', 'bookster' ), '/settings/custom-fields' ),
                ],
                'places'     => [
                    $place( __( 'Custom fields', 'bookster' ), __( 'Add your questions and choose where each one shows.', 'bookster' ), '/settings/custom-fields' ),
                    $booking_form( __( 'Customers answer your questions while they book.', 'bookster' ) ),
                ],
            ],
            'bookster-location'       => [
                'about'      => __( 'Run more than one place without a second website or a second calendar.', 'bookster' ),
                'highlights' => [
                    $highlight( 'pin', __( 'Every place in one calendar', 'bookster' ), __( 'See bookings from all your places side by side.', 'bookster' ), '/appointments' ),
                    $highlight( 'users', __( 'Services at the right place', 'bookster' ), __( 'Choose which locations offer each service.', 'bookster' ), '/services/list' ),
                    $highlight( 'check', __( 'Customers choose', 'bookster' ), __( 'They pick the place that suits them when they book.', 'bookster' ) ),
                ],
                'places'     => [
                    $place( __( 'Locations', 'bookster' ), __( 'Add your places, each with its address and map.', 'bookster' ), '/locations' ),
                    $place( __( 'Service form', 'bookster' ), __( 'Pick the locations where each service is offered.', 'bookster' ), '/services/list' ),
                ],
            ],
            'bookster-reminder'       => [
                'about'      => __( 'Keep your calendar full: gentle reminders bring customers back on time, with no work from you.', 'bookster' ),
                'highlights' => [
                    $highlight( 'bell', __( 'Fewer no-shows', 'bookster' ), __( 'Customers get a nudge before their appointment.', 'bookster' ), '/notifications/reminders' ),
                    $highlight( 'pen', __( 'Your words, your timing', 'bookster' ), __( 'Write the message and choose when it goes out.', 'bookster' ), '/notifications/reminders' ),
                    $highlight( 'mail', __( 'Email and SMS', 'bookster' ), __( 'Reach people by email, or by text with the Twilio addon.', 'bookster' ) ),
                ],
                'places'     => [
                    $place( __( 'Reminders', 'bookster' ), __( 'Choose when reminders go out and what they say.', 'bookster' ), '/notifications/reminders' ),
                ],
            ],
            'bookster-group'          => [
                'about'      => __( 'Fill every slot: let several people book the same time for classes, tours and workshops.', 'bookster' ),
                'highlights' => [
                    $highlight( 'users', __( 'Fuller sessions', 'bookster' ), __( 'Set how many people can join each time slot.', 'bookster' ), '/services/list' ),
                    $highlight( 'check', __( 'Friends book together', 'bookster' ), __( 'A customer can bring guests in one booking.', 'bookster' ) ),
                    $highlight( 'clock', __( 'No overbooking', 'bookster' ), __( 'Bookster closes the slot when it is full.', 'bookster' ) ),
                ],
                'places'     => [
                    $place( __( 'Service form', 'bookster' ), __( 'Set how many people can book the same time slot.', 'bookster' ), '/services/list' ),
                    $booking_form( __( 'Customers choose how many people are coming.', 'bookster' ) ),
                ],
            ],
            'bookster-google'         => [
                'about'      => __( 'Your bookings and your own calendar, always in step.', 'bookster' ),
                'highlights' => [
                    $highlight( 'calendar', __( 'Never double-booked', 'bookster' ), __( 'Busy times in Google block your slots, and new bookings appear in Google.', 'bookster' ), '/addons/bookster-google/settings' ),
                    $highlight( 'users', __( 'Each agent their own calendar', 'bookster' ), __( 'Every agent connects their own Google account.', 'bookster' ), '/agents' ),
                    $highlight( 'mobile', __( 'Meet links for online visits', 'bookster' ), __( 'Each online appointment gets its own Google Meet link.', 'bookster' ) ),
                ],
                'places'     => [
                    $place( __( 'Google settings', 'bookster' ), __( 'Connect your Google app, sync options and Meet links.', 'bookster' ), '/addons/bookster-google/settings' ),
                    $place( __( 'Agent profile', 'bookster' ), __( 'Each agent connects their own Google Calendar.', 'bookster' ), '/agents' ),
                ],
            ],
            'bookster-twilio'         => [
                'about'      => __( 'Reach people where they look first: a text message lands in seconds and gets read.', 'bookster' ),
                'highlights' => [
                    $highlight( 'sms', __( 'Texts that get read', 'bookster' ), __( 'Send booking updates and reminders by SMS.', 'bookster' ), '/notifications/messages' ),
                    $highlight( 'users', __( 'Customers and agents', 'bookster' ), __( 'Agents get a text for every new booking too.', 'bookster' ) ),
                    $highlight( 'pen', __( 'Your own wording', 'bookster' ), __( 'Edit each message to sound like you.', 'bookster' ), '/notifications/messages' ),
                ],
                'places'     => [
                    $place( __( 'Twilio settings', 'bookster' ), __( 'Connect your Twilio account and send a test SMS.', 'bookster' ), '/addons/bookster-twilio/settings' ),
                    $place( __( 'Messages', 'bookster' ), __( 'Write the text messages your customers receive.', 'bookster' ), '/notifications/messages' ),
                ],
            ],
            'bookster-recurring'      => [
                'about'      => __( 'Regulars book once and keep coming back, with no need to rebook every visit.', 'bookster' ),
                'highlights' => [
                    $highlight( 'repeat', __( 'Book once, repeat', 'bookster' ), __( 'Weekly or monthly visits are created in one go.', 'bookster' ), '/services/list' ),
                    $highlight( 'calendar', __( 'Several days as one stay', 'bookster' ), __( 'Customers book a run of days in a row as one booking.', 'bookster' ), '/services/list' ),
                    $highlight( 'check', __( 'A steady calendar', 'bookster' ), __( 'Regular customers fill your calendar ahead of time.', 'bookster' ), '/appointments' ),
                ],
                'places'     => [
                    $place( __( 'Service form', 'bookster' ), __( 'Turn on Repeat booking or Stays for a service.', 'bookster' ), '/services/list' ),
                    $booking_form( __( 'Customers pick how often and how many times.', 'bookster' ) ),
                ],
            ],
            'bookster-bundles'        => [
                'about'      => __( 'Sell a full visit as one item: several services, one booking, one price.', 'bookster' ),
                'highlights' => [
                    $highlight( 'check', __( 'One click, one visit', 'bookster' ), __( 'Customers book every service in the bundle together.', 'bookster' ), '/services/list' ),
                    $highlight( 'wallet', __( 'Your bundle price', 'bookster' ), __( 'Set one price for the whole bundle.', 'bookster' ), '/services/list' ),
                    $highlight( 'clock', __( 'Back to back', 'bookster' ), __( 'The services are booked one after another.', 'bookster' ) ),
                ],
                'places'     => [
                    $place( __( 'Services', 'bookster' ), __( 'Group services you already have into a bundle.', 'bookster' ), '/services/list' ),
                    $booking_form( __( 'Customers book the bundle like any service.', 'bookster' ) ),
                ],
            ],
            'bookster-packages'       => [
                'about'      => __( 'Sell a pack of visits up front and let customers use them as they go.', 'bookster' ),
                'highlights' => [
                    $highlight( 'wallet', __( 'Paid up front', 'bookster' ), __( 'Sell several appointments at one price.', 'bookster' ), '/services/packages' ),
                    $highlight( 'receipt', __( 'Track what is left', 'bookster' ), __( 'See how many visits each customer has left.', 'bookster' ), '/customers' ),
                    $highlight( 'repeat', __( 'They come back', 'bookster' ), __( 'A paid pack brings customers back to use it.', 'bookster' ) ),
                ],
                'places'     => [
                    $place( __( 'Packages', 'bookster' ), __( 'Create packages and set what each one holds.', 'bookster' ), '/services/packages' ),
                    $place( __( 'Customer profile', 'bookster' ), __( "Sell a package from the customer's Packages tab.", 'bookster' ), '/customers' ),
                ],
            ],
        ];
    }

    /**
     * What Bookster Pro adds, grouped by where it shows: the Pro page's "All Pro features".
     *
     * @return array<int, array{group: string, items: array<int, array{label: string, path: ?string}>}>
     */
    public static function pro_adds(): array {
        $item = static fn( string $label, ?string $path ) => [
            'label' => $label,
            'path'  => $path,
        ];

        return [
            [
                'group' => __( 'Services', 'bookster' ),
                'items' => [
                    $item( __( 'Multiple durations', 'bookster' ), '/services/list' ),
                    $item( __( 'Full day', 'bookster' ), '/services/list' ),
                    $item( __( 'Deposits', 'bookster' ), '/settings/payment' ),
                    $item( __( 'Categories', 'bookster' ), '/services/list' ),
                ],
            ],
            [
                'group' => __( 'Team', 'bookster' ),
                'items' => [ $item( __( 'Multiple agents', 'bookster' ), '/agents' ) ],
            ],
            [
                'group' => __( 'Website', 'bookster' ),
                'items' => [ $item( __( 'Pro blocks', 'bookster' ), null ) ],
            ],
            [
                'group' => __( 'Settings', 'bookster' ),
                'items' => [
                    $item( __( 'Booking policy', 'bookster' ), '/settings/booking' ),
                    $item( __( 'QR code', 'bookster' ), '/settings/tools' ),
                    $item( __( 'reCAPTCHA', 'bookster' ), '/settings/security' ),
                    $item( __( 'Social login', 'bookster' ), '/settings/security' ),
                    $item( __( 'Branding', 'bookster' ), '/settings/branding' ),
                    $item( __( 'API tokens', 'bookster' ), '/settings/developers' ),
                    $item( __( 'Webhooks', 'bookster' ), '/settings/developers' ),
                ],
            ],
        ];
    }

    /**
     * Hints shown where a Pro or addon feature would be used, while it isn't running. `slug` is the addon page a hint
     * opens (`bookster-pro` for Pro features); the plan comes from that product, never from here. `kind` is how the
     * place shows it: `badge` on a locked option, `line` under a limited field, `summary` in the place's one line for
     * features with no field, `empty` as a whole tab's empty state. Texts keep `%(customers)s`-style label
     * placeholders, filled with the site's own labels in the browser.
     *
     * @return array<string, array{slug: string, place: string, kind: string, text: string, short?: string, title?: string}>
     */
    public static function hints(): array {
        return [
            'full_day'           => [
                'slug'  => self::PRO['slug'],
                'place' => 'service_form',
                'kind'  => 'badge',
                'text'  => __( '%(customers)s pick a date and the %(agent)s is held for the whole day.', 'bookster' ),
            ],
            'durations'          => [
                'slug'  => self::PRO['slug'],
                'place' => 'service_form',
                'kind'  => 'line',
                'text'  => __( 'Need several lengths and prices?', 'bookster' ),
            ],
            'agents_per_service' => [
                'slug'  => self::PRO['slug'],
                'place' => 'service_form',
                'kind'  => 'summary',
                'text'  => __( 'Choose which %(agents)s offer this %(service)s.', 'bookster' ),
                'short' => __( 'a choice of %(agents)s', 'bookster' ),
            ],
            'groups'             => [
                'slug'  => 'bookster-group',
                'place' => 'service_form',
                'kind'  => 'summary',
                'text'  => __( 'Let groups book one time slot.', 'bookster' ),
                'short' => __( 'group slots', 'bookster' ),
            ],
            'extras'             => [
                'slug'  => 'bookster-extra-options',
                'place' => 'service_form',
                'kind'  => 'summary',
                'text'  => __( 'Add extras %(customers)s can pick.', 'bookster' ),
                'short' => __( 'extras', 'bookster' ),
            ],
            'reminders'          => [
                'slug'  => 'bookster-reminder',
                'place' => 'reminders',
                'kind'  => 'empty',
                'title' => __( 'Send reminders before each appointment', 'bookster' ),
                'text'  => __( 'Email or text %(customers)s a set time before they come, so fewer miss it.', 'bookster' ),
            ],
        ];
    }

    /**
     * Card descriptions, the only source: translated at runtime, which the constant above can't do.
     *
     * @return array<string, string> Description per add-on slug.
     */
    public static function descriptions(): array {
        return [
            'bookster-pro'            => __( 'Several durations, deposits, more agents, Pro blocks and more.', 'bookster' ),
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
            'bookster-packages'       => __( 'Sell packs of appointments at the desk and track what each customer has left.', 'bookster' ),
        ];
    }
}
