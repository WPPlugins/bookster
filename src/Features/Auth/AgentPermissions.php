<?php
namespace Bookster\Features\Auth;

use Bookster\Features\Booking\BookingsInputMatch;
use Bookster\Features\Errors\InvalidArgumentException;

/**
 * Pure rules for what an agent may do to appointments. Controllers load the data and
 * throw on a denial; these functions only decide.
 *
 * @parity none — server-only authorization, no TS counterpart.
 */
class AgentPermissions {

    /** The appointment is not assigned to the requesting agent. */
    public const NOT_ASSIGNED = 'not_assigned';
    /** The agent lacks the cap for this action. */
    public const MISSING_CAP = 'missing_cap';
    /** A move to another agent without the reassign cap. */
    public const NO_REASSIGN = 'no_reassign';
    /** Agents can't force a move past enforced conflicts. */
    public const NO_OVERRIDE = 'no_override';
    /** A booking edit that adds, deletes or changes a field agents can't edit. */
    public const BOOKING_FIELD = 'booking_field';

    /** Booking fields the agent appointment form edits. */
    public const BOOKING_EDITABLE_FIELDS = [ 'customer_note', 'contact' ];

    /** Keys that only identify a booking; every agent edit may send them. */
    public const BOOKING_IDENTIFIERS = [ 'booking_id', 'customer_id' ];

    /**
     * Permission settings → agent role caps. Reassign needs move.
     *
     * @param array $settings Resolved permission settings.
     * @return array<string, bool>
     */
    public static function caps_from_settings( array $settings ): array {
        $move = true === ( $settings['agents_allow_move_appointment'] ?? false );

        return [
            Caps::AGENT_EDIT_APPOINTMENT_CAP     => true === ( $settings['agents_allow_edit_appointment'] ?? false ),
            Caps::AGENT_MOVE_APPOINTMENT_CAP     => $move,
            Caps::AGENT_REASSIGN_APPOINTMENT_CAP => $move && true === ( $settings['agents_allow_reassign_appointment'] ?? false ),
        ];
    }

    /**
     * Sites saved before the move setting existed keep time editing: move follows the old
     * "time & status" toggle until the setting is saved.
     *
     * @param array $settings Defaults merged with the stored option.
     * @param array $stored   The stored option alone.
     * @return array
     */
    public static function resolve_settings( array $settings, array $stored ): array {
        if ( ! array_key_exists( 'agents_allow_move_appointment', $stored ) ) {
            $settings['agents_allow_move_appointment'] = true === ( $settings['agents_allow_edit_appointment'] ?? false );
        }
        return $settings;
    }

    /**
     * An agent is the WordPress user it is linked to, and nobody else. Unlike customers, an email
     * match claims nothing: agent emails are staff-editable and an agent record grants staff access.
     *
     * @param int|string|null $linked_user_id The agent's `wp_user_id`; 0 or null when unlinked.
     * @param int             $user_id        The logged-in user.
     */
    public static function is_agents_user( $linked_user_id, int $user_id ): bool {
        return $user_id > 0 && (int) $linked_user_id === $user_id;
    }

    /**
     * @param int   $agent_id          The requesting agent.
     * @param int[] $assigned_agent_ids Agents assigned to the appointment.
     * @return string|null Denial code, or null when allowed.
     */
    public static function access_denial( int $agent_id, array $assigned_agent_ids ): ?string {
        return in_array( $agent_id, array_map( 'intval', $assigned_agent_ids ), true ) ? null : self::NOT_ASSIGNED;
    }

    /**
     * @param string[] $caps            Caps the agent holds (only the AGENT_*_APPOINTMENT caps matter).
     * @param int      $agent_id        The requesting agent.
     * @param int|null $target_agent_id Requested agent; null keeps the current one.
     * @param string[] $acknowledged    Acknowledged conflict codes; null for a check.
     * @param int|null $replaces_agent_id The assigned agent the target takes over from; null for the first.
     * @return string|null Denial code, or null when allowed.
     */
    public static function move_denial( array $caps, int $agent_id, ?int $target_agent_id, ?array $acknowledged, ?int $replaces_agent_id = null ): ?string {
        if ( ! in_array( Caps::AGENT_MOVE_APPOINTMENT_CAP, $caps, true ) ) {
            return self::MISSING_CAP;
        }
        // Taking over another agent's place removes that agent, even when the target is the caller.
        $reassigns = ( null !== $target_agent_id && $target_agent_id !== $agent_id )
            || ( null !== $replaces_agent_id && $replaces_agent_id !== $agent_id );
        if ( $reassigns && ! in_array( Caps::AGENT_REASSIGN_APPOINTMENT_CAP, $caps, true ) ) {
            return self::NO_REASSIGN;
        }
        if ( null !== $acknowledged && in_array( 'manager_override', $acknowledged, true ) ) {
            return self::NO_OVERRIDE;
        }
        return null;
    }

    /**
     * The agent a move takes over from. An agent hands over only their own place: without it a
     * move to an agent would replace every agent on the appointment.
     *
     * @param int      $agent_id          The requesting agent.
     * @param int|null $target_agent_id   Requested agent; null keeps the current ones.
     * @param int|null $replaces_agent_id As sent; null when the request names none.
     */
    public static function move_replaces( int $agent_id, ?int $target_agent_id, ?int $replaces_agent_id ): ?int {
        if ( null === $target_agent_id ) {
            return null;
        }
        return $replaces_agent_id ?? $agent_id;
    }

    /**
     * Agents edit the existing bookings' notes and guest info; they never add or delete bookings
     * or change a booking's customer.
     *
     * @param array                $bookings_input        Booking inputs from the form.
     * @param array<int, int|null> $existing              booking_id => customer_id of each existing booking.
     * @param int[]|null           $booking_ids_to_delete
     * @param string[]             $editable_fields       Keys agents may send: SettingsService::get_agent_booking_editable_fields().
     * @return string|null Denial code, or null when allowed.
     */
    public static function booking_edit_denial( array $bookings_input, array $existing, ?array $booking_ids_to_delete, array $editable_fields ): ?string {
        if ( ! empty( $booking_ids_to_delete ) ) {
            return self::BOOKING_FIELD;
        }
        foreach ( $bookings_input as $input ) {
            if ( ! is_array( $input ) || array_diff( array_keys( $input ), $editable_fields ) ) {
                return self::BOOKING_FIELD;
            }
            if ( ! array_key_exists( 'customer_id', $input ) && ! isset( $input['booking_id'] ) ) {
                return self::BOOKING_FIELD;
            }
        }

        try {
            $plan = BookingsInputMatch::plan( $existing, $bookings_input );
        } catch ( InvalidArgumentException $e ) {
            return self::BOOKING_FIELD;
        }
        foreach ( $plan as $entry ) {
            if ( null === $entry['booking_id'] ) {
                return self::BOOKING_FIELD;
            }
            $sent = $entry['input'];
            if ( array_key_exists( 'customer_id', $sent ) && BookingsInputMatch::customer_id_of( $sent['customer_id'] ) !== BookingsInputMatch::customer_id_of( $existing[ $entry['booking_id'] ] ?? null ) ) {
                return self::BOOKING_FIELD;
            }
        }
        return null;
    }

    /**
     * Agents edit the contact of a walk-in only, as in 3.4: a customer's contact receives their notices, so
     * only a manager changes it. A customer booking's `contact` is dropped; a new one copies the customer's.
     *
     * @param array                $bookings_input
     * @param array<int, int|null> $existing booking_id => customer_id of each existing booking.
     * @return array
     */
    public static function walk_in_contact_only( array $bookings_input, array $existing ): array {
        return array_map(
            static function ( $input ) use ( $existing ) {
                if ( ! is_array( $input ) ) {
                    return $input;
                }
                $customer_id = array_key_exists( 'customer_id', $input ) ? $input['customer_id'] : ( $existing[ (int) ( $input['booking_id'] ?? 0 ) ] ?? null );
                if ( $customer_id ) {
                    unset( $input['contact'] );
                }
                return $input;
            },
            $bookings_input
        );
    }

    /**
     * @param string $code Denial code.
     * @return string
     */
    public static function message( string $code ): string {
        switch ( $code ) {
            case self::NOT_ASSIGNED:
                return __( 'This appointment is not assigned to you.', 'bookster' );
            case self::NO_REASSIGN:
                return __( 'You are not allowed to move appointments to another agent.', 'bookster' );
            case self::NO_OVERRIDE:
                return __( 'Agents cannot override time slot conflicts.', 'bookster' );
            case self::BOOKING_FIELD:
                return __( 'You can only edit the details agents may change on existing appointments.', 'bookster' );
            default:
                return __( "You don't have permission to do this.", 'bookster' );
        }
    }
}
