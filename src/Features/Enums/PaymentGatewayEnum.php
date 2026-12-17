<?php
namespace Bookster\Features\Enums;

/**
 * Bookster Payment Gateway Enum
 */
class PaymentGatewayEnum {

    const FREE   = 'payment-free';
    const LATER  = 'payment-later';
    const STRIPE = 'payment-stripe';
    const PAYPAL = 'payment-paypal';
    /** Recorded by staff, e.g. "Complete Payment" on an order. */
    const MANUAL = 'payment-manual';
    /** Package credit paying a booking: the money came in with the package sale, so revenue skips it. */
    const PACKAGE = 'payment-package';
}
