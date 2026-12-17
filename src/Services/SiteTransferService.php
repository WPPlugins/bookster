<?php
namespace Bookster\Services;

use Bookster\Features\Errors\AlreadyImportedException;
use Bookster\Features\Gates\Entitlements;
use Bookster\Features\Runs\RunClaims;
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
use Bookster\Models\Runs\RunClaimModel;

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
        $multiple_agents = Entitlements::can( Entitlements::MULTIPLE_AGENTS );
        return array_map(
            function ( TransferSection $section ) use ( $multiple_agents ) {
                $reason = self::import_blocker( $section->key(), $section->is_available(), $multiple_agents );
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
     * Why a section cannot be imported here: its add-on is inactive, or the plan has one agent.
     *
     * Export only checks the add-on, so a Free site can still export its agents.
     *
     * @param  string $key
     * @param  bool   $available The section's is_available().
     * @param  bool   $multiple_agents Entitlements::can( MULTIPLE_AGENTS ).
     * @return string|null One of the BLOCKER_* constants, or null when it can be imported.
     */
    public static function import_blocker( string $key, bool $available, bool $multiple_agents ): ?string {
        if ( ! $available ) {
            return self::BLOCKER_ADDON;
        }
        if ( 'agents' === $key && ! $multiple_agents ) {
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
     * Run the chosen sections in import order. Call validate_file() first, and run it in a transaction:
     * the claims taken here roll back with a failed import.
     *
     * @param  array    $data      A valid export file.
     * @param  string[] $keys      Section keys to import.
     * @param  string   $file_hash sha256 of the file, to refuse it a second time.
     * @param  bool     $force     Import sections this file already imported.
     * @return array<string, array> Section key => SectionResult::to_array().
     * @throws AlreadyImportedException When a section was imported before and $force is off.
     */
    public function import( array $data, array $keys, string $file_hash, bool $force ): array {
        $claimed = self::claimed_sections( $keys, $file_hash );
        if ( ! empty( $claimed ) && ! $force ) {
            throw new AlreadyImportedException( $claimed );
        }

        $map             = new IdMap();
        $multiple_agents = Entitlements::can( Entitlements::MULTIPLE_AGENTS );
        $results         = [];
        foreach ( $this->sections() as $section ) {
            $key = $section->key();
            if ( in_array( $key, $keys, true ) ) {
                $results[ $key ] = $this->import_one( $section, $data['sections'][ $key ], $map, false, $multiple_agents )[0]->to_array();
            }
        }

        $this->claim_sections( $results, $file_hash, $force );
        return $results;
    }

    /**
     * Sections of this file imported here before. A plain read, so it locks nothing.
     *
     * @param  string[] $keys
     * @param  string   $file_hash
     * @return string[]
     */
    private static function claimed_sections( array $keys, string $file_hash ): array {
        global $wpdb;
        $claim_keys = [];
        foreach ( $keys as $key ) {
            $claim_keys[ self::claim_key( $file_hash, $key ) ] = $key;
        }
        $table = RunClaimModel::get_tablename();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $found = $wpdb->get_col( $wpdb->prepare( "SELECT claim_key FROM $table WHERE claim_key IN ( " . implode( ', ', array_fill( 0, count( $claim_keys ), '%s' ) ) . ' )', array_keys( $claim_keys ) ) );
        return array_values( array_intersect_key( $claim_keys, array_flip( $found ) ) );
    }

    /**
     * A claim per file and section that added records. Settings overwrite rather than add, so they take
     * none. Taken last, so the claim's locks are held only until the commit: a request importing the same
     * file meanwhile finds the claim here, waits for this commit, and rolls its own import back.
     *
     * @param array<string, array> $results
     * @param string               $file_hash
     * @param bool                 $force
     * @throws AlreadyImportedException When another request claimed a section meanwhile and $force is off.
     */
    private function claim_sections( array $results, string $file_hash, bool $force ): void {
        $repeated = [];
        foreach ( $results as $key => $result ) {
            if ( 'settings' === $key || $result['imported'] < 1 ) {
                continue;
            }
            if ( ! RunClaims::take( self::claim_key( $file_hash, $key ), [ 'workflow_key' => 'import' ] ) ) {
                $repeated[] = $key;
            }
        }
        if ( ! empty( $repeated ) && ! $force ) {
            throw new AlreadyImportedException( $repeated );
        }
    }

    public static function claim_key( string $file_hash, string $key ): string {
        return 'import:' . $file_hash . ':' . $key;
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
                return $this->import_one( $section, $rows, $map, $as_demo_data, Entitlements::can( Entitlements::MULTIPLE_AGENTS ) );
            }
        }
        throw new \InvalidArgumentException( esc_html( "Unknown section: $key" ) );
    }

    /**
     * @param  TransferSection $section
     * @param  array           $rows
     * @param  IdMap           $map
     * @param  bool            $as_demo_data
     * @param  bool            $multiple_agents Entitlements::can( MULTIPLE_AGENTS ), read once per import.
     * @return array{0: SectionResult, 1: string|null}
     */
    private function import_one( TransferSection $section, array $rows, IdMap $map, bool $as_demo_data, bool $multiple_agents ): array {
        $key    = $section->key();
        $reason = self::import_blocker( $key, $section->is_available(), $multiple_agents );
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
