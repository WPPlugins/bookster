<?php
namespace Bookster\Services;

use Bookster\Features\License\LicenseHelper;
use Bookster\Features\Transfer\IdMap;
use Bookster\Features\Transfer\SectionResult;
use Bookster\Features\Transfer\TransferSection;
use Bookster\Features\Transfer\Sections\AgentsSection;
use Bookster\Features\Transfer\Sections\CouponsSection;
use Bookster\Features\Transfer\Sections\CustomFieldsSection;
use Bookster\Features\Transfer\Sections\ExtrasSection;
use Bookster\Features\Transfer\Sections\LocationsSection;
use Bookster\Features\Transfer\Sections\ServicesSection;
use Bookster\Features\Transfer\Sections\SettingsSection;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Export and import of a site's Bookster setup, to clone it to another site.
 *
 * @method static SiteTransferService get_instance()
 */
class SiteTransferService extends BaseService {
    use SingletonTrait;

    public const FORMAT  = 'bookster-site';
    public const VERSION = 1;

    public const BLOCKER_ADDON = 'addon';
    public const BLOCKER_PLAN  = 'plan';

    public const BLOCKER_MESSAGES = [
        self::BLOCKER_ADDON => 'The addon for this section is not active on this site.',
        self::BLOCKER_PLAN  => 'This section needs a Pro license.',
    ];

    /** Section keys, in import order. Matches sections(). */
    public const SECTION_KEYS = [ 'services', 'agents', 'locations', 'extras', 'coupons', 'customFields', 'settings' ];

    /**
     * In import order: records before the sections that link to them, settings last.
     *
     * @return TransferSection[]
     */
    public function sections(): array {
        return [
            ServicesSection::get_instance(),
            AgentsSection::get_instance(),
            LocationsSection::get_instance(),
            ExtrasSection::get_instance(),
            CouponsSection::get_instance(),
            CustomFieldsSection::get_instance(),
            SettingsSection::get_instance(),
        ];
    }

    /**
     * Whether each section can be imported on this site.
     *
     * @return array{key: string, available: bool, reason: string|null}[]
     */
    public function sections_info(): array {
        return array_map(
            function ( TransferSection $section ) {
                $reason = self::import_blocker( $section->key(), $section->is_available(), LicenseHelper::get_license_plan() );
                return [
                    'key'       => $section->key(),
                    'available' => null === $reason,
                    'reason'    => $reason,
                ];
            },
            $this->sections()
        );
    }

    public function export(): array {
        $sections = [];
        foreach ( $this->sections() as $section ) {
            if ( $section->is_available() ) {
                $sections[ $section->key() ] = $section->export();
            }
        }

        return [
            'format'        => self::FORMAT,
            'version'       => self::VERSION,
            'pluginVersion' => BOOKSTER_VERSION,
            'exportedAt'    => gmdate( 'c' ),
            'sourceUrl'     => home_url(),
            'sections'      => $sections,
        ];
    }

    /**
     * Why a section cannot be imported here: its add-on is inactive, or the plan has no agents.
     *
     * Export only checks the add-on, so a Free site can still export its agents.
     *
     * @param  string $key
     * @param  bool   $available The section's is_available().
     * @param  string $plan      LicenseHelper::get_license_plan().
     * @return string|null One of the BLOCKER_* constants, or null when it can be imported.
     */
    public static function import_blocker( string $key, bool $available, string $plan ): ?string {
        if ( ! $available ) {
            return self::BLOCKER_ADDON;
        }
        if ( 'agents' === $key && 'Free' === $plan ) {
            return self::BLOCKER_PLAN;
        }
        return null;
    }

    /**
     * Check an export file and the sections chosen from it, before anything is written.
     *
     * @param  mixed $data Decoded file.
     * @param  mixed $keys Section keys to import.
     * @return string[] Error messages. Empty when the import can run.
     */
    public static function validate_file( $data, $keys ): array {
        if ( ! is_array( $data ) || self::FORMAT !== ( $data['format'] ?? null ) ) {
            return [ 'This is not a Bookster export file.' ];
        }
        if ( self::VERSION !== ( $data['version'] ?? null ) ) {
            return [ sprintf( 'Unsupported export file version. Expected version %d.', self::VERSION ) ];
        }
        if ( ! is_array( $data['sections'] ?? null ) ) {
            return [ 'The file has no sections.' ];
        }
        if ( ! is_array( $keys ) || empty( $keys ) ) {
            return [ 'Choose at least one section to import.' ];
        }

        $errors = [];
        foreach ( $keys as $key ) {
            if ( ! is_string( $key ) || ! in_array( $key, self::SECTION_KEYS, true ) ) {
                $errors[] = sprintf( 'Unknown section: %s.', is_scalar( $key ) ? $key : gettype( $key ) );
            } elseif ( ! array_key_exists( $key, $data['sections'] ) ) {
                $errors[] = sprintf( 'Section %s is not in the file.', $key );
            } elseif ( ! is_array( $data['sections'][ $key ] ) ) {
                $errors[] = sprintf( 'Section %s must be a list or an object.', $key );
            }
        }
        return $errors;
    }

    /**
     * Run the chosen sections in import order. Call validate_file() first.
     *
     * @param  array    $data A valid export file.
     * @param  string[] $keys Section keys to import.
     * @return array<string, array> Section key => SectionResult::to_array().
     */
    public function import( array $data, array $keys ): array {
        $map     = new IdMap();
        $plan    = LicenseHelper::get_license_plan();
        $results = [];
        foreach ( $this->sections() as $section ) {
            $key = $section->key();
            if ( in_array( $key, $keys, true ) ) {
                $results[ $key ] = $this->import_one( $section, $data['sections'][ $key ], $map, false, $plan )[0]->to_array();
            }
        }
        return $results;
    }

    /**
     * One section, as import() runs it. The setup wizard calls it once per step with a map it keeps across steps.
     *
     * @param  string $key          Section key.
     * @param  array  $rows         The section's data.
     * @param  IdMap  $map          Shared with the sections imported before and after this one.
     * @param  bool   $as_demo_data Track the records for the wizard's cleanup.
     * @return array{0: SectionResult, 1: string|null} The result, and the BLOCKER_* reason when nothing was imported.
     */
    public function import_section( string $key, array $rows, IdMap $map, bool $as_demo_data ): array {
        foreach ( $this->sections() as $section ) {
            if ( $section->key() === $key ) {
                return $this->import_one( $section, $rows, $map, $as_demo_data, LicenseHelper::get_license_plan() );
            }
        }
        throw new \InvalidArgumentException( esc_html( "Unknown section: $key" ) );
    }

    /**
     * @param  TransferSection $section
     * @param  array           $rows
     * @param  IdMap           $map
     * @param  bool            $as_demo_data
     * @param  string          $plan         LicenseHelper::get_license_plan(), read once per import.
     * @return array{0: SectionResult, 1: string|null}
     */
    private function import_one( TransferSection $section, array $rows, IdMap $map, bool $as_demo_data, string $plan ): array {
        $key    = $section->key();
        $reason = self::import_blocker( $key, $section->is_available(), $plan );
        if ( null === $reason ) {
            return [ $section->import( $rows, $map, $as_demo_data ), null ];
        }
        $result = new SectionResult();
        $result->skip( $key, self::BLOCKER_MESSAGES[ $reason ], self::count_rows( $key, $rows ) );
        return [ $result, $reason ];
    }

    /**
     * How many records a section's data holds, as the import dialog counts them.
     *
     * @param  string $key
     * @param  array  $rows
     * @return int
     */
    public static function count_rows( string $key, array $rows ): int {
        if ( 'services' === $key ) {
            return array_sum(
                array_map(
                    function ( $category ) {
                        return is_array( $category['services'] ?? null ) ? count( $category['services'] ) : 0;
                    },
                    $rows
                )
            );
        }
        if ( 'customFields' === $key ) {
            return count( (array) ( $rows['customer'] ?? [] ) ) + count( (array) ( $rows['appointment'] ?? [] ) );
        }
        return count( $rows );
    }
}
