<?php
namespace Bookster\Features\Notice\Data;

/**
 * A kind of record a trigger carries — a booking, an order, a customer — as typed fields and relations
 * to other items. Values travel as plain arrays: `[ field => value, relation => item values ]`, a list
 * relation as a list of those. An HTML field's value is `[ 'text' => …, 'html' => … ]`.
 *
 * @parity none — the admin reads the exported registry.
 */
abstract class DataItem {

    /** The item's id and the first segment of its paths, e.g. `booking`. */
    abstract public function id(): string;

    abstract public function label(): string;

    /** @return Field[] */
    abstract public function fields(): array;

    /**
     * Relations to other items. A `many` relation is a list; per-item paths through it read its first item.
     *
     * @return array<string, array{item: string, many: bool}>
     */
    public function relations(): array {
        return [];
    }

    /**
     * Values for previews and send tests: a filled record whose relations hold their own samples.
     *
     * @return array
     */
    abstract public function sample(): array;

    /** @param string $name */
    public function field( string $name ): ?Field {
        foreach ( $this->fields() as $field ) {
            if ( $field->name === $name ) {
                return $field;
            }
        }
        return null;
    }
}
