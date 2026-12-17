<?php
namespace Bookster\Features\Notice\Data\Items;

use Bookster\Features\Notice\Data\DataItem;
use Bookster\Features\Notice\Data\Field;

/** @parity none */
class CustomerItem extends DataItem {

    public function id(): string {
        return 'customer';
    }

    public function label(): string {
        return '%(customer)s';
    }

    public function fields(): array {
        return [
            new Field( 'name', Field::USER_TEXT, __( '%(customer)s Full Name', 'bookster' ) ),
            new Field( 'first_name', Field::USER_TEXT, __( '%(customer)s First Name', 'bookster' ) ),
            new Field( 'last_name', Field::USER_TEXT, __( '%(customer)s Last Name', 'bookster' ) ),
            new Field( 'email', Field::USER_TEXT, __( '%(customer)s Email', 'bookster' ) ),
            new Field( 'phone', Field::USER_TEXT, __( '%(customer)s Phone', 'bookster' ) ),
        ];
    }

    public function sample(): array {
        return [
            'name'       => 'Emma Wilson',
            'first_name' => 'Emma',
            'last_name'  => 'Wilson',
            'email'      => 'emma.wilson@example.com',
            'phone'      => '+1 555 0134',
        ];
    }
}
