<?php
namespace Bookster\Services\Tools;

use Bookster\Engine\ActDeact;
use Bookster\Features\Constants\AddonData;
use Bookster\Features\Enums\AddonStatusEnum;
use Bookster\Features\Enums\BookStatusEnum;
use Bookster\Features\Gates\Entitlements;
use Bookster\Features\License\LicenseHelper;
use Bookster\Features\License\ProFeatures;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AgentModel;
use Bookster\Models\AppointmentModel;
use Bookster\Models\Migrations\Migrations;
use Bookster\Models\ServiceModel;
use Bookster\Services\EmailSettingsService;
use Bookster\Services\SettingsService;

/**
 * Site details for support: Tools › Healthcheck and WordPress Site Health's Info tab.
 *
 * Every value comes from a fixed list read here, never from a dump of options or settings, so no
 * stored key, token or customer data can reach it. Labels stay English: support reads the copy.
 *
 * @method static HealthcheckService get_instance()
 */
class HealthcheckService {
    use SingletonTrait;

    /**
     * Sections WordPress Site Health already shows; the Info tab gets only the others.
     */
    const WORDPRESS_COVERS = [ 'wordpress', 'server', 'theme', 'plugins' ];

    /** Values under it read "low": MariaDB's own default; JSON aggregates were cut at 1,024. */
    const GROUP_CONCAT_LOW = 1048576;

    /** Active plugins that send mail some other way than PHP mail(), by folder. */
    const MAIL_PLUGINS = [
        'wp-mail-smtp'                       => 'WP Mail SMTP',
        'post-smtp'                          => 'Post SMTP',
        'fluent-smtp'                        => 'FluentSMTP',
        'easy-wp-smtp'                       => 'Easy WP SMTP',
        'gosmtp'                             => 'GoSMTP',
        'suremails'                          => 'SureMail',
        'smtp-mailer'                        => 'SMTP Mailer',
        'wp-ses'                             => 'WP Offload SES',
        'mailgun'                            => 'Mailgun',
        'sendgrid-email-delivery-simplified' => 'SendGrid',
        'mailin'                             => 'Brevo',
        'site-mailer'                        => 'Site Mailer',
    ];

    /** Active page cache plugins, by folder. */
    const PAGE_CACHE_PLUGINS = [
        'wp-rocket'               => 'WP Rocket',
        'litespeed-cache'         => 'LiteSpeed Cache',
        'w3-total-cache'          => 'W3 Total Cache',
        'wp-super-cache'          => 'WP Super Cache',
        'wp-fastest-cache'        => 'WP Fastest Cache',
        'sg-cachepress'           => 'SiteGround Speed Optimizer',
        'breeze'                  => 'Breeze',
        'cache-enabler'           => 'Cache Enabler',
        'comet-cache'             => 'Comet Cache',
        'hummingbird-performance' => 'Hummingbird',
        'wp-optimize'             => 'WP-Optimize',
        'nitropack'               => 'NitroPack',
        'flying-press'            => 'FlyingPress',
        'swift-performance-lite'  => 'Swift Performance',
    ];

    /**
     * The registry. Add-ons and later work add a section, or rows to one (`add_rows()`), through
     * `bookster_healthcheck_sections`.
     *
     * @param  bool $loopback Ask the site's own REST API whether it answers: only when someone opens the dialog.
     * @return array<int, array{id: string, title: string, rows: array<int, array{label: string, value: string}>}>
     */
    public function get_sections( bool $loopback = false ): array {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $sections = [
            $this->bookster_section(),
            $this->booking_setup_section(),
            $this->payments_section(),
            $this->email_pages_section(),
            $this->addons_section(),
            $this->wordpress_section( $loopback ),
            $this->server_section(),
            $this->theme_section(),
            $this->plugins_section(),
        ];

        /**
         * Filters the Healthcheck sections. Add only values safe to show support: no keys, tokens, amounts,
         * names, emails, URLs, account ids or customer data. Ids are unique: a section whose id is taken,
         * core ones included, is dropped.
         *
         * @param array $sections Each `{id, title, rows: [{label, value}]}`.
         */
        $sections = apply_filters( 'bookster_healthcheck_sections', $sections );

        return $this->clean_sections( (array) $sections );
    }

    /**
     * For `bookster_healthcheck_sections` callbacks: appends rows to the section with this id, if there is one.
     *
     * @param  array  $sections
     * @param  string $id
     * @param  array  $rows Each `{label, value}`.
     * @return array
     */
    public static function add_rows( $sections, string $id, array $rows ) {
        if ( ! is_array( $sections ) ) {
            return $sections;
        }
        foreach ( $sections as $index => $section ) {
            if ( is_array( $section ) && ( $section['id'] ?? null ) === $id ) {
                $sections[ $index ]['rows'] = array_merge( (array) ( $section['rows'] ?? [] ), $rows );
                break;
            }
        }
        return $sections;
    }

    /**
     * `debug_information` filter.
     *
     * @param  array $info
     * @return array
     */
    public function add_site_health_info( $info ) {
        if ( ! is_array( $info ) ) {
            return $info;
        }

        foreach ( $this->get_sections() as $section ) {
            if ( in_array( $section['id'], self::WORDPRESS_COVERS, true ) ) {
                continue;
            }
            $fields = [];
            foreach ( $section['rows'] as $index => $row ) {
                $fields[ 'row-' . $index ] = [
                    'label' => $row['label'],
                    'value' => $row['value'],
                ];
            }
            $is_core = 'bookster' === $section['id'];

            $info[ $is_core ? 'bookster' : 'bookster-' . $section['id'] ] = [
                'label'  => $is_core ? 'Bookster' : 'Bookster: ' . $section['title'],
                'fields' => $fields,
            ];
        }
        return $info;
    }

    /**
     * Drops a malformed section from the filter, or one whose id is taken (the first wins), and casts
     * every value to a string.
     *
     * @param  array $sections
     * @return array
     */
    private function clean_sections( array $sections ): array {
        $out = [];
        foreach ( $sections as $section ) {
            if ( ! is_array( $section ) || ! is_scalar( $section['id'] ?? null ) || ! is_scalar( $section['title'] ?? null ) ) {
                continue;
            }
            $id = sanitize_key( (string) $section['id'] );
            if ( '' === $id || isset( $out[ $id ] ) ) {
                continue;
            }

            $rows = [];
            foreach ( (array) ( $section['rows'] ?? [] ) as $row ) {
                if ( ! is_array( $row ) || ! is_scalar( $row['label'] ?? null ) || ! is_scalar( $row['value'] ?? null ) ) {
                    continue;
                }
                $rows[] = [
                    'label' => (string) $row['label'],
                    'value' => self::text( $row['value'] ),
                ];
            }

            $out[ $id ] = [
                'id'    => $id,
                'title' => (string) $section['title'],
                'rows'  => $rows,
            ];
        }//end foreach
        return array_values( $out );
    }

    /**
     * @param  mixed $value
     * @return string
     */
    private static function text( $value ): string {
        if ( is_bool( $value ) ) {
            return $value ? 'Yes' : 'No';
        }
        return (string) $value;
    }

    private function bookster_section(): array {
        $rows = [
            [
                'label' => 'Version',
                'value' => BOOKSTER_VERSION,
            ],
            [
                'label' => 'Plan',
                'value' => Entitlements::plan_label(),
            ],
            [
                'label' => 'Pro',
                'value' => \Bookster\Initialize::get_instance()->is_pro_activated ? 'On' : 'Off',
            ],
            [
                'label' => 'Database version',
                'value' => self::database_version_words(),
            ],
            [
                'label' => 'Last migration',
                'value' => self::last_migration_words(),
            ],
        ];
        if ( ProFeatures::free_mode() ) {
            $rows[] = [
                'label' => 'Free mode',
                'value' => 'On, paid features off whatever the license',
            ];
        }

        $all_access = LicenseHelper::get_all_access_license();
        if ( null !== $all_access ) {
            $rows[] = [
                'label' => 'All Access license',
                'value' => self::license_words( $all_access ),
            ];
        }
        $pro = LicenseHelper::get_addon_license( LicenseHelper::PRO_CORE_ITEM_ID );
        if ( null !== $pro ) {
            $rows[] = [
                'label' => 'Pro license',
                'value' => self::license_words( $pro ),
            ];
        }

        return [
            'id'    => 'bookster',
            'title' => 'Bookster',
            'rows'  => $rows,
        ];
    }

    private static function database_version_words(): string {
        $stored = (string) get_option( ActDeact::CORE_DB_VERSION, '' );
        if ( '' === $stored ) {
            return 'not set';
        }
        $compare = version_compare( BOOKSTER_VERSION, $stored );
        if ( 0 === $compare ) {
            return $stored . ' · up to date';
        }
        return $stored . ( $compare > 0 ? ' · update pending' : ' · newer than the plugin' );
    }

    /**
     * The slug alone: the stored error message may quote SQL or paths.
     */
    private static function last_migration_words(): string {
        $last  = get_option( Migrations::LAST_OPTION );
        $words = is_string( $last ) && '' !== $last ? $last : 'none';

        $error = get_option( Migrations::ERROR_OPTION );
        if ( is_array( $error ) && isset( $error['slug'] ) && is_scalar( $error['slug'] ) ) {
            $words .= ' · failed at ' . $error['slug'];
        }
        return $words;
    }

    private function booking_setup_section(): array {
        $general = SettingsService::get_instance()->get_public_data()['generalSettings'] ?? [];

        $rows = [
            [
                'label' => 'Time slot step',
                'value' => (int) ( $general['time_slot_step'] ?? 0 ) . ' min',
            ],
            [
                'label' => 'Booking window',
                'value' => 'earliest ' . self::restriction_words( $general['book_restriction_earliest'] ?? null )
                    . ' · latest ' . self::restriction_words( $general['book_restriction_latest'] ?? null ),
            ],
            [
                'label' => 'Buffers',
                'value' => self::buffers_words(),
            ],
            [
                'label' => 'New bookings',
                'value' => BookStatusEnum::APPROVED === SettingsService::get_instance()->get_default_book_status() ? 'approved at once' : 'need approval',
            ],
            [
                'label' => 'Agents',
                'value' => self::count_rows( AgentModel::TABLE, 'activated = 1' ) . ' active',
            ],
            [
                'label' => 'Services',
                'value' => self::count_rows( ServiceModel::TABLE, 'activated = 1' ) . ' active',
            ],
            [
                'label' => 'Upcoming bookings',
                'value' => self::upcoming_range(),
            ],
        ];

        return [
            'id'    => 'booking-setup',
            'title' => 'Booking setup',
            'rows'  => $rows,
        ];
    }

    /**
     * @param mixed $restriction `[unit, amount]` from the general settings.
     */
    private static function restriction_words( $restriction ): string {
        $unit   = is_array( $restriction ) ? (string) ( $restriction[0] ?? '' ) : '';
        $amount = is_array( $restriction ) ? (int) (float) ( $restriction[1] ?? 0 ) : 0;
        if ( 'no_restriction' === $unit || '' === $unit || 0 === $amount ) {
            return 'no limit';
        }
        return $amount . ' ' . $unit;
    }

    private static function buffers_words(): string {
        $with = self::count_rows( ServiceModel::TABLE, 'activated = 1 AND ( buffer_before > 0 OR buffer_after > 0 )' );
        return $with ? 'on (' . $with . ' services)' : 'off';
    }

    /**
     * Counts a Bookster table's rows; `$where` is fixed SQL from this class, never input.
     *
     * @param string $table Without the prefix.
     * @param string $where
     */
    private static function count_rows( string $table, string $where ): int {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}{$table} WHERE {$where}" );
    }

    /**
     * A range, not the count: how busy the site is without its exact numbers. Counts at most the
     * first 10,001 rows, on the indexed site-time column.
     */
    private static function upcoming_range(): string {
        global $wpdb;
        $table = $wpdb->prefix . AppointmentModel::TABLE;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
        $count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ( SELECT 1 FROM {$table} WHERE datetime_start >= %s LIMIT 10001 ) AS upcoming", current_time( 'mysql' ) ) );
        return self::count_range( $count );
    }

    public static function count_range( int $count ): string {
        if ( $count <= 0 ) {
            return 'none';
        }
        foreach ( [ 10, 100, 1000, 10000 ] as $top ) {
            if ( $count <= $top ) {
                return number_format( $top / 10 + ( 10 === $top ? 0 : 1 ) ) . '–' . number_format( $top );
            }
        }
        return 'over 10,000';
    }

    private function payments_section(): array {
        $payment = SettingsService::get_instance()->get_public_data()['paymentSettings'] ?? [];

        return [
            'id'    => 'payments',
            'title' => 'Payments',
            'rows'  => [
                [
                    'label' => 'Currency',
                    'value' => (string) ( $payment['currency'] ?? '' ),
                ],
                [
                    'label' => 'Pay on site',
                    'value' => SettingsService::get_instance()->is_pay_later_enabled() ? 'on' : 'off',
                ],
            ],
        ];
    }

    /**
     * A gateway add-on's Payments row: on or off, live or test mode, keys missing.
     *
     * @param bool $enabled
     * @param bool $live
     * @param bool $has_keys The current mode's keys are filled.
     */
    public static function gateway_words( bool $enabled, bool $live, bool $has_keys ): string {
        if ( ! $enabled ) {
            return 'off';
        }
        return 'on · ' . ( $live ? 'live' : 'test mode' ) . ( $has_keys ? '' : ' · keys missing' );
    }

    private function email_pages_section(): array {
        $notices   = (array) ( EmailSettingsService::get_instance()->get_email_settings()['notifications'] ?? [] );
        $emails_on = count( array_filter( $notices, static fn( $notice ) => ! empty( $notice['enabled'] ) ) );

        $general = SettingsService::get_instance()->get_public_data()['generalSettings'] ?? [];
        $pages   = [
            'Agent'   => ! empty( $general['agent_page_enabled'] ),
            'Service' => ! empty( $general['service_page_enabled'] ),
        ];
        if ( class_exists( '\Bookster_Location\Initialize' ) ) {
            $pages['Location'] = ! empty( $general['location_page_enabled'] );
        }
        $pages_words = [];
        foreach ( $pages as $name => $on ) {
            $pages_words[] = $name . ( $on ? ' on' : ' off' );
        }

        return [
            'id'    => 'email-pages',
            'title' => 'Email & pages',
            'rows'  => [
                [
                    'label' => 'Notifications',
                    'value' => $emails_on . ' of ' . count( $notices ) . ' emails on',
                ],
                [
                    'label' => 'Sending through',
                    'value' => self::mail_words(),
                ],
                [
                    'label' => 'Customer Dashboard',
                    'value' => self::dashboard_page_words(),
                ],
                [
                    'label' => 'Booking pages',
                    'value' => implode( ' · ', $pages_words ),
                ],
            ],
        ];
    }

    private static function active_plugin_folders(): array {
        $active = (array) get_option( 'active_plugins', [] );
        if ( is_multisite() ) {
            $active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', [] ) ) );
        }
        return array_map( static fn( $file ) => dirname( (string) $file ), $active );
    }

    /**
     * @param array<string, string> $known Plugin names by folder.
     * @return string[] Names of the active ones.
     */
    private static function active_known( array $known ): array {
        return array_values( array_intersect_key( $known, array_flip( self::active_plugin_folders() ) ) );
    }

    private static function mail_words(): string {
        $plugins = self::active_known( self::MAIL_PLUGINS );
        if ( $plugins ) {
            return implode( ', ', $plugins );
        }
        // Another plugin may replace the pluggable `wp_mail()` itself.
        $file = ( new \ReflectionFunction( 'wp_mail' ) )->getFileName();
        if ( is_string( $file ) && false === strpos( wp_normalize_path( $file ), '/' . WPINC . '/' ) ) {
            return 'a plugin replaces wp_mail()';
        }
        return 'WordPress mail (no SMTP plugin)';
    }

    private static function dashboard_page_words(): string {
        $page_id = (int) ( SettingsService::get_instance()->get_permissions_settings()['customer_dashboard_page_id'] ?? 0 );
        if ( ! $page_id ) {
            return 'not set';
        }
        $status = get_post_status( $page_id );
        if ( false === $status ) {
            return 'set · page missing';
        }
        return 'publish' === $status ? 'set · published' : 'set · ' . $status;
    }

    private function addons_section(): array {
        $plugins    = get_plugins();
        $all_access = LicenseHelper::has_features( LicenseHelper::get_all_access_license() );

        $rows = [];
        foreach ( AddonData::SUPPORTED_ADDONS as $addon ) {
            if ( AddonStatusEnum::COMING_SOON === $addon['releaseStatus'] ) {
                continue;
            }
            $file = $addon['slug'] . '/' . $addon['slug'] . '.php';
            if ( ! is_plugin_active( $file ) ) {
                continue;
            }

            $version = $plugins[ $file ]['Version'] ?? '?';
            $rows[]  = [
                'label' => $addon['title'],
                'value' => $version . ', ' . self::addon_license_words( $addon, $all_access ),
            ];
        }

        if ( empty( $rows ) ) {
            $rows[] = [
                'label' => 'Active',
                'value' => 'None',
            ];
        }

        return [
            'id'    => 'addons',
            'title' => 'Add-ons',
            'rows'  => $rows,
        ];
    }

    /**
     * @param array $addon      From AddonData::SUPPORTED_ADDONS.
     * @param bool  $all_access An All Access license covers every add-on.
     */
    private static function addon_license_words( array $addon, bool $all_access ): string {
        if ( empty( $addon['eddItemId'] ) ) {
            return 'no license needed';
        }
        if ( $all_access ) {
            return 'All Access';
        }
        $license = LicenseHelper::get_addon_license( $addon['eddItemId'] );
        return null === $license ? 'no license' : self::license_words( $license );
    }

    /**
     * Status and expiry only: the masked key stays out too.
     *
     * @param array $license From LicenseHelper.
     */
    private static function license_words( array $license ): string {
        $words = 'license ' . $license['status'];
        if ( ! empty( $license['expiry_date'] ) ) {
            $words .= 'lifetime' === $license['expiry_date'] ? ', lifetime' : ', expires ' . $license['expiry_date'];
        }
        return $words;
    }

    private function wordpress_section( bool $loopback ): array {
        $structure = (string) get_option( 'permalink_structure' );

        $rows = [
            [
                'label' => 'Version',
                'value' => get_bloginfo( 'version' ),
            ],
            [
                'label' => 'Language',
                'value' => get_locale(),
            ],
            [
                'label' => 'Timezone',
                'value' => wp_timezone_string(),
            ],
            [
                'label' => 'Multisite',
                'value' => is_multisite(),
            ],
            [
                'label' => 'Debug mode',
                'value' => defined( 'WP_DEBUG' ) && WP_DEBUG,
            ],
            [
                'label' => 'WP-Cron off',
                'value' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
            ],
            [
                'label' => 'Site time / server time',
                'value' => self::time_words(),
            ],
            [
                'label' => 'Permalinks',
                'value' => '' === $structure ? 'plain' : $structure,
            ],
        ];
        if ( $loopback ) {
            $rows[] = [
                'label' => 'REST API from the server',
                'value' => self::rest_words(),
            ];
        }

        return [
            'id'    => 'wordpress',
            'title' => 'WordPress',
            'rows'  => $rows,
        ];
    }

    /**
     * WordPress keeps PHP on UTC and converts to the site timezone itself: a plugin that changes PHP's
     * timezone, or a database clock that drifts from PHP's, shifts booking times.
     */
    private static function time_words(): string {
        global $wpdb;

        $words  = wp_date( 'H:i' ) . ' / ' . gmdate( 'H:i' ) . ' UTC';
        $issues = [];

        $php_zone = date_default_timezone_get();
        if ( 'UTC' !== $php_zone ) {
            $issues[] = 'PHP timezone is ' . $php_zone;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $db_now = $wpdb->get_var( 'SELECT UTC_TIMESTAMP()' );
        $drift  = is_string( $db_now ) ? abs( strtotime( $db_now . ' UTC' ) - time() ) : 0;
        if ( $drift > 2 * MINUTE_IN_SECONDS ) {
            $issues[] = 'database clock ' . round( $drift / MINUTE_IN_SECONDS ) . ' min off';
        }

        return $words . ' · ' . ( $issues ? 'mismatch: ' . implode( ', ', $issues ) : 'match' );
    }

    /**
     * One request to Bookster's REST namespace, as a visitor. Only the status goes out: an error
     * message can hold the host name.
     */
    private static function rest_words(): string {
        $response = wp_remote_get(
            rest_url( 'bookster/v1' ),
            [
                'timeout'   => 3,
                // phpcs:ignore WordPress.WP.AlternativeFunctions -- the filter WordPress's own loopback checks use.
                'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
            ]
        );
        if ( is_wp_error( $response ) ) {
            return false !== stripos( $response->get_error_message(), 'timed out' ) ? 'not reachable (timed out)' : 'not reachable (request failed)';
        }
        $code = (int) wp_remote_retrieve_response_code( $response );
        return 200 === $code ? 'reachable' : 'not reachable (HTTP ' . $code . ')';
    }


    private function server_section(): array {
        global $wpdb;

        // `db_version()` drops the MariaDB name; `db_server_info()` keeps it.
        $database = (string) $wpdb->db_server_info();

        return [
            'id'    => 'server',
            'title' => 'Server',
            'rows'  => [
                [
                    'label' => 'PHP',
                    'value' => PHP_VERSION,
                ],
                [
                    'label' => 'Database',
                    'value' => $database,
                ],
                [
                    'label' => 'Memory limit',
                    'value' => (string) ini_get( 'memory_limit' ),
                ],
                [
                    'label' => 'WordPress memory limit',
                    'value' => defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : '',
                ],
                [
                    'label' => 'Max execution time',
                    'value' => (string) ini_get( 'max_execution_time' ),
                ],
                [
                    'label' => 'Object cache',
                    'value' => self::object_cache_words(),
                ],
                [
                    'label' => 'Page cache',
                    'value' => self::page_cache_words(),
                ],
                [
                    'label' => 'group_concat_max_len',
                    'value' => self::group_concat_words(),
                ],
            ],
        ];
    }

    private static function object_cache_words(): string {
        if ( ! wp_using_ext_object_cache() ) {
            return 'none';
        }
        if ( ! function_exists( 'get_dropins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $dropin = get_dropins()['object-cache.php']['Name'] ?? '';
        return '' === $dropin ? 'on (drop-in)' : 'on (' . $dropin . ')';
    }

    private static function page_cache_words(): string {
        $plugins = self::active_known( self::PAGE_CACHE_PLUGINS );
        if ( $plugins ) {
            return implode( ', ', $plugins );
        }
        // A host's own cache (WP Engine, Kinsta…) often shows only as the advanced-cache drop-in.
        if ( defined( 'WP_CACHE' ) && WP_CACHE && file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ) ) {
            return 'on (advanced-cache drop-in)';
        }
        return 'none';
    }

    private static function group_concat_words(): string {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $length = $wpdb->get_var( 'SELECT @@SESSION.group_concat_max_len' );
        if ( ! is_numeric( $length ) ) {
            return 'unknown';
        }
        $words = number_format( (int) $length );
        // Only MariaDB cuts JSON aggregates at this length; MySQL ignores it for them.
        $mariadb = false !== stripos( (string) $wpdb->db_server_info(), 'mariadb' );
        return $mariadb && (int) $length < self::GROUP_CONCAT_LOW ? $words . ' · low' : $words;
    }

    private function theme_section(): array {
        $theme  = wp_get_theme();
        $rows   = [
            [
                'label' => 'Name',
                'value' => $theme->get( 'Name' ),
            ],
            [
                'label' => 'Version',
                'value' => $theme->get( 'Version' ),
            ],
            [
                'label' => 'Block theme',
                'value' => wp_is_block_theme(),
            ],
        ];
        $parent = $theme->parent();
        if ( $parent ) {
            $rows[] = [
                'label' => 'Parent theme',
                'value' => $parent->get( 'Name' ) . ' ' . $parent->get( 'Version' ),
            ];
        }

        return [
            'id'    => 'theme',
            'title' => 'Theme',
            'rows'  => $rows,
        ];
    }

    private function plugins_section(): array {
        $plugins = get_plugins();
        $active  = (array) get_option( 'active_plugins', [] );
        if ( is_multisite() ) {
            $active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', [] ) ) );
        }

        $rows = [];
        foreach ( array_unique( $active ) as $file ) {
            if ( ! isset( $plugins[ $file ] ) ) {
                continue;
            }
            $rows[] = [
                'label' => $plugins[ $file ]['Name'],
                'value' => $plugins[ $file ]['Version'],
            ];
        }
        usort( $rows, static fn( $a, $b ) => strcasecmp( $a['label'], $b['label'] ) );

        return [
            'id'    => 'plugins',
            'title' => 'Active plugins (' . count( $rows ) . ')',
            'rows'  => $rows,
        ];
    }
}
