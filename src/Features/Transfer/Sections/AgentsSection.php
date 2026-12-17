<?php
namespace Bookster\Features\Transfer\Sections;

use Bookster\Engine\Tasks\ImageUploadTask;
use Bookster\Features\Logger;
use Bookster\Features\Transfer\IdMap;
use Bookster\Features\Transfer\Rows;
use Bookster\Features\Transfer\SectionResult;
use Bookster\Features\Utils\ArrayUtils;
use Bookster\Features\Transfer\TransferSection;
use Bookster\Features\Utils\SingletonTrait;
use Bookster\Services\AgentsService;
use Bookster\Services\AvailableAgentServiceService;
use Bookster\Services\CleanService;

/**
 * Agents with schedules and the services they offer.
 *
 * WP user links and agent meta (Google tokens, notifications) belong to the source site.
 * Exports from before v3.4 carry the job title as `tagline`.
 * Import skips an agent whose email already exists, except a demo agent a clean kept (CleanService::kept_ids()),
 * which a demo import updates. A skipped agent's ref maps to the existing agent. Callers keep agents out on the Free plan.
 *
 * @method static AgentsSection get_instance()
 */
class AgentsSection implements TransferSection {
    use SingletonTrait;

    public const AGENT_KEYS = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'activated',
        'visibility',
        'priority',
        'weekly_schedule_enabled',
        'weekly_schedule',
        'dayoff_schedule_enabled',
        'dayoff_schedule',
        'job_title',
        'bio',
        'tags',
        'badges',
        'highlights',
        'social_links',
    ];

    private const IMAGE_COLUMNS = [
        'transient_avatar_url'   => 'avatar_id',
        'transient_gallery_urls' => 'gallery_ids',
    ];

    public function key(): string {
        return 'agents';
    }

    public function is_available(): bool {
        return true;
    }

    public function export(): array {
        $agents = array_map(
            function ( $agent ) {
                $data                             = Rows::read( $agent, array_merge( [ 'agent_id' ], self::AGENT_KEYS ) );
                $data['transient_avatar_url']     = Rows::attachment_url( $agent->avatar_id );
                $data['transient_gallery_urls']   = Rows::attachment_urls( $agent->gallery_ids );
                $data['available_agent_services'] = array_map(
                    function ( $link ) {
                        return $link->to_array();
                    },
                    $agent->available_agent_services
                );
                return $data;
            },
            AgentsService::get_instance()->find_where_with_info( [] )
        );

        return self::shape( $agents );
    }

    /**
     * @param  array[] $agents Agent rows with `available_agent_services`.
     * @return array[]
     */
    public static function shape( array $agents ): array {
        return array_map(
            function ( $agent ) {
                $available = [];
                foreach ( $agent['available_agent_services'] ?? [] as $link ) {
                    if ( empty( $link['service_id'] ) ) {
                        continue;
                    }
                    $available[] = [
                        'service'   => (int) $link['service_id'],
                        'available' => (bool) $link['available'],
                    ];
                }

                $row = [ 'ref' => (int) $agent['agent_id'] ]
                    + ArrayUtils::pick( $agent, self::AGENT_KEYS )
                    + [
                        'transient_avatar_url' => $agent['transient_avatar_url'] ?? '',
                        'available_services'   => $available,
                    ];
                if ( ! empty( $agent['transient_gallery_urls'] ) ) {
                    $row['transient_gallery_urls'] = $agent['transient_gallery_urls'];
                }
                return $row;
            },
            $agents
        );
    }

    public function import( array $data, IdMap $map, bool $as_demo_data ): SectionResult {
        $result = new SectionResult();
        if ( empty( $data ) ) {
            return $result;
        }
        $agents_service = AgentsService::get_instance();
        $links_service  = AvailableAgentServiceService::get_instance();
        $created_agents = [];
        $image_url_map  = [];
        $clean          = CleanService::get_instance();
        $kept_agents    = $as_demo_data ? $clean->kept_ids( 'agents' ) : [];

        foreach ( array_values( $data ) as $i => $agent_data ) {
            $label  = Rows::label( $agent_data, 'Agent', $i, 'email' );
            $errors = self::validate_agent( $agent_data );
            if ( ! empty( $errors ) ) {
                $result->skip( $label, implode( ' ', $errors ) );
                continue;
            }

            try {
                $existing = $agents_service->find_where( [ 'email' => $agent_data['email'] ] );
                $kept_id  = ! empty( $existing ) && in_array( (int) $existing[0]->agent_id, $kept_agents, true ) ? (int) $existing[0]->agent_id : null;
                if ( ! empty( $existing ) && null === $kept_id ) {
                    $result->skip( $label, 'An agent with this email already exists.' );
                    self::link_skipped_agent( (int) $existing[0]->agent_id, $agent_data, $map, $label, $result );
                    // Later sections' links to this agent (locations, coupons, field rules, auto-select) go to the existing one.
                    if ( isset( $agent_data['ref'] ) ) {
                        $map->set( IdMap::AGENT, $agent_data['ref'], (int) $existing[0]->agent_id );
                    }
                    continue;
                }

                list( $attributes, $dropped ) = self::prepare_agent( $agent_data, $map );
                $links                        = $attributes['available_agent_services'] ?? [];
                unset( $attributes['available_agent_services'] );

                if ( null === $kept_id ) {
                    $saved = $agents_service->insert( $attributes, true );
                } else {
                    // The clean turned it off; an inserted agent is on by the column default.
                    $saved = $agents_service->update( $kept_id, $attributes + [ 'activated' => true ] );
                    $clean->release_kept( 'agents', $kept_id );
                }
                $result->add_imported( IdMap::AGENT, $saved->agent_id );
                if ( isset( $agent_data['ref'] ) ) {
                    $map->set( IdMap::AGENT, $agent_data['ref'], $saved->agent_id );
                }
            } catch ( \Exception $e ) {
                Logger::log_throwable( $e );
                $result->skip( $label, $e->getMessage() );
                continue;
            }//end try

            // The agent exists from here on, so a failure below is a warning, not a skip.
            try {
                $links_service->update_by_agent( $saved->agent_id, $links );
                if ( $dropped > 0 ) {
                    $result->warn( $label, sprintf( '%d service link(s) dropped: the service was not imported.', $dropped ) );
                }
            } catch ( \Exception $e ) {
                Logger::log_throwable( $e );
                $result->warn( $label, 'Service links not saved: ' . $e->getMessage() );
            }

            $created_agents[] = $saved;
            $uploads          = Rows::image_uploads( $agent_data, self::IMAGE_COLUMNS );
            if ( ! empty( $uploads ) ) {
                $image_url_map[ $saved->agent_id ] = $uploads;
            }
        }//end foreach

        if ( $as_demo_data && ! empty( $result->created( IdMap::AGENT ) ) ) {
            $clean->mark_imported_agents( $result->created( IdMap::AGENT ) );
        }

        ImageUploadTask::get_instance()->dispatch_upload_covers( $created_agents, $image_url_map, 'agent', $as_demo_data );

        return $result;
    }

    /**
     * A service is offered unless a link says otherwise, so without its links a skipped agent would offer every
     * imported service. Only links to imported services are written; the agent's other links stay.
     *
     * @param int           $agent_id   The existing agent.
     * @param array         $agent_data The file's row for it.
     * @param IdMap         $map
     * @param string        $label
     * @param SectionResult $result
     */
    private static function link_skipped_agent( int $agent_id, array $agent_data, IdMap $map, string $label, SectionResult $result ): void {
        list( $attributes, $dropped ) = self::prepare_agent( $agent_data, $map );
        try {
            AvailableAgentServiceService::get_instance()->update_by_agent( $agent_id, $attributes['available_agent_services'] ?? [] );
            if ( $dropped > 0 ) {
                $result->warn( $label, sprintf( '%d service link(s) dropped: the service was not imported.', $dropped ) );
            }
        } catch ( \Exception $e ) {
            Logger::log_throwable( $e );
            $result->warn( $label, 'Service links not saved: ' . $e->getMessage() );
        }
    }

    /**
     * Attributes for AgentsService::insert(), with service links pointed at the target's services.
     *
     * @param  array $row A valid agent row.
     * @param  IdMap $map
     * @return array{0: array, 1: int} Attributes, and how many service links had no target.
     */
    public static function prepare_agent( array $row, IdMap $map ): array {
        $attributes = ArrayUtils::pick( $row, self::AGENT_KEYS );
        if ( ! isset( $attributes['job_title'] ) && isset( $row['tagline'] ) ) {
            $attributes['job_title'] = $row['tagline'];
        }
        $links   = [];
        $dropped = 0;
        foreach ( $row['available_services'] ?? [] as $link ) {
            $service_id = $map->get( IdMap::SERVICE, $link['service'] ?? null );
            if ( null === $service_id ) {
                ++$dropped;
                continue;
            }
            $links[] = [
                'service_id' => $service_id,
                'available'  => ! empty( $link['available'] ),
            ];
        }

        if ( ! empty( $links ) ) {
            $attributes['available_agent_services'] = $links;
        }
        return [ $attributes, $dropped ];
    }

    /**
     * @param  mixed $agent
     * @return string[]
     */
    public static function validate_agent( $agent ): array {
        if ( ! is_array( $agent ) ) {
            return [ 'must be an object.' ];
        }

        $errors = [];
        if ( empty( $agent['first_name'] ) || ! is_string( $agent['first_name'] ) ) {
            $errors[] = 'needs a first name.';
        }
        if ( empty( $agent['email'] ) || ! is_string( $agent['email'] ) || false === filter_var( $agent['email'], FILTER_VALIDATE_EMAIL ) ) {
            $errors[] = 'needs a valid email.';
        }
        foreach ( [ 'last_name', 'phone', 'job_title', 'tagline', 'bio' ] as $key ) {
            if ( isset( $agent[ $key ] ) && ! is_string( $agent[ $key ] ) ) {
                $errors[] = "$key must be text.";
            }
        }
        foreach ( [ 'activated', 'weekly_schedule_enabled', 'dayoff_schedule_enabled' ] as $key ) {
            if ( isset( $agent[ $key ] ) && ! is_bool( $agent[ $key ] ) ) {
                $errors[] = "$key must be true or false.";
            }
        }
        if ( isset( $agent['visibility'] ) && ! in_array( $agent['visibility'], [ 'public', 'private' ], true ) ) {
            $errors[] = 'visibility must be public or private.';
        }
        foreach ( [ 'weekly_schedule', 'dayoff_schedule', 'tags', 'badges', 'highlights', 'social_links', 'available_services' ] as $key ) {
            if ( isset( $agent[ $key ] ) && ! is_array( $agent[ $key ] ) ) {
                $errors[] = "$key must be a list or an object.";
            }
        }
        foreach ( $agent['available_services'] ?? [] as $link ) {
            if ( ! is_array( $link ) ) {
                $errors[] = 'available_services must hold objects.';
                break;
            }
        }
        // Checked only when in use, as the slot engine reads them.
        if ( ! empty( $agent['weekly_schedule_enabled'] ) && is_array( $agent['weekly_schedule'] ?? null ) ) {
            $errors = array_merge( $errors, Rows::schedule_errors( $agent['weekly_schedule'], 'weekly_schedule', 'schedule' ) );
        }
        if ( ! empty( $agent['dayoff_schedule_enabled'] ) && is_array( $agent['dayoff_schedule'] ?? null ) ) {
            $errors = array_merge( $errors, Rows::schedule_errors( $agent['dayoff_schedule'], 'dayoff_schedule', 'dayoff' ) );
        }

        return array_merge(
            $errors,
            Rows::validate_url_field( $agent, 'transient_avatar_url' ),
            Rows::validate_url_list_field( $agent, 'transient_gallery_urls' )
        );
    }
}
