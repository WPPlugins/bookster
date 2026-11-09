<?php
namespace Bookster\Services;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Notification\MobileNotificationSettings;
use Bookster\Features\Errors\InvalidArgumentException;

/**
 * Mobile Notification Settings Service
 *
 * Stores each user's mobile notification settings in user meta, shared by all their devices.
 */
class MobileNotificationSettingsService extends BaseService {
    use SingletonTrait;

    const USER_META_KEY = 'bookster_mobile_notification_settings';

    /**
     * @param  int $user_id WordPress user ID.
     * @return array Complete settings, defaults filled in.
     */
    public function get( $user_id ) {
        return MobileNotificationSettings::normalize( get_user_meta( $user_id, self::USER_META_KEY, true ) );
    }

    /**
     * @param  int   $user_id WordPress user ID.
     * @param  mixed $input   Untrusted input; only the keys it carries change.
     * @return array Saved settings.
     * @throws InvalidArgumentException When any key has an invalid value; nothing is saved.
     */
    public function update( $user_id, $input ) {
        $current = $this->get( $user_id );
        $invalid = MobileNotificationSettings::invalid_keys( $current, $input );
        if ( ! empty( $invalid ) ) {
            throw new InvalidArgumentException( 'Invalid notification settings: ' . implode( ', ', $invalid ) );
        }

        $settings = MobileNotificationSettings::merge( $current, $input );
        update_user_meta( $user_id, self::USER_META_KEY, $settings );

        return $settings;
    }
}
