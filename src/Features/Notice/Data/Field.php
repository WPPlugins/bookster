<?php
namespace Bookster\Features\Notice\Data;

/**
 * One typed value of a data item, such as a booking's status or a customer's email.
 *
 * @parity none — the admin reads the exported registry.
 */
class Field {

    /** Plain text from the site or the system. */
    public const TEXT = 'text';
    /** Text someone typed into a booking: escaped wherever it lands in HTML. */
    public const USER_TEXT = 'user_text';
    /** Has an HTML form for email bodies and a text form for subjects and SMS. */
    public const HTML     = 'html';
    public const URL      = 'url';
    public const NUMBER   = 'number';
    public const MONEY    = 'money';
    public const DATETIME = 'datetime';
    public const STATUS   = 'status';
    public const REF      = 'ref';
    public const BOOL     = 'bool';

    /** @var string */
    public $name;

    /** @var string One of the type constants. */
    public $type;

    /** @var string May hold %(customer)s, %(agent)s or %(service)s, filled with the site's own words. */
    public $label;

    /** @var string[]|null Channels that can print it; null for every channel. */
    public $channels;

    /**
     * @param string        $name
     * @param string        $type
     * @param string        $label
     * @param string[]|null $channels
     */
    public function __construct( string $name, string $type, string $label, ?array $channels = null ) {
        $this->name     = $name;
        $this->type     = $type;
        $this->label    = $label;
        $this->channels = $channels;
    }

    /** @param string $channel */
    public function prints_in( string $channel ): bool {
        return null === $this->channels || in_array( $channel, $this->channels, true );
    }
}
