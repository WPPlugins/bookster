<?php
namespace Bookster\Features\Notice\Data\Items;

use Bookster\Features\Notice\Data\DataItem;
use Bookster\Features\Notice\Data\Field;

/** @parity none */
class ServiceItem extends DataItem {

    public function id(): string {
        return 'service';
    }

    public function label(): string {
        return '%(service)s';
    }

    public function fields(): array {
        return [
            new Field( 'name', Field::TEXT, __( '%(service)s Name', 'bookster' ) ),
        ];
    }

    public function sample(): array {
        return [
            'name' => 'Deep Tissue Massage',
        ];
    }
}
