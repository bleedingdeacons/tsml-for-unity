<?php

declare(strict_types=1);

namespace TsmlForUnity\Groups;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use TsmlForUnity\Support\AbstractPostChangeTracker;
use TsmlForUnity\Support\PostTitle;
use Unity\Groups\Interfaces\Group;
use Unity\Groups\Interfaces\GroupChangeTracker;
use Unity\Groups\Interfaces\GroupRepository;
use WP_Post;

/**
 * Announces changes to groups, as unity/group_*.
 *
 * @extends AbstractPostChangeTracker<Group>
 */
class TsmlGroupChangeTracker extends AbstractPostChangeTracker implements GroupChangeTracker
{
    public function __construct(private readonly GroupRepository $repository)
    {
        parent::__construct();
        $this->watchRemoval();
        $this->watchHiding();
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

    protected function postTitle(object $record): string
    {
        return PostTitle::encode($record->getTitle());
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
