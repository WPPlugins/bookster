<?php
namespace Bookster\Features\Checkout;

/**
 * What a checkout costs: each date's total and the part of it due now — no WP calls, no DB access.
 * Amounts are integer minor units (e.g. cents), so sums are exact.
 *
 * @parity none — server-only checkout rule; the form shows the session's amount.
 */
class CheckoutAmount {

    /** @var array<int, array{total: int, due: int}> */
    private $lines;
    /** @var int */
    private $due;
    /** @var int[] Minor units by line index, paid by payment sources. */
    private $covered = [];
    /** @var int */
    private $decimals;
    /** @var string */
    private $description;

    /**
     * @param array<int, array{total: int, due: int}> $lines       One per date, in request order.
     * @param int                                     $decimals    The currency's number of decimals.
     * @param string                                  $description What the customer pays for, e.g. the service name.
     */
    public function __construct( array $lines, int $decimals, string $description ) {
        $this->lines       = array_map(
            static function ( $line ) {
                $total = max( 0, (int) $line['total'] );
                return [
                    'total' => $total,
                    'due'   => min( $total, max( 0, (int) $line['due'] ) ),
                ];
            },
            array_values( $lines )
        );
        $this->due         = array_sum( array_column( $this->lines, 'due' ) );
        $this->decimals    = $decimals;
        $this->description = $description;
    }

    /**
     * The same checkout with another amount due now, kept between 0 and the total.
     *
     * @param int $due Minor units.
     */
    public function with_due( int $due ): self {
        $copy      = clone $this;
        $copy->due = min( $this->total_minor(), max( 0, $due ) );
        return $copy;
    }

    /**
     * The same checkout with parts already paid by payment sources: each line's covered part kept between 0
     * and its total, and due now at most the total less everything covered.
     *
     * @param int[] $covered Minor units by line index.
     */
    public function with_covered( array $covered ): self {
        $copy          = clone $this;
        $copy->covered = [];
        foreach ( $this->lines as $index => $line ) {
            $copy->covered[ $index ] = min( $line['total'], max( 0, (int) ( $covered[ $index ] ?? 0 ) ) );
        }
        $copy->due = min( $this->due, $this->total_minor() - $copy->covered_minor() );
        return $copy;
    }

    public function covered_minor(): int {
        return array_sum( $this->covered );
    }

    /** @return array<int, array{total: int, due: int}> */
    public function lines(): array {
        return $this->lines;
    }

    public function total_minor(): int {
        return array_sum( array_column( $this->lines, 'total' ) );
    }

    public function due_minor(): int {
        return $this->due;
    }

    /** @return string Decimal string, as the transaction table stores it. */
    public function total(): string {
        return $this->format( $this->total_minor() );
    }

    /** @return string Decimal string, as the transaction table stores it. */
    public function due(): string {
        return $this->format( $this->due );
    }

    /** @return string Decimal string: what payment sources pay. */
    public function covered(): string {
        return $this->format( $this->covered_minor() );
    }

    /** @return string Decimal string: the total less what is covered and what is due now. */
    public function due_later(): string {
        return $this->format( $this->total_minor() - $this->covered_minor() - $this->due );
    }

    public function decimals(): int {
        return $this->decimals;
    }

    public function description(): string {
        return $this->description;
    }

    private function format( int $minor ): string {
        if ( 0 === $this->decimals ) {
            return (string) $minor;
        }
        $divisor = 10 ** $this->decimals;
        return sprintf( '%d.%0' . $this->decimals . 'd', intdiv( $minor, $divisor ), $minor % $divisor );
    }
}
