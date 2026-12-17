<?php
namespace Bookster\Features\Enums;

/** A money movement's kind; its amount's sign follows it: payment +, refund −, adjustment either. */
class TransactionTypeEnum {
    const PAYMENT    = 'payment';
    const REFUND     = 'refund';
    const ADJUSTMENT = 'adjustment';
}
