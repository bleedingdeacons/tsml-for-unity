<?php

declare(strict_types=1);

namespace TsmlForUnity\Groups;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use Exception;
use TsmlForUnity\Repositories\AbstractPostRepository;
use TsmlForUnity\Support\PostTitle;
use Unity\Groups\Interfaces\Group;
use Unity\Groups\Interfaces\GroupFactory;
use Unity\Groups\Interfaces\GroupRepository;
use function is_wp_error;
use function update_field;
use function wp_insert_post;
use function wp_update_post;

/**
 * TSML Group Repository class
 *
 * @extends AbstractPostRepository<Group>
 */
class TsmlGroupRepository extends AbstractPostRepository implements GroupRepository
{
    public function __construct(private readonly GroupFactory $factory)
    {
    }

    protected function postType(): string
    {
        return TsmlGroupFields::POST_TYPE;
    }

    protected function hydrate(int $id): ?Group
    {
        return $this->factory->createFromSource($id);
    }

    public function findById(int $id): ?Group
    {
        return parent::findById($id);
    }

    public function findByValue(string $key, string $value): ?Group
    {
        return parent::findByValue($key, $value);
    }

    /**
     * {@inheritdoc}
     */
    public function save(Group $group): bool
    {
        $postId = $group->getId();

        if ($postId > 0) {
            return $this->update($group);
        }

        if (!$group->isValid()) {
            return false;
        }

        $encodedTitle = PostTitle::encode($group->getTitle());

        $postData = [
            'post_type' => TsmlGroupFields::POST_TYPE,
            'post_status' => 'publish',
            'post_title' => $encodedTitle,
            'post_content' => '',
        ];

        $result = wp_insert_post($postData, true);

        if (is_wp_error($result)) {
            return false;
        }

        $postId = $result;

        if (function_exists('update_field')) {
            update_field(TsmlGroupFields::TITLE, $encodedTitle, $postId);
            update_field(TsmlGroupFields::EMAIL, $group->getEmail(), $postId);
            update_field(TsmlGroupFields::MEETING, $this->getMeetingIds($group), $postId);
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function update(Group $group): bool
    {
        $postId = $group->getId();

        if ($postId <= 0) {
            return false;
        }

        if (!$group->isValid()) {
            return false;
        }

        $encodedTitle = PostTitle::encode($group->getTitle());

        $postData = [
            'ID' => $postId,
            'post_title' => $encodedTitle,
            'post_type' => TsmlGroupFields::POST_TYPE,
            'post_status' => 'publish',
        ];

        $result = wp_update_post($postData, true);

        if (is_wp_error($result)) {
            return false;
        }

        if (function_exists('update_field')) {
            update_field(TsmlGroupFields::TITLE, $encodedTitle, $postId);
            update_field(TsmlGroupFields::EMAIL, $group->getEmail(), $postId);
            update_field(TsmlGroupFields::MEETING, $this->getMeetingIds($group), $postId);
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function delete(int $id): bool
    {
        throw new Exception('Delete is not implemented');
    }

    /**
     * Extract meeting IDs from a group's meetings
     *
     * The MEETING field stores IDs, while Group exposes Meeting objects.
     *
     * @param Group $group The group to extract meeting IDs from
     * @return int[] Array of meeting IDs
     */
    private function getMeetingIds(Group $group): array
    {
        $ids = [];
        foreach ($group->getMeetings() as $meeting) {
            $ids[] = $meeting->getId();
        }
        return $ids;
    }
}
