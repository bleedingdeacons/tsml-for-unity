<?php

declare(strict_types=1);

namespace TsmlForUnity\Groups;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use Exception;
use TsmlForUnity\Meetings\TsmlMeetingFields;
use TsmlForUnity\Support\AbstractPostChangeTracker;
use TsmlForUnity\Support\PostTitle;
use Unity\Groups\Interfaces\Group;
use Unity\Groups\Interfaces\GroupChangeTracker;
use Unity\Groups\Interfaces\GroupRepository;
use WP_Post;

use function add_action;
use function add_filter;
use function get_post_meta;
use function get_post_type;

/**
 * Announces changes to groups, as unity/group_*.
 *
 * A group is edited in two places in wp-admin, and neither leaves its changes
 * to ACF. Its own form saves the name with the post, before acf/save_post. Its
 * contacts are saved by 12 Step Meeting List from the form of any meeting it
 * holds, on post_updated at priority 10, and that also creates groups and
 * deletes every one left without a meeting. So the post is read before it is
 * updated, and each group the meeting form writes to is read as it does so.
 *
 * @extends AbstractPostChangeTracker<Group>
 */
class TsmlGroupChangeTracker extends AbstractPostChangeTracker implements GroupChangeTracker
{
    /** The group whose post is being updated, as it was before. */
    private ?Group $beforeUpdate = null;

    /**
     * The groups the meeting form being saved has written to, as they were.
     *
     * Null when no meeting is being saved, and a group is null when it could
     * not be read.
     *
     * @var array<int, Group|null>|null
     */
    private ?array $touched = null;

    /** @var array<int, int>|null Every group there was when the meeting form began saving */
    private ?array $groupIds = null;

    public function __construct(private readonly GroupRepository $repository)
    {
        parent::__construct();

        add_action('pre_post_update', [$this, 'onPostUpdating'], 1, 1);

        // Either side of 12 Step Meeting List's own callback, which is at 10.
        add_action('post_updated', [$this, 'onMeetingFormSaving'], 1, 1);
        add_action('post_updated', [$this, 'onMeetingFormSaved'], 20, 1);

        add_filter('add_post_metadata', [$this, 'onMetaWriting'], 10, 4);
        add_filter('update_post_metadata', [$this, 'onMetaWriting'], 10, 4);
        add_filter('delete_post_metadata', [$this, 'onMetaWriting'], 10, 4);
    }

    /** Read a group before WordPress updates its post. */
    public function onPostUpdating(int $postId): void
    {
        if (!$this->isGroup($postId)) {
            return;
        }

        if ($this->touched !== null) {
            $this->touch($postId);
            return;
        }

        $this->beforeUpdate = null;

        try {
            $this->beforeUpdate = $this->find($postId);
        } catch (Exception $e) {
            $this->logFailure('reading it before its update', $postId, $e);
        }
    }

    /** Watch for the groups that saving a meeting alters. */
    public function onMeetingFormSaving(int $postId): void
    {
        if (get_post_type($postId) === TsmlMeetingFields::POST_TYPE) {
            $this->touched = [];
            $this->groupIds = $this->allGroupIds();
        }
    }

    /**
     * Read each group the meeting form writes to, before it does.
     *
     * A filter that could prevent the write, used only to see it coming.
     *
     * @param mixed $check Returned as it came, so that the write goes ahead
     */
    public function onMetaWriting(mixed $check, int $postId, string $key, mixed $value): mixed
    {
        if ($this->touched === null) {
            return $check;
        }

        $this->touch($postId);

        // Moving a meeting alters the group it leaves and the one it joins.
        if ($key === TsmlMeetingFields::GROUP_META_KEY) {
            $this->touch((int) get_post_meta($postId, $key, true));
            $this->touch(is_numeric($value) ? (int) $value : 0);
        }

        return $check;
    }

    /** Announce what saving a meeting did to the groups. */
    public function onMeetingFormSaved(int $postId): void
    {
        if ($this->touched === null || get_post_type($postId) !== TsmlMeetingFields::POST_TYPE) {
            return;
        }

        $touched = $this->touched;
        $this->touched = null;

        // Deleted straight from the database, so no hook of WordPress's runs.
        $remaining = $this->allGroupIds();
        $deleted = $remaining === null ? [] : array_diff($this->groupIds ?? [], $remaining);

        foreach ($touched as $groupId => $original) {
            if ($original !== null && !in_array($groupId, $deleted, true)) {
                $this->compare($groupId, $original);
            }
        }

        foreach ($deleted as $groupId) {
            try {
                $this->log('deleted with its last meeting', $groupId);
                $this->announce('deleted', $groupId, $touched[$groupId] ?? null);
            } catch (Exception $e) {
                $this->logFailure('announcing its deletion', $groupId, $e);
            }
        }
    }

    /** Unity's name for {@see captureOriginal()}. */
    public function captureOriginalGroup(int $postId): void
    {
        $this->captureOriginal($postId);
    }

    /** Unity's name for {@see onDeleted()}. */
    public function onGroupDeleted(int $postId): void
    {
        $this->onDeleted($postId);
    }

    /** Unity's name for {@see onHidden()}. */
    public function onGroupHidden(string $newStatus, string $oldStatus, WP_Post $post): void
    {
        $this->onHidden($newStatus, $oldStatus, $post);
    }

    protected function postType(): string
    {
        return TsmlGroupFields::POST_TYPE;
    }

    protected function hookPrefix(): string
    {
        return 'unity/group';
    }

    protected function find(int $postId): ?Group
    {
        return $this->repository->findById($postId);
    }

    /** As it was before its post was updated, if that is how this save began. */
    protected function findOriginal(int $postId): ?Group
    {
        $before = $this->beforeUpdate;
        $this->beforeUpdate = null;

        return $before?->getId() === $postId ? $before : $this->find($postId);
    }

    protected function postTitle(object $record): string
    {
        return PostTitle::encode($record->getTitle());
    }

    /**
     * Left as it is: a group's title is where its name comes from.
     *
     * Storing it again would only change how it is escaped, and 12 Step
     * Meeting List looks a group up by its exact title, making a second one
     * when it finds none.
     */
    protected function syncPostTitle(int $postId, object $record): void
    {
    }

    protected function hasChanged(object $original, object $updated): bool
    {
        return $original->getTitle() !== $updated->getTitle()
            || $original->getEmail() !== $updated->getEmail()
            || $original->getGroupNotes() !== $updated->getGroupNotes()
            || $original->getWebsite() !== $updated->getWebsite()
            || $original->getPhone() !== $updated->getPhone()
            || $original->getVenmo() !== $updated->getVenmo()
            || $original->getPaypal() !== $updated->getPaypal()
            || $original->getSquare() !== $updated->getSquare()
            || $original->getDistrictId() !== $updated->getDistrictId()
            || $original->getLastContact() !== $updated->getLastContact()
            || self::meetingIds($original) !== self::meetingIds($updated)
            || self::contacts($original) !== self::contacts($updated);
    }

    private function touch(int $postId): void
    {
        if ($this->touched === null || array_key_exists($postId, $this->touched) || !$this->isGroup($postId)) {
            return;
        }

        // Noted first, in case a listener to its being read writes to it.
        $this->touched[$postId] = null;
        $this->touched[$postId] = $this->readOriginal($postId);
    }

    private function isGroup(int $postId): bool
    {
        return $postId > 0 && get_post_type($postId) === TsmlGroupFields::POST_TYPE;
    }

    /**
     * Null when the query failed, which must not read as every group being gone.
     *
     * @return array<int, int>|null
     */
    private function allGroupIds(): ?array
    {
        global $wpdb;

        $ids = $wpdb->get_col(
            $wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", TsmlGroupFields::POST_TYPE)
        );

        return $wpdb->last_error === '' ? array_map(intval(...), $ids) : null;
    }

    /** @return array<int, int> */
    private static function meetingIds(Group $group): array
    {
        return self::sorted(array_map(
            static fn ($meeting): int => $meeting->getId(),
            array_values($group->getMeetings())
        ));
    }

    /** @return array<int, string> */
    private static function contacts(Group $group): array
    {
        return self::sorted(array_map(
            static fn ($contact): string => "{$contact->getName()}|{$contact->getEmail()}|{$contact->getPhone()}",
            array_values($group->getContacts())
        ));
    }
}
