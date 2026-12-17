<?php
namespace Bookster\Features\Notice;

/**
 * One notice ready to hand to its channel, returned by a channel's `deliver`. The handler records the
 * addresses on the send step before calling `send`, so a try that dies mid-send still names them.
 *
 * `send` returns false, a WP_Error or throws when the channel clearly refused the message, and the send is
 * tried again later. Anything else means it was accepted (handed to the mail server or SMS gateway), so an
 * accepted SMS is never sent twice because its gateway returned a response object.
 */
class NoticeMessage {

    /** @var string|null The first address, for the step's indexed `recipient`; null when there is nobody to send to. */
    public $recipient;
    /** @var string[] Every address, cc included. */
    public $recipients;
    /** @var callable|null */
    private $send;
    /** @var string|null */
    public $skip_reason;

    private function __construct( array $recipients, ?callable $send, ?string $skip_reason ) {
        $this->recipients  = array_values( $recipients );
        $this->recipient   = $this->recipients[0] ?? null;
        $this->send        = $send;
        $this->skip_reason = $skip_reason;
    }

    /**
     * @param string[] $recipients
     * @param callable $send       (): bool|\WP_Error.
     */
    public static function ready( array $recipients, callable $send ): self {
        return new self( $recipients, $send, null );
    }

    /**
     * Nothing to send: no address, the notice switched off since, the booking gone.
     *
     * @param string $reason
     */
    public static function skip( string $reason ): self {
        return new self( [], null, $reason );
    }

    public function is_skipped(): bool {
        return null === $this->send;
    }

    /**
     * @return true
     * @throws \LogicException   When the message is skipped.
     * @throws \RuntimeException When the channel refused it.
     */
    public function send(): bool {
        if ( null === $this->send ) {
            throw new \LogicException( 'A skipped notice has nothing to send' );
        }
        $result  = call_user_func( $this->send );
        $refused = false === $result || ( is_object( $result ) && method_exists( $result, 'get_error_message' ) );
        if ( ! $refused ) {
            return true;
        }
        // Stored as the step's error and escaped where it is shown.
        throw new \RuntimeException( false === $result ? 'The channel refused the message' : $result->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
    }
}
