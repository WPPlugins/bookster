<?php
namespace Bookster\Features\Utils;

/**
 * Demo Appt Status Logic
 */
class ApptStatus {
    /** @var float */
    private $total_amount;
    /** @var float */
    private $paid_amount;
    /** @var string */
    private $book_status;
    /** @var string */
    private $payment_status;

    const BOOK_PENDING  = 'pending';
    const BOOK_APPROVED = 'approved';
    const BOOK_CANCELED = 'canceled';

    const PAYMENT_INCOMPLETE = 'incomplete';
    const PAYMENT_PAID       = 'paid';
    const PAYMENT_REFUNDED   = 'refunded';
    const PAYMENT_VOIDED     = 'voided';

    public function __construct( $total_amount = 99.99, $paid_amount = 0.00, $book_status = self::BOOK_PENDING, $payment_status = self::PAYMENT_INCOMPLETE ) {
        $this->total_amount   = $total_amount;
        $this->paid_amount    = $paid_amount;
        $this->book_status    = $book_status;
        $this->payment_status = $payment_status;
    }

    public static function demo_status() {
        $paylater = new self( 99.99, 0.00, self::BOOK_PENDING, self::PAYMENT_INCOMPLETE );
        $paid     = new self( 99.99, 99.99, self::BOOK_APPROVED, self::PAYMENT_PAID );
        $deposit  = new self( 99.99, 50.00, self::BOOK_APPROVED, self::PAYMENT_INCOMPLETE );

        $voided   = new self( 99.99, 0.00, self::BOOK_PENDING, self::PAYMENT_VOIDED );
        $refunded = new self( 99.99, 0.00, self::BOOK_CANCELED, self::PAYMENT_REFUNDED );

        return [ $paylater, $paid, $deposit, $voided, $refunded ];
    }

    public function action_pay_success( $amount ) {
        if ( $amount === $this->get_balance() ) {
            $this->payment_status = self::PAYMENT_PAID;
            $this->paid_amount    = $this->total_amount;
        } else {
            $this->payment_status = self::PAYMENT_INCOMPLETE;
            $this->paid_amount    = $this->paid_amount + $amount;
        }
    }

    public function action_void() {
        if ( 0 !== $this->paid_amount ) {
            return;
        }
        $this->payment_status = self::PAYMENT_VOIDED;
    }

    public function action_refund() {
        if ( 0 === $this->paid_amount ) {
            $this->payment_status = self::PAYMENT_VOIDED;
            return;
        }
        // require refund success
        $this->paid_amount    = 0.00;
        $this->payment_status = self::PAYMENT_REFUNDED;
    }

    public function action_approve() {
        if ( ! $this->need_approve() ) {
            return;
        }
        $this->book_status = self::BOOK_APPROVED;
    }

    public function action_cancel() {
        if ( ! $this->need_approve() ) {
            return;
        }
        $this->book_status = self::BOOK_CANCELED;
    }

    public function get_balance() {
        return $this->total_amount - $this->paid_amount;
    }

    public function is_in_future() {
        return true;
    }

    public function need_approve() {
        return self::BOOK_PENDING === $this->book_status;
    }

    public function is_payment_incomplete() {
        return self::PAYMENT_INCOMPLETE === $this->payment_status;
    }

    public function is_open() {
        return $this->need_approve() || $this->is_payment_incomplete() || $this->is_in_future();
    }

    public function is_closed() {
        return ! $this->is_open();
    }

    public function to_array() {
        return [
            'total_amount'   => $this->total_amount,
            'paid_amount'    => $this->paid_amount,
            'book_status'    => $this->book_status,
            'payment_status' => $this->payment_status,
        ];
    }
}
