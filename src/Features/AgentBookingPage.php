<?php
namespace Bookster\Features;

use Bookster\Features\RecordPages\RecordPage;

/**
 * Agent Booking Page — one `bookster_agent` page per agent.
 *
 * @method static AgentBookingPage get_instance()
 */
class AgentBookingPage extends RecordPage {

    const POST_TYPE     = 'bookster_agent';
    const AGENT_ID_META = '_bookster_agent_id';

    public function type(): string {
        return 'agent';
    }

    public function post_type(): string {
        return self::POST_TYPE;
    }

    public function id_meta(): string {
        return self::AGENT_ID_META;
    }

    protected function context_key(): string {
        return 'bookster/agentId';
    }

    protected function block_template_file(): string {
        return BOOKSTER_PLUGIN_PATH . 'templates/block-templates/single-bookster_agent.html';
    }

    protected function classic_template_file(): string {
        return BOOKSTER_PLUGIN_PATH . 'templates/classic-templates/single-bookster_agent.php';
    }

    protected function labels(): array {
        return [
            'name'                 => __( 'Agent Booking Pages', 'bookster' ),
            'singular_name'        => __( 'Agent Booking Page', 'bookster' ),
            'template_title'       => __( 'Single Agent Booking Page', 'bookster' ),
            'template_description' => __( 'Displays an individual agent\'s booking page.', 'bookster' ),
        ];
    }

    /**
     * Null if no published or draft page exists for this agent.
     *
     * @param int $agent_id
     */
    public static function get_agent_page_url( int $agent_id ): ?string {
        return self::get_instance()->url( $agent_id );
    }

    /** The first published agent page (free-tier fallback). */
    public static function get_first_agent_page_url(): ?string {
        return self::get_instance()->first_url();
    }

    /**
     * @param string $post_status `any` for the admin; `publish` for links visitors follow.
     * @return array<int, string> Agent id → pretty URL.
     */
    public static function get_all_agent_page_urls( string $post_status = 'any' ): array {
        return self::get_instance()->urls( $post_status );
    }
}
