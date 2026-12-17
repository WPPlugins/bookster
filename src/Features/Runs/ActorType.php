<?php
namespace Bookster\Features\Runs;

/**
 * Who started a run or did an activity: `actor_type` + `actor_id`. Not a record type: a staff actor's id
 * is a WordPress user, a customer's is a customer, an API token's is its owner's user, and system and
 * workflow have none.
 */
class ActorType {

    const STAFF    = 'staff';
    const CUSTOMER = 'customer';
    const API      = 'api';
    const SYSTEM   = 'system';
    const WORKFLOW = 'workflow';

    /** @return string[] */
    public static function all(): array {
        return [ self::STAFF, self::CUSTOMER, self::API, self::SYSTEM, self::WORKFLOW ];
    }

    /**
     * A root trigger's actor as a run's or activity's `actor_type` + `actor_id`.
     *
     * @param array $actor TriggerService::actor_of().
     * @return array{0: string, 1: int|null}
     */
    public static function of( array $actor ): array {
        $type = $actor['type'] ?? self::SYSTEM;
        if ( in_array( $type, [ self::CUSTOMER, self::STAFF, self::API ], true ) ) {
            return [ $type, isset( $actor['id'] ) ? (int) $actor['id'] : null ];
        }
        return [ self::SYSTEM, null ];
    }
}
