<?php

declare(strict_types=1);

namespace TsmlForUnity\Groups;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use Exception;
use TsmlForUnity\ExtendedValues\ExtendedValueMeta;
use Unity\Groups\Interfaces\Group;
use Unity\Groups\Interfaces\GroupFactory;
use Unity\Groups\Interfaces\GroupRepository;
use function get_posts;
use function is_wp_error;
use function update_field;
use function wp_insert_post;
use function wp_parse_args;
use function wp_update_post;

/**
 * TSML Group Repository class
 */
class TsmlGroupRepository implements GroupRepository
{
    private GroupFactory $factory;

    /**
     * TsmlGroupRepository constructor
     *
     * @param GroupFactory $factory The group factory
     */
    public function __construct(GroupFactory $factory)
    {
        $this->factory = $factory;
    }

    /**
     * {@inheritdoc}
     */
    public function findById(int $id): ?Group
    {
        return $this->factory->createFromSource($id);
    }

    /**
     * Find the one group carrying a Unity extended value
     *
     * Queries the post meta {@see ExtendedValueMeta} writes it to. Two are
     * asked for so that a value shared by more than one group is seen, and
     * answered with null rather than whichever came first.
     *
     * @param string $key
     * @param string $value
     * @return Group|null
     */
    public function findByValue(string $key, string $value): ?Group
    {
        $clause = ExtendedValueMeta::clause($key, $value);

        if ($value === '') {
            return null;
        }

        // posts_per_page, not numberposts: the defaults set posts_per_page, and
        // get_posts() only reads numberposts when posts_per_page is empty.
        $found = $this->findAll([
            'posts_per_page' => 2,
            'meta_query' => [$clause],
        ]);

        return count($found) === 1 ? $found[0] : null;
    }

    /**
     * {@inheritdoc}
     */
    public function findAll(array $args = []): array
    {
        $defaultArgs = [
            'post_type' => TsmlGroupFields::POST_TYPE,
            'posts_per_page' => -1,
            'post_status' => 'publish',
        ];

        $queryArgs = wp_parse_args($args, $defaultArgs);
        $posts = get_posts($queryArgs);
        $groups = [];

        foreach ($posts as $post) {
            // $args is caller-supplied, so 'fields' => 'ids' can reach here and
            // make get_posts() return plain ints rather than post objects.
            // See TsmlLocationRepository::findAll() on is_object().
            $postId = is_object($post) ? (int) $post->ID : (int) $post;
            if ($postId <= 0) {
                continue;
            }
            $group = $this->factory->createFromSource($postId);
            if ($group !== null) {
                $groups[] = $group;
            }
        }

        return $groups;
    }

    /**
     * {@inheritdoc}
     */
    public function count(array $args = []): int
    {
        $defaultArgs = [
            'post_type' => TsmlGroupFields::POST_TYPE,
            'posts_per_page' => -1,
            'post_status' => 'publish',
            'fields' => 'ids',
        ];

        $queryArgs = wp_parse_args($args, $defaultArgs);

        // Force lightweight ID-only query regardless of caller args
        $queryArgs['fields'] = 'ids';
        $queryArgs['posts_per_page'] = -1;

        $posts = get_posts($queryArgs);

        return is_array($posts) ? count($posts) : 0;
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

        $encodedTitle = htmlspecialchars($group->getTitle(), ENT_QUOTES | ENT_HTML5, 'UTF-8');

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

        $encodedTitle = htmlspecialchars($group->getTitle(), ENT_QUOTES | ENT_HTML5, 'UTF-8');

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
