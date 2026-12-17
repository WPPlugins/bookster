<?php
namespace Bookster\Features\Activity;

/**
 * Activity event names beside the trigger names a save row takes (TriggerCatalog), and the labels the
 * History tab shows. Names never change once shipped.
 *
 * @parity none — server-only catalog.
 */
class ActivityEvents {

    public const COMMENT_ADDED   = 'comment.added';
    public const COMMENT_DELETED = 'comment.deleted';

    public const ROLE_ADMIN   = 'admin';
    public const ROLE_MANAGER = 'manager';
    public const ROLE_AGENT   = 'agent';

    /**
     * @param string $column A column from ActivitySave::BOOKING_FIELDS or APPOINTMENT_FIELDS.
     */
    public static function field_label( string $column ): string {
        switch ( $column ) {
            case 'service_id':
                return __( 'service', 'bookster' );
            case 'location_id':
                return __( 'location', 'bookster' );
            case 'datetime_end':
                return __( 'end time', 'bookster' );
            case 'seats':
                return __( 'seats', 'bookster' );
            case 'total_amount':
                return __( 'price', 'bookster' );
            case 'customer_id':
                return __( 'customer', 'bookster' );
            case 'booking_details':
                return __( 'booking details', 'bookster' );
            case 'guest_info':
                return __( 'guests', 'bookster' );
            default:
                return $column;
        }
    }

    /**
     * @param string $role admin | manager | agent, as stored.
     */
    public static function role_label( string $role ): string {
        switch ( $role ) {
            case self::ROLE_ADMIN:
                return __( 'Admin', 'bookster' );
            case self::ROLE_MANAGER:
                return __( 'Manager', 'bookster' );
            case self::ROLE_AGENT:
                return __( 'Agent', 'bookster' );
            default:
                return '';
        }
    }

    /**
     * @param string $source TriggerService::SOURCES, or unknown.
     */
    public static function source_label( string $source ): string {
        switch ( $source ) {
            case 'google-calendar':
                return __( 'Google Calendar', 'bookster' );
            case 'payment-gateway':
                return __( 'Payment gateway', 'bookster' );
            case 'schedule':
                return __( 'Schedule', 'bookster' );
            case 'import':
                return __( 'Import', 'bookster' );
            default:
                return __( 'System', 'bookster' );
        }
    }
}
