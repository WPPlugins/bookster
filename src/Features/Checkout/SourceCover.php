<?php
namespace Bookster\Features\Checkout;

/**
 * What one payment source pays for a booking request.
 *
 * @parity none — server-only checkout value; the form reads `client`.
 */
class SourceCover {

    /** @var string PaymentSource::id(). */
    public $source;
    /** @var array[] The booking requests repriced by the source, e.g. with its price line. */
    public $inputs;
    /** @var int[] Minor units by date index; 0 for a date it doesn't pay. */
    public $covered;
    /** @var array What the booking form and the staff screen show. */
    public $client;
    /** @var array The source's own data for redeem(), e.g. the purchase id. Never sent to the client. */
    public $meta;

    /**
     * @param string  $source
     * @param array[] $inputs
     * @param int[]   $covered
     * @param array   $client
     * @param array   $meta
     */
    public function __construct( string $source, array $inputs, array $covered, array $client, array $meta = [] ) {
        $this->source  = $source;
        $this->inputs  = $inputs;
        $this->covered = $covered;
        $this->client  = $client;
        $this->meta    = $meta;
    }

    public function covered_minor(): int {
        return array_sum( $this->covered );
    }
}
