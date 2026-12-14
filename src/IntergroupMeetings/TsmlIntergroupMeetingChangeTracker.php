<?php

declare(strict_types=1);

namespace TsmlForUnity\IntergroupMeetings;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use TsmlForUnity\Support\AbstractPostChangeTracker;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeeting;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingChangeTracker;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingRepository;

/**
 * Announces changes to intergroup meetings, as unity/intergroup_meeting_*.
 *
 * @extends AbstractPostChangeTracker<IntergroupMeeting>
 */
class TsmlIntergroupMeetingChangeTracker extends AbstractPostChangeTracker implements IntergroupMeetingChangeTracker
{
    public function __construct(private readonly IntergroupMeetingRepository $repository)
    {
        parent::__construct();
        $this->watchRemoval();
    }

    /** Unity's name for {@see captureOriginal()}. */
    public function captureOriginalMeeting(int $postId): void
    {
        $this->captureOriginal($postId);
    }

    /** Unity's name for {@see onDeleted()}. */
    public function onIntergroupMeetingDeleted(int $postId): void
    {
        $this->onDeleted($postId);
    }

    protected function postType(): string
    {
        return TsmlIntergroupMeetingFields::POST_TYPE;
    }

    protected function hookPrefix(): string
    {
        return 'unity/intergroup_meeting';
    }

    protected function find(int $postId): ?IntergroupMeeting
    {
        return $this->repository->findById($postId);
    }

    /** Stored as it was typed, unlike the other records' titles. */
    protected function postTitle(object $record): string
    {
        return $record->getTitle();
    }

    protected function hasChanged(object $original, object $updated): bool
    {
        return $original->getTitle() !== $updated->getTitle()
            || $original->getDate() !== $updated->getDate()
            || self::sorted($original->getGroupAttendees()) !== self::sorted($updated->getGroupAttendees())
            || self::sorted($original->getOfficersAttending()) !== self::sorted($updated->getOfficersAttending());
    }
}
