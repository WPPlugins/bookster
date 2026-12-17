<?php
namespace Bookster\Services;

use Bookster\Features\Logger;
use Bookster\Features\Record\RecordTypes;
use Bookster\Features\Record\RefGenerator;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\BookingModel;
use Bookster\Models\OrderModel;

/**
 * Stored refs. A row gets its ref in a write of its own, after the insert: a site mid-upgrade has no
 * column yet, and a booking must never fail over its ref. New rows, reads and the backfill share it.
 *
 * @method static RecordRefsService get_instance()
 */
class RecordRefsService {
    use SingletonTrait;

    /** Set once the upgrade made the `ref` columns: reads and writes skip refs until then. */
    public const READY_OPTION = 'bookster_refs_ready';

    /** @var bool Whether a failed write was logged in this request. */
    private $logged = false;

    private const MODELS = [
        RecordTypes::BOOKING => [ BookingModel::class, 'booking_id' ],
        RecordTypes::ORDER   => [ OrderModel::class, 'order_id' ],
    ];

    public function ready(): bool {
        return (bool) get_option( self::READY_OPTION );
    }

    /**
     * @param string $type A type with a prefix.
     * @throws \InvalidArgumentException For a type without one.
     */
    public function table_of( string $type ): string {
        if ( isset( self::MODELS[ $type ] ) ) {
            return self::MODELS[ $type ][0]::get_tablename();
        }
        return (string) $this->added( $type )['table'];
    }

    /**
     * @param string $type A type with a prefix.
     */
    public function key_of( string $type ): string {
        if ( isset( self::MODELS[ $type ] ) ) {
            return self::MODELS[ $type ][1];
        }
        return (string) $this->added( $type )['key'];
    }

    /**
     * An add-on type's entry.
     *
     * @param string $type
     * @throws \InvalidArgumentException For a type with no ref.
     */
    private function added( string $type ): array {
        $entry = RecordTypes::all()[ $type ] ?? null;
        if ( null === $entry || null === $entry['prefix'] ) {
            throw new \InvalidArgumentException( 'This record type has no ref' );
        }
        return $entry;
    }

    /**
     * Writes a ref to a row without one. `updated_at` stays, as a ref changes nothing about the booking.
     *
     * @param string        $type
     * @param int           $id
     * @param callable|null $next_code Makes each try's code; tests use it to force a duplicate.
     * @return string|null The row's ref, null when there is no such row.
     * @throws \RuntimeException On a database error, or when every code was taken.
     */
    public function assign( string $type, int $id, ?callable $next_code = null ): ?string {
        global $wpdb;
        $table     = $this->table_of( $type );
        $key       = $this->key_of( $type );
        $next_code = $next_code ?? function () {
            return RefGenerator::generate( [ $this, 'is_taken' ] );
        };

        // A duplicate is expected here and must not print.
        $errors = $wpdb->suppress_errors( true );
        try {
            for ( $try = 0; $try < RefGenerator::MAX_TRIES; $try++ ) {
                $code = $next_code();
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $changed = $wpdb->query( $wpdb->prepare( "UPDATE `$table` SET ref = %s, updated_at = updated_at WHERE `$key` = %d AND ref IS NULL", $code, $id ) );
                if ( false !== $changed ) {
                    return $changed ? $code : $this->stored( $type, $id );
                }
                // Asked this way as the error text follows the server's language.
                $error = $wpdb->last_error;
                if ( ! $this->is_taken( $code ) ) {
                    throw new \RuntimeException( esc_html( "Saving a ref: $error" ) );
                }
            }
        } finally {
            $wpdb->suppress_errors( $errors );
        }
        throw new \RuntimeException( 'No free ref code' );
    }

    /**
     * For code that shows or saves a record, where a missing ref must not stop the work. The next read tries again.
     *
     * @param string $type
     * @param int    $id
     */
    public function ensure( string $type, int $id ): ?string {
        if ( ! $this->ready() ) {
            return null;
        }
        try {
            return $this->assign( $type, $id );
        } catch ( \Throwable $ex ) {
            global $wpdb;
            // Callers check last_error after their own queries, and must not fail over this one.
            $wpdb->last_error = '';
            if ( ! $this->logged ) {
                $this->logged = true;
                Logger::log_throwable( $ex );
            }
            return null;
        }
    }

    /**
     * Every type with a ref shares one pool, so a bare code names one row.
     *
     * @param string $code
     * @throws \RuntimeException On a database error, such as an add-on table that isn't there.
     */
    public function is_taken( string $code ): bool {
        global $wpdb;
        $selects = [];
        $args    = [];
        foreach ( RecordTypes::with_prefix() as $type ) {
            $selects[] = 'SELECT 1 FROM `' . $this->table_of( $type ) . '` WHERE ref = %s';
            $args[]    = $code;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
        $taken = $wpdb->get_var( $wpdb->prepare( implode( ' UNION ALL ', $selects ) . ' LIMIT 1', ...$args ) );
        // A failed query also returns null; read as free, it would let a code repeat across types.
        if ( '' !== $wpdb->last_error ) {
            throw new \RuntimeException( esc_html( 'Checking a ref: ' . $wpdb->last_error ) );
        }
        return null !== $taken;
    }

    /**
     * What a typed ref finds for one viewer. A ref authorizes nothing: `$visible` says what this viewer may
     * see, and anything else reads as not found.
     *
     * @param string   $input
     * @param callable $visible string $type, int $id, int|null $appointment_id => bool.
     * @return array{type: string, id: int, appointment_id: int|null}|null The booking's appointment, so the
     *         caller can open it.
     */
    public function search( string $input, callable $visible ): ?array {
        global $wpdb;
        $found = $this->ready() ? RecordTypes::find_by_code( $input ) : null;
        if ( null === $found ) {
            return null;
        }
        $appointment_id = null;
        if ( RecordTypes::BOOKING === $found['type'] ) {
            $bookings = BookingModel::get_tablename();
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $appointment_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT appointment_id FROM `$bookings` WHERE booking_id = %d", $found['id'] ) );
        }
        if ( ! $visible( $found['type'], $found['id'], $appointment_id ) ) {
            return null;
        }
        return $found + [ 'appointment_id' => $appointment_id ];
    }

    /**
     * @param string $type
     * @param string $code
     * @return int|null The row's id.
     */
    public function find( string $type, string $code ): ?int {
        global $wpdb;
        $table = $this->table_of( $type );
        $key   = $this->key_of( $type );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $id = $wpdb->get_var( $wpdb->prepare( "SELECT `$key` FROM `$table` WHERE ref = %s LIMIT 1", $code ) );
        return null === $id ? null : (int) $id;
    }

    /**
     * The row's ref as saved, without assigning one.
     *
     * @param string $type A type with a prefix.
     * @param int    $id
     */
    public function stored( string $type, int $id ): ?string {
        global $wpdb;
        $table = $this->table_of( $type );
        $key   = $this->key_of( $type );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_var( $wpdb->prepare( "SELECT ref FROM `$table` WHERE `$key` = %d", $id ) );
    }
}
