<?php

declare(strict_types=1);

namespace TsmlForUnity\Members;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use TsmlForUnity\Support\AbstractPostChangeTracker;
use TsmlForUnity\Support\PostTitle;
use Unity\Members\Interfaces\Member;
use Unity\Members\Interfaces\MemberChangeTracker;
use Unity\Members\Interfaces\MemberRepository;
use WP_Post;

use function add_action;
use function get_field;
use function update_field;

/**
 * Announces changes to members, as unity/member_*.
 *
 * A member's first save from the admin form is announced as
 * unity/member_created ($member) in place of unity/member_changing, since
 * every value on it is new. Members made in code are announced by
 * {@see TsmlMemberRepository}.
 *
 * @extends AbstractPostChangeTracker<Member>
 */
class TsmlMemberChangeTracker extends AbstractPostChangeTracker implements MemberChangeTracker
{
    /**
     * The members being saved for the first time, by post ID.
     *
     * Noted as the post leaves auto-draft. By the time acf/save_post runs,
     * wp_insert_post() has stored the new status, and a first save looks like
     * any other.
     *
     * @var array<int, true>
     */
    private array $newMemberIds = [];

    public function __construct(private readonly MemberRepository $repository)
    {
        add_action('transition_post_status', [$this, 'onPostStatusTransition'], 10, 3);

        parent::__construct();
    }

    /**
     * Note a member leaving auto-draft, which is their form's first save.
     *
     * A move between other statuses is an edit, and a move into auto-draft is
     * only WordPress opening the Add New screen.
     */
    public function onPostStatusTransition(string $newStatus, string $oldStatus, WP_Post $post): void
    {
        if ($post->post_type !== TsmlMemberFields::POST_TYPE) {
            return;
        }

        if ($oldStatus === 'auto-draft' && $newStatus !== 'auto-draft') {
            $this->newMemberIds[(int) $post->ID] = true;
        }
    }

    /** Unity's name for {@see captureOriginal()}. */
    public function captureOriginalMember(int $postId): void
    {
        $this->captureOriginal($postId);
    }

    /** Unity's name for {@see onDeleted()}. */
    public function onMemberDeleted(int $postId): void
    {
        $this->onDeleted($postId);
    }

    public function checkForChanges(int $postId): void
    {
        parent::checkForChanges($postId);

        unset($this->newMemberIds[$postId]);
    }

    protected function postType(): string
    {
        return TsmlMemberFields::POST_TYPE;
    }

    protected function hookPrefix(): string
    {
        return 'unity/member';
    }

    protected function find(int $postId): ?Member
    {
        return $this->repository->findById($postId);
    }

    protected function postTitle(object $record): string
    {
        return PostTitle::encode($record->getAnonymousName());
    }

    protected function announceSave(int $postId, object $updated, object $original): void
    {
        // Whether or not anything changed: a new post has no title worth keeping.
        $this->syncPostTitle($postId, $updated);

        if (isset($this->newMemberIds[$postId])) {
            unset($this->newMemberIds[$postId]);
            $this->log('created', $postId);
            $this->announce('created', $updated);
            return;
        }

        parent::announceSave($postId, $updated, $original);
    }

    /**
     * Set the panellist field to No for a member who can no longer be a panellist
     *
     * The edit form hides the field once the member is not a certified
     * responder, and ACF leaves a hidden field's stored value as it was. Left
     * at "yes", it would make them a panellist again the moment they were
     * re-certified, without anybody deciding that they should be.
     *
     * Saves made through MemberRepository write the settled value already, so
     * this is for the admin form.
     */
    protected function afterSave(int $postId, object $updated): void
    {
        if ($updated->isTelephonePanellist()) {
            return;
        }

        if (TsmlMemberFields::isMarkedPanellist(get_field(TsmlMemberFields::FIELD_TELEPHONE_PANELLIST, $postId))) {
            update_field(TsmlMemberFields::FIELD_TELEPHONE_PANELLIST, 'no', $postId);
        }
    }

    protected function hasChanged(object $original, object $updated): bool
    {
        return $original->getAnonymousName() !== $updated->getAnonymousName()
            || $original->getPersonalEmail() !== $updated->getPersonalEmail()
            || $original->showAnonymousName() !== $updated->showAnonymousName()
            || $original->showMemberProfile() !== $updated->showMemberProfile()
            || $original->getAnonymousProfile() !== $updated->getAnonymousProfile()
            || $original->getIntergroupPosition() !== $updated->getIntergroupPosition()
            || $original->getIntergroupPositionRotation() !== $updated->getIntergroupPositionRotation()
            || $original->getHomeGroup() !== $updated->getHomeGroup()
            || $original->isGSR() !== $updated->isGSR()
            || $original->getMeetingPO() !== $updated->getMeetingPO()
            || $original->getMobileNumber() !== $updated->getMobileNumber()
            || $original->getLandlineNumber() !== $updated->getLandlineNumber()
            || $original->getPreferredContact() !== $updated->getPreferredContact()
            || $original->isTwelfthStepper() !== $updated->isTwelfthStepper()
            || $original->isTelephoneResponder() !== $updated->isTelephoneResponder()
            || $original->getResponderCertification() !== $updated->getResponderCertification()
            || $original->isTelephonePanellist() !== $updated->isTelephonePanellist()
            || $original->getAssignedPanellist() !== $updated->getAssignedPanellist()
            || $original->getArea() !== $updated->getArea()
            || self::sorted($original->getAccepts()) !== self::sorted($updated->getAccepts())
            || $original->isGdprAccepted() !== $updated->isGdprAccepted()
            || $original->isVerified() !== $updated->isVerified()
            || $original->hasTransport() !== $updated->hasTransport()
            || $original->getAvailability() !== $updated->getAvailability()
            || $original->getUpdated() !== $updated->getUpdated();
    }
}
