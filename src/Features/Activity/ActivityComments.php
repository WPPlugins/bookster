<?php
namespace Bookster\Features\Activity;

use Bookster\Features\Errors\ForbiddenException;
use Bookster\Features\Errors\InvalidArgumentException;
use Bookster\Features\Errors\NotFoundException;
use Bookster\Features\Runs\ActorType;

/**
 * Staff comments on a record: activity rows that only staff read. A comment is deleted, never edited,
 * and its delete leaves a row saying so.
 */
class ActivityComments {

    public const MAX_LENGTH = 2000;

    /**
     * @param string $type    appointment | order.
     * @param int    $id
     * @param string $text
     * @param int    $user_id The author.
     * @return int The comment's id.
     * @throws InvalidArgumentException For an empty or too long comment.
     */
    public static function add( string $type, int $id, string $text, int $user_id ): int {
        $text = trim( sanitize_textarea_field( $text ) );
        if ( '' === $text ) {
            throw new InvalidArgumentException( esc_html__( 'Write a comment first.', 'bookster' ) );
        }
        if ( mb_strlen( $text ) > self::MAX_LENGTH ) {
            /* translators: %d: most characters a comment may have */
            throw new InvalidArgumentException( esc_html( sprintf( __( 'A comment can have at most %d characters.', 'bookster' ), self::MAX_LENGTH ) ) );
        }
        return ActivityStore::insert(
            $type,
            $id,
            ActorType::STAFF,
            $user_id,
            ActivityEvents::COMMENT_ADDED,
            [
                'text' => $text,
                'role' => ActivityWriter::role_of( $user_id ),
            ]
        );
    }

    /**
     * Only its author or a manager deletes a comment.
     *
     * @param int        $comment_id
     * @param int        $user_id    Who deletes it.
     * @param bool       $is_manager
     * @param array|null $comment    The comment row, when the caller read it already.
     * @throws NotFoundException When no comment has this id.
     * @throws ForbiddenException For someone else's comment, deleted by someone who isn't a manager.
     */
    public static function delete( int $comment_id, int $user_id, bool $is_manager, ?array $comment = null ): void {
        $comment = $comment ?? self::find( $comment_id );
        $author  = (int) $comment['actor_id'];
        if ( ! $is_manager && $author !== $user_id ) {
            throw new ForbiddenException( esc_html__( 'You can delete only your own comments.', 'bookster' ) );
        }
        if ( ! ActivityStore::delete( $comment_id ) ) {
            // Deleted by another request a moment ago: it leaves one line, not two.
            throw new NotFoundException( 'Comment Not Found', 'comment', $comment_id );
        }
        ActivityStore::insert(
            (string) $comment['subject_type'],
            (int) $comment['subject_id'],
            ActorType::STAFF,
            $user_id,
            ActivityEvents::COMMENT_DELETED,
            [
                'comment_id' => $comment_id,
                'author'     => [
                    'type' => ActorType::STAFF,
                    'id'   => $author,
                    'role' => $comment['detail']['role'] ?? null,
                ],
                'role'       => ActivityWriter::role_of( $user_id ),
            ]
        );
    }

    /**
     * @param int $comment_id
     * @throws NotFoundException When no comment has this id.
     */
    public static function find( int $comment_id ): array {
        $row = ActivityStore::get( $comment_id );
        if ( null === $row || ActivityEvents::COMMENT_ADDED !== $row['event'] ) {
            throw new NotFoundException( 'Comment Not Found', 'comment', $comment_id );
        }
        return $row;
    }
}
