<?php
namespace Bookster\Services;

use Bookster\Features\Notice\Data\Variables;
use Bookster\Features\Logger;
use Bookster\Features\License\ProFeatures;

use Bookster\Services\SettingsService;
use Bookster\Services\AgentsService;
use Bookster\Services\CustomersService;
use Bookster\Services\Records\AgentRecordsService;
use Bookster\Services\Records\ServiceRecordsService;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Features\Scripts\ScriptName;
use Bookster\Controllers\BaseRestController;
use Bookster\Controllers\SetupWizardController;
use Bookster\Engine\BEPages\AgentPage;
use Bookster\Engine\BEPages\ManagerPage;
use Bookster\Services\AdminNoticeService;
use Bookster\Services\OrderGuardService;
use Bookster\Features\AgentBookingPage;
use Bookster\Features\RecordPages\RecordPage;
use Bookster\Features\RecordPages\ServicePage;
use Bookster\Features\Gates\Entitlements;
use Bookster\Features\Record\RecordTypes;
use Bookster\Features\Gates\Gates;
use Bookster\Features\Addons\AddonGate;
use Bookster\Features\Auth\Caps;
use Bookster\Features\Auth\PublicScope;

/**
 * Localize Service
 *
 * @method static LocalizeService get_instance()
 */
class LocalizeService extends BaseService {
    use SingletonTrait;

    const VAR_PUBLIC_DATA  = 'booksterPublicData';
    const VAR_MANAGER_DATA = 'booksterManagerData';
    const VAR_META         = 'booksterMeta';
    const VAR_ADDONS       = 'booksterAddons';
    const VAR_SERVICES     = 'booksterServices';
    const VAR_AGENTS       = 'booksterAgents';

    /** @var array save js variable name */
    private $localized = [];

    /** @var AuthService */
    private $auth_service;
    /** @var SettingsService */
    private $settings_service;
    /** @var AddonsService */
    private $addons_service;
    /** @var AgentsService */
    private $agents_service;
    /** @var CustomersService */
    private $customers_service;
    /** @var AppointmentsService */
    private $appointments_service;
    /** @var AdminNoticeService */
    private $admin_notice_service;
    /** @var AgentRecordsService */
    private $agent_records_service;
    /** @var ServiceRecordsService */
    private $service_records_service;

    protected function __construct() {
        $this->auth_service            = AuthService::get_instance();
        $this->settings_service        = SettingsService::get_instance();
        $this->addons_service          = AddonsService::get_instance();
        $this->agents_service          = AgentsService::get_instance();
        $this->customers_service       = CustomersService::get_instance();
        $this->appointments_service    = AppointmentsService::get_instance();
        $this->admin_notice_service    = AdminNoticeService::get_instance();
        $this->agent_records_service   = AgentRecordsService::get_instance();
        $this->service_records_service = ServiceRecordsService::get_instance();
    }

    public function localize_public_data() {
        if ( in_array( self::VAR_PUBLIC_DATA, $this->localized, true ) ) {
            return;
        }
        $this->localized = array_merge( $this->localized, [ self::VAR_PUBLIC_DATA ] );

        wp_localize_script(
            ScriptName::CLASSIC_SCRIPT_LIBS,
            self::VAR_PUBLIC_DATA,
            $this->settings_service->get_public_data()
        );
    }

    public function localize_manager_data() {
        if ( in_array( self::VAR_MANAGER_DATA, $this->localized, true ) ) {
            return;
        }
        $this->localized = array_merge( $this->localized, [ self::VAR_MANAGER_DATA ] );

        wp_localize_script(
            ScriptName::CLASSIC_SCRIPT_LIBS,
            self::VAR_MANAGER_DATA,
            $this->settings_service->get_manager_data()
        );
    }

    /**
     * Manager data holds gateway and SMS secrets; any author can open the editor, so they get only
     * what the block previews read.
     */
    public function localize_editor_manager_data() {
        if ( current_user_can( Caps::MANAGE_SHOP_SETTINGS_CAP ) ) {
            $this->localize_manager_data();
            return;
        }
        if ( in_array( self::VAR_MANAGER_DATA, $this->localized, true ) ) {
            return;
        }
        $this->localized = array_merge( $this->localized, [ self::VAR_MANAGER_DATA ] );

        wp_localize_script(
            ScriptName::CLASSIC_SCRIPT_LIBS,
            self::VAR_MANAGER_DATA,
            [ 'customizeSettings' => $this->settings_service->get_manager_data()['customizeSettings'] ]
        );
    }

    /**
     * Ref prefixes add-ons registered, so search boxes read them (`recordPrefixes()` in recordCode.ts).
     *
     * @return array<string, string> Prefix => record type.
     */
    private function added_record_prefixes(): array {
        $prefixes = [];
        foreach ( RecordTypes::with_prefix() as $type ) {
            if ( ! in_array( $type, [ RecordTypes::BOOKING, RecordTypes::ORDER ], true ) ) {
                $prefixes[ (string) RecordTypes::prefix_of( $type ) ] = $type;
            }
        }
        return $prefixes;
    }

    public function localize_meta() {
        if ( in_array( self::VAR_META, $this->localized, true ) ) {
            return;
        }
        $this->localized = array_merge( $this->localized, [ self::VAR_META ] );
        $agent_model     = $this->auth_service->get_agent_record_of_current_user();
        $customer_model  = $this->auth_service->get_customer_record_of_current_user();

        $customer_dashboard_page_id = $this->settings_service->get_permissions_settings()['customer_dashboard_page_id'];
        $bookster_meta              = [
            'restPath'        => [
                'root'  => esc_url_raw( rest_url() ),
                'base'  => BaseRestController::REST_NAMESPACE,
                'nonce' => wp_create_nonce( 'wp_rest' ),
            ],
            'wpPath'          => [
                'lossPasswordUrl' => wp_lostpassword_url(),
                'registerUrl'     => get_option( 'users_can_register' ) ? wp_registration_url() : null,
                'logoutUrl'       => str_replace( '&amp;', '&', wp_logout_url() ),
                'adminUrl'        => admin_url(),
                'managerAppUrl'   => admin_url( 'admin.php?page=' . ManagerPage::MENU_SLUG ),
                'agentAppUrl'     => admin_url( 'admin.php?page=' . AgentPage::MENU_SLUG ),
                'userProfileUrl'  => admin_url( 'user-edit.php' ),
                'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
                'siteUrl'         => site_url(),
                'homeUrl'         => home_url(),
            ],
            'appPath'         => [
                'bookster' => [
                    'base'   => BOOKSTER_PLUGIN_URL . 'assets/dist/bookster',
                    'assets' => BOOKSTER_PLUGIN_URL . 'assets',
                ],
            ],

            'auth'            => [
                'wpUserInfo'     => $this->auth_service->get_wp_user_info(),
                'agentRecord'    => null !== $agent_model ? $agent_model->to_array() : null,
                'customerRecord' => null !== $customer_model ? $customer_model->to_array() : null,
            ],
            'pages'           => [
                'customerDashboardUrl' => null !== $customer_dashboard_page_id ? get_permalink( $customer_dashboard_page_id ) : site_url(),
                'agentBookingPageUrl'  => null !== $agent_model
                    ? AgentBookingPage::get_agent_page_url( $agent_model->agent_id )
                    : AgentBookingPage::get_first_agent_page_url(),
                'agentBookingPageUrls' => AgentBookingPage::get_all_agent_page_urls( 'publish' ),
                'servicePageUrls'      => ServicePage::get_instance()->urls( 'publish' ),
                'recordPageTypes'      => array_map( fn( $page ) => $page->type(), RecordPage::all() ),
            ],
            'meta'            => [
                'siteTitle'        => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
                'isRtl'            => is_rtl(),
                // Polylang and WPML set it to the page's language.
                'locale'           => determine_locale(),
                'showWizardNotice' => $this->settings_service->should_show_setup_wizard_notice(),
                'wizardCaps'       => SetupWizardController::wizard_caps(),
                'licenseIssues'    => $this->admin_notice_service->get_license_issues(),
                'stoppedAddons'    => is_admin() ? AddonGate::names( AddonGate::stopped( AddonGate::active_versions(), BOOKSTER_VERSION ) ) : [],
            ],
            'features'        => $this->settings_service->get_core_features(),
            // Admin and agent screens read gates; public pages get yes/no answers for their own features only.
            'gates'           => is_admin() ? Gates::all() : [],
            'entitlements'    => Entitlements::answers( is_admin() ? array_keys( Entitlements::PLANS ) : Entitlements::PUBLIC_FEATURES ),
            // Add-ons register policies with `bookster_order_policies`; orderScope() reads them.
            'orderPolicies'   => OrderGuardService::get_instance()->policies(),
            'notice'          => $this->notice_registry(),
            // Notifications shows its Reminders tab only for a reminder add-on that registers with it.
            'noticeReminders' => \Bookster\Features\Notice\NoticeReminders::is_available(),
            'recordPrefixes'  => $this->added_record_prefixes(),
        ];

        // Backward compatibility. Remove in v3.2
        $bookster_meta['recordLabels']    = $bookster_meta['features']['brand']['recordLabels'];
        $bookster_meta['meta']['logoUrl'] = $bookster_meta['features']['brand']['logoUrl'];

        wp_localize_script(
            ScriptName::CLASSIC_SCRIPT_LIBS,
            self::VAR_META,
            apply_filters( 'bookster_meta', $bookster_meta )
        );
    }

    /**
     * The notice registry for the manager app's tag lists; null elsewhere, which never reads it.
     */
    private function notice_registry(): ?array {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads which admin page this is.
        if ( ! is_admin() || ManagerPage::MENU_SLUG !== sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ) ) {
            return null;
        }
        try {
            return Variables::export();
        } catch ( \Throwable $ex ) {
            // An add-on's broken filter must not take down the manager app.
            Logger::log_throwable( $ex );
            return null;
        }
    }

    /**
     * Services grouped by category — `booksterServices`.
     * Staff also get inactive services (rendered as read-only in the UI).
     */
    public function localize_services() {
        if ( in_array( self::VAR_SERVICES, $this->localized, true ) ) {
            return;
        }
        $this->localized = array_merge( $this->localized, [ self::VAR_SERVICES ] );

        // Lists hand their row to the drawer as its cached record, so rows carry the drawer's `page_url` too.
        $categories = array_map(
            function( $category ) {
                $category['services'] = ServicePage::get_instance()->with_page_urls( $category['services'] ?? [], 'service_id' );
                return $category;
            },
            PublicScope::services_by_category( $this->service_records_service->get_services_by_category() )
        );
        wp_localize_script(
            ScriptName::CLASSIC_SCRIPT_LIBS,
            self::VAR_SERVICES,
            $categories
        );
    }

    /**
     * Agents — `booksterAgents`.
     * Staff also get inactive agents (rendered as read-only in the UI).
     */
    public function localize_agents() {
        if ( in_array( self::VAR_AGENTS, $this->localized, true ) ) {
            return;
        }
        $this->localized = array_merge( $this->localized, [ self::VAR_AGENTS ] );

        $data = PublicScope::agents(
            array_map(
                function( $agent ) {
                    return $agent->to_array();
                },
                $this->agent_records_service->get_all_agents()
            )
        );

        wp_localize_script(
            ScriptName::CLASSIC_SCRIPT_LIBS,
            self::VAR_AGENTS,
            AgentBookingPage::get_instance()->with_page_urls( $data, 'agent_id' )
        );
    }

    public function localize_addons() {
        if ( in_array( self::VAR_ADDONS, $this->localized, true ) ) {
            return;
        }
        $this->localized = array_merge( $this->localized, [ self::VAR_ADDONS ] );

        wp_localize_script(
            ScriptName::CLASSIC_SCRIPT_LIBS,
            self::VAR_ADDONS,
            [
                'booksterPro' => $this->addons_service->get_bookster_pro_info(),
                'addonInfos'  => $this->addons_service->get_addon_infos(),
                'freeMode'    => ProFeatures::free_mode(),
            ]
        );
    }
}
