<?php
namespace Bookster\Features;

use Bookster\Features\Utils\SingletonTrait;
use Bookster\Models\AgentModel;

/**
 * Sync Bookster agent records with bookster_agent CPT posts.
 *
 * @method static AgentPageSync get_instance()
 */
class AgentPageSync {
    use SingletonTrait;

    protected function __construct() {
        add_action( 'bookster_after_insert_agent', [ $this, 'on_agent_saved' ] );
        add_action( 'bookster_after_update_agent', [ $this, 'on_agent_saved' ] );
        add_action( 'bookster_after_delete_agent', [ $this, 'on_agent_deleted' ] );
        add_action( 'bookster_after_update_agents_bulk', [ $this, 'on_agents_bulk_updated' ], 10, 2 );
        add_action( 'bookster_record_page_enabled', [ $this, 'on_page_type_enabled' ] );
    }

    public function on_agent_saved( AgentModel $agent ) {
        AgentBookingPage::get_instance()->sync_page(
            $agent->agent_id,
            $agent->first_name . ' ' . $agent->last_name,
            self::post_status( (bool) $agent->activated, (string) $agent->visibility )
        );
    }

    public function on_agent_deleted( int $agent_id ) {
        AgentBookingPage::get_instance()->delete_page( $agent_id );
    }

    /**
     * Handle bulk activate/deactivate — update CPT post status for each agent.
     *
     * @param array $ids  Agent IDs.
     * @param array $data Updated fields.
     */
    public function on_agents_bulk_updated( array $ids, array $data ) {
        if ( ! isset( $data['activated'] ) && ! isset( $data['visibility'] ) ) {
            return;
        }
        foreach ( $ids as $agent_id ) {
            $agent = AgentModel::find( (int) $agent_id );
            if ( $agent ) {
                AgentBookingPage::get_instance()->set_page_status( (int) $agent_id, self::post_status( (bool) $agent->activated, (string) $agent->visibility ) );
            }
        }
    }

    /**
     * A booking page is public only for an agent customers can book.
     *
     * @param bool   $activated
     * @param string $visibility
     * @return string
     */
    private static function post_status( bool $activated, string $visibility ): string {
        return $activated && 'public' === $visibility ? 'publish' : 'draft';
    }

    public function on_page_type_enabled( string $type ) {
        if ( 'agent' === $type ) {
            $this->backfill_existing_agents();
        }
    }

    /** Create CPT posts for any existing agents that don't have one yet. */
    public function backfill_existing_agents() {
        global $wpdb;
        $agent_table = AgentModel::get_tablename();
        $agents      = $wpdb->get_results( "SELECT agent_id, first_name, last_name, activated, visibility FROM {$agent_table}" );// phpcs:ignore WordPress.DB

        $records = [];
        foreach ( $agents as $row ) {
            $records[ (int) $row->agent_id ] = [
                'title'       => $row->first_name . ' ' . $row->last_name,
                'post_status' => self::post_status( (bool) $row->activated, (string) $row->visibility ),
            ];
        }
        AgentBookingPage::get_instance()->backfill( $records );
    }
}
