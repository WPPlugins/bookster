<?php
namespace Bookster\Features\Transfer\Sections;

use Bookster\Features\Transfer\IdMap;
use Bookster\Features\Transfer\SectionResult;
use Bookster\Features\Transfer\SettingsPolicy;
use Bookster\Features\Transfer\TransferSection;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\EmailSettingsService;
use Bookster\Services\SettingsService;

/**
 * Core and add-on settings allowed by SettingsPolicy, with private parts removed.
 *
 * Stored option values are exported as saved, without defaults, so the target fills its own defaults.
 * Import overwrites each option, except its private parts, which the target keeps.
 *
 * @method static SettingsSection get_instance()
 */
class SettingsSection implements TransferSection {
    use SingletonTrait;

    public const PROCESS_OPTION = 'bookster_process_settings';

    /** Process `autoSelect` entry => [ ID key, IdMap type ]. */
    public const AUTO_SELECT_IDS = [
        'service'  => [ 'serviceId', IdMap::SERVICE ],
        'agent'    => [ 'agentId', IdMap::AGENT ],
        'location' => [ 'locationId', IdMap::LOCATION ],
    ];

    /** Notice options => the service that keeps only their edited text. */
    private const NOTICE_TEXT_OPTIONS = [
        EmailSettingsService::CORE_SETTINGS_EMAIL_OPTION => EmailSettingsService::class,
        'bookster_core_settings_twilio'                  => 'Bookster_Twilio\Services\TwilioSettingsService',
        'bookster_reminder_settings'                     => 'Bookster_Reminder\Services\ReminderService',
    ];

    public function key(): string {
        return 'settings';
    }

    public function is_available(): bool {
        return true;
    }

    public function export(): array {
        $stored = [];
        foreach ( SettingsPolicy::available_options() as $option ) {
            $value = get_option( $option, null );
            if ( null !== $value ) {
                $stored[ $option ] = $value;
            }
        }
        return self::shape( $stored );
    }

    /**
     * @param  array<string, mixed> $stored option name => stored value.
     * @return array<string, mixed>
     */
    public static function shape( array $stored ): array {
        $result = [];
        foreach ( $stored as $option => $value ) {
            if ( SettingsPolicy::is_allowed( $option ) ) {
                $result[ $option ] = SettingsPolicy::strip( $option, $value );
            }
        }
        return $result;
    }

    public function import( array $data, IdMap $map, bool $as_demo_data ): SectionResult {
        $result = new SectionResult();

        foreach ( $data as $option => $value ) {
            $option = (string) $option;
            if ( ! SettingsPolicy::is_allowed( $option ) ) {
                $result->skip( $option, 'This setting cannot be imported.' );
                continue;
            }
            if ( ! SettingsPolicy::is_available( $option ) ) {
                $result->skip( $option, 'The addon for this setting is not active.' );
                continue;
            }
            if ( ! is_array( $value ) ) {
                $result->skip( $option, 'must be an object.' );
                continue;
            }

            $value = SettingsPolicy::merge( $option, $value, get_option( $option, false ) );
            if ( self::PROCESS_OPTION === $option && is_array( $value ) ) {
                list( $value, $warnings ) = self::remap_auto_select( $value, $map );
                foreach ( $warnings as $warning ) {
                    $result->warn( $option, $warning );
                }
            }

            if ( SettingsService::CORE_SETTINGS_PERMISSIONS_OPTION === $option ) {
                // Also refreshes the agent role caps, which derive from these settings.
                SettingsService::get_instance()->update_permissions_settings( $value );
            } else {
                update_option( $option, $value );
            }
            // An export from before 3.5 holds every default text; its upgrade has already run here.
            if ( isset( self::NOTICE_TEXT_OPTIONS[ $option ] ) && class_exists( self::NOTICE_TEXT_OPTIONS[ $option ] ) ) {
                call_user_func( [ self::NOTICE_TEXT_OPTIONS[ $option ], 'get_instance' ] )->drop_saved_defaults();
            }
            $result->add_imported( 'option', $option );
        }//end foreach

        return $result;
    }

    /**
     * Point the booking process auto-select at the target's records. One with no target turns off.
     *
     * @param  array $value Process settings.
     * @param  IdMap $map
     * @return array{0: array, 1: string[]} Settings, and warnings.
     */
    public static function remap_auto_select( array $value, IdMap $map ): array {
        $warnings = [];
        foreach ( self::AUTO_SELECT_IDS as $entry => list( $id_key, $type ) ) {
            $auto = $value['autoSelect'][ $entry ] ?? null;
            if ( ! is_array( $auto ) || ! isset( $auto[ $id_key ] ) ) {
                continue;
            }
            $target_id = $map->get( $type, $auto[ $id_key ] );
            if ( null === $target_id ) {
                $value['autoSelect'][ $entry ] = [ 'strategy' => 'none' ];
                $warnings[]                    = "Auto-select $entry turned off: the $entry was not imported.";
                continue;
            }
            $value['autoSelect'][ $entry ][ $id_key ] = (int) $target_id;
        }
        return [ $value, $warnings ];
    }
}
