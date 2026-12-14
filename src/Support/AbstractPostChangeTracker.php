<?php

declare(strict_types=1);

namespace TsmlForUnity\Support;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use Exception;
use TsmlForUnity\Plugin;
use WP_Post;

use function add_action;
use function do_action;
use function get_post;
use function get_post_type;
use function wp_update_post;

/**
 * Announces what happens to one type of record as WordPress saves or removes it.
 *
 * ACF writes its fields on acf/save_post at priority 10, so the record is read
 * once before that and once after, and the two are compared. For a tracker
 * whose prefix is unity/group, the announcements are:
 *
 *  - unity/group_before_save ($id, $original): before ACF writes
 *  - unity/group_changing ($updated, $original): when a tracked value differs
 *  - unity/group_changed ($id, $updated, $original): after every save, whether
 *    or not anything differed
 *  - unity/group_deleted ($id, $group): as it is binned, and again as it is
 *    deleted for good
 *  - unity/group_hidden ($id, $group): as it is made private
 *
 * In the last two the record is null when it can no longer be read, so that
 * listeners still hear of the removal.
 *
 * All of it runs inside WordPress's own save and delete routines, which a
 * repository that throws must not be allowed to interrupt.
 *
 * @template TRecord of object
 */
abstract class AbstractPostChangeTracker
{
    /** @var TRecord|null The record being saved, as it was before ACF wrote to it */
    private ?object $original = null;

    public function __construct()
    {
        add_action('acf/save_post', [$this, 'captureOriginal'], 1);
        add_action('acf/save_post', [$this, 'checkForChanges'], 20);

        // before_delete_post rather than deleted_post, while the record is still there to read.
        add_action('before_delete_post', [$this, 'onDeleted'], 10, 1);
        add_action('wp_trash_post', [$this, 'onDeleted'], 10, 1);

        add_action('transition_post_status', [$this, 'onHidden'], 10, 3);
    }

    /** The post type the records are stored as. */
    abstract protected function postType(): string;

    /** What each announcement's name starts with, such as unity/group. */
    abstract protected function hookPrefix(): string;

    /** @return TRecord|null */
    abstract protected function find(int $postId): ?object;

    /**
     * The post title a record should have, as it is stored.
     *
     * @param TRecord $record
     */
    abstract protected function postTitle(object $record): string;

    /**
     * Whether any tracked value differs.
     *
     * @param TRecord $original
     * @param TRecord $updated
     */
    abstract protected function hasChanged(object $original, object $updated): bool;

    /** Read the record before ACF writes to it. */
    public function captureOriginal(int $postId): void
    {
        if (!$this->tracks(get_post_type($postId))) {
            return;
        }

        $this->original = $this->readOriginal($postId);
    }

    /** Compare the record with how it was, now that ACF has written every field. */
    public function checkForChanges(int $postId): void
    {
        if (!$this->tracks(get_post_type($postId))) {
            return;
        }

        $original = $this->original;
        // Left behind, it would be compared with the next record saved.
        $this->original = null;

        if ($original === null) {
            $this->log('not compared, as no original was read', $postId);
            return;
        }

        $this->compare($postId, $original);
    }

    /**
     * Read a record that is about to be saved, and announce it.
     *
     * @return TRecord|null
     */
    protected function readOriginal(int $postId): ?object
    {
        $original = null;

        try {
            $original = $this->findOriginal($postId);
            $this->log('read before saving', $postId);
            $this->announce('before_save', $postId, $original);
        } catch (Exception $e) {
            $this->logFailure('reading the original', $postId, $e);
        }

        return $original;
    }

    /**
     * The record as it was before the save began.
     *
     * @return TRecord|null
     */
    protected function findOriginal(int $postId): ?object
    {
        return $this->find($postId);
    }

    /**
     * Compare a saved record with how it was, and announce the save.
     *
     * @param TRecord $original
     */
    protected function compare(int $postId, object $original): void
    {
        try {
            $updated = $this->find($postId);

            if ($updated === null) {
                Plugin::logError("{$this->hookPrefix()} {$postId}: could not be read after saving");
                return;
            }

            $this->announceSave($postId, $updated, $original);
            $this->announce('changed', $postId, $updated, $original);
            $this->afterSave($postId, $updated);
        } catch (Exception $e) {
            $this->logFailure('checking for changes', $postId, $e);
        }
    }

    /** Announce the record being binned or deleted. */
    public function onDeleted(int $postId): void
    {
        if ($this->tracks(get_post_type($postId))) {
            $this->announceRemoval('deleted', $postId);
        }
    }

    /** Announce the record being made private. */
    public function onHidden(string $newStatus, string $oldStatus, WP_Post $post): void
    {
        if ($this->tracks($post->post_type) && $newStatus === 'private' && $oldStatus !== 'private') {
            $this->announceRemoval('hidden', $post->ID);
        }
    }

    /**
     * Announce the save itself, if it altered anything.
     *
     * @param TRecord $updated
     * @param TRecord $original
     */
    protected function announceSave(int $postId, object $updated, object $original): void
    {
        if (!$this->hasChanged($original, $updated)) {
            $this->log('saved without changes', $postId);
            return;
        }

        $this->log('changed', $postId);
        $this->syncPostTitle($postId, $updated);
        $this->announce('changing', $updated, $original);
    }

    /**
     * Settle anything the save left behind, once it has been announced.
     *
     * @param TRecord $updated
     */
    protected function afterSave(int $postId, object $updated): void
    {
    }

    /**
     * Store the record's name as its post title, where WordPress shows it.
     *
     * @param TRecord $record
     */
    protected function syncPostTitle(int $postId, object $record): void
    {
        $post = get_post($postId);
        $title = $this->postTitle($record);

        if ($post && $post->post_title !== $title) {
            wp_update_post(['ID' => $postId, 'post_title' => $title]);
        }
    }

    protected function announce(string $event, mixed ...$args): void
    {
        do_action("{$this->hookPrefix()}_{$event}", ...$args);
    }

    protected function log(string $what, int $postId): void
    {
        Plugin::logDebug("{$this->hookPrefix()} {$postId}: {$what}");
    }

    /**
     * A copy in order, for values whose order means nothing.
     *
     * @template TValue
     * @param array<int, TValue> $values
     * @return array<int, TValue>
     */
    protected static function sorted(array $values): array
    {
        sort($values);

        return $values;
    }

    private function tracks(string|false $postType): bool
    {
        return $postType === $this->postType();
    }

    private function announceRemoval(string $event, int $postId): void
    {
        try {
            $record = $this->find($postId);
            $this->log($event, $postId);
            $this->announce($event, $postId, $record);
        } catch (Exception $e) {
            $this->log("{$event}, but could not be read: {$e->getMessage()}", $postId);
            $this->announce($event, $postId, null);
        }
    }

    protected function logFailure(string $doing, int $postId, Exception $e): void
    {
        Plugin::logError(
            "{$this->hookPrefix()} {$postId}: failed while {$doing}: {$e->getMessage()}",
            ['exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()]
        );
    }
}
