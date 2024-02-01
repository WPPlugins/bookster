<?php
namespace Bookster\Features\Constants;

use Bookster\Features\Enums\AddonStatusEnum;

/**
 * Addon Data
 */
class AddonData {

    const SUPPORTED_ADDONS = [
        [
            'id'          => 'bookster-extras',
            'name'        => 'Service Extra Options',
            'description' => 'Offer Extra Products, Equipment, Variances to your Customers with Additional Fees',
            'cover'       => BOOKSTER_PLUGIN_URL . 'assets/images/addons-cover/addon.jpg',
            'status'      => AddonStatusEnum::COMMING_SOON,
        ],
        [
            'id'          => 'bookster-coupons',
            'name'        => 'Coupons',
            'description' => 'Offer Coupons to your Customers with Discounts and Special Offers',
            'cover'       => BOOKSTER_PLUGIN_URL . 'assets/images/addons-cover/coupon.jpg',
            'status'      => AddonStatusEnum::COMMING_SOON,
        ],
        [
            'id'          => 'bookster-taxation',
            'name'        => 'Taxation',
            'description' => 'Calculate Tax Rates for Services and Appointments',
            'cover'       => BOOKSTER_PLUGIN_URL . 'assets/images/addons-cover/pricing.jpg',
            'status'      => AddonStatusEnum::NOT_INSTALLED,
        ],
        [
            'id'          => 'bookster-discount-and-fees',
            'name'        => 'Discount & Fees',
            'description' => 'Add and Edit Discounts and Fees for Services and Appointments',
            'cover'       => BOOKSTER_PLUGIN_URL . 'assets/images/addons-cover/pricing.jpg',
            'status'      => AddonStatusEnum::COMMING_SOON,
        ],
        [
            'id'          => 'bookster-group-booking',
            'name'        => 'Group Booking',
            'description' => 'Timeslot accepts multiple bookings. Useful for classes, workshops, and events.',
            'cover'       => BOOKSTER_PLUGIN_URL . 'assets/images/addons-cover/addon.jpg',
            'status'      => AddonStatusEnum::COMMING_SOON,
        ],

        [
            'id'          => 'bookster-themes',
            'name'        => 'Themes',
            'description' => 'Customize the Look and Feel of your Booking Page',
            'cover'       => BOOKSTER_PLUGIN_URL . 'assets/images/addons-cover/design.jpg',
            'status'      => AddonStatusEnum::COMMING_SOON,
        ],
        [
            'id'          => 'bookster-design-toolkit',
            'name'        => 'Design Toolkit',
            'description' => 'Various Patterns, Widgets, and Elements to Design your Booking Page',
            'cover'       => BOOKSTER_PLUGIN_URL . 'assets/images/addons-cover/design.jpg',
            'status'      => AddonStatusEnum::COMMING_SOON,
        ],

        [
            'id'          => 'bookster-payment-stripe',
            'name'        => 'Payment Gateway Stripe',
            'description' => 'Accept Payment with Stripe Gateway',
            'cover'       => BOOKSTER_PLUGIN_URL . 'assets/images/addons-cover/payment.jpg',
            'status'      => AddonStatusEnum::NOT_INSTALLED,
        ],
        [
            'id'          => 'bookster-payment-paypal',
            'name'        => 'Payment Gateway Paypal',
            'description' => 'Accept Payment with Paypal Gateway',
            'cover'       => BOOKSTER_PLUGIN_URL . 'assets/images/addons-cover/payment.jpg',
            'status'      => AddonStatusEnum::COMMING_SOON,
        ],
        [
            'id'          => 'bookster-notice-sms-twilio',
            'name'        => 'SMS Notifications via Twilio',
            'description' => 'Support SMS Notifications with Twilio',
            'cover'       => BOOKSTER_PLUGIN_URL . 'assets/images/addons-cover/notification.jpg',
            'status'      => AddonStatusEnum::COMMING_SOON,
        ],
        // Google Calendar
        // Webhooks
    ];
}
