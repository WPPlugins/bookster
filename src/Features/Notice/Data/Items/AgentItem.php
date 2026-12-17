<?php
namespace Bookster\Features\Notice\Data\Items;

use Bookster\Features\Notice\Data\DataItem;
use Bookster\Features\Notice\Data\Field;

/** @parity none */
class AgentItem extends DataItem {

    public function id(): string {
        return 'agent';
    }

    public function label(): string {
        return '%(agent)s';
    }

    public function fields(): array {
        return [
            new Field( 'name', Field::USER_TEXT, __( '%(agent)s Full Name', 'bookster' ) ),
            new Field( 'first_name', Field::USER_TEXT, __( '%(agent)s First Name', 'bookster' ) ),
            new Field( 'last_name', Field::USER_TEXT, __( '%(agent)s Last Name', 'bookster' ) ),
            new Field( 'email', Field::USER_TEXT, __( '%(agent)s Email', 'bookster' ) ),
            new Field( 'phone', Field::USER_TEXT, __( '%(agent)s Phone', 'bookster' ) ),
        ];
    }

    public function sample(): array {
        return [
            'name'       => 'Alison James',
            'first_name' => 'Alison',
            'last_name'  => 'James',
            'email'      => 'alison@example.com',
            'phone'      => '+1 555 0101',
        ];
    }
}
