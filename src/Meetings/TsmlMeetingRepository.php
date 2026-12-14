<?php

declare(strict_types=1);

namespace TsmlForUnity\Meetings;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use TsmlForUnity\ExtendedValues\ExtendedValueMeta;
use TsmlForUnity\Meetings\TsmlMeetingFields;
use Unity\Meetings\Interfaces\Meeting;
use Unity\Meetings\Interfaces\MeetingFactory;
use Unity\Meetings\Interfaces\MeetingRepository;

/**
 * TSML Meeting Repository
 *
 * Repository for retrieving Meeting objects from WordPress.
 */
class TsmlMeetingRepository implements MeetingRepository
{
    private MeetingFactory $factory;

    /**
     * TsmlMeetingRepository constructor.
     *
     * Reads WordPress directly and caches nothing. It used to hold an
     * hour-long cache of its own that nothing ever invalidated, which was
     * invisible until an object cache made entries outlive the request;
     * caching now lives in Unity's CachingMeetingRepository, which wraps this
     * one and is cleared by PostTypeCacheInvalidator.
     *
     * @param MeetingFactory $factory Meeting factory
     */
    public function __construct(MeetingFactory $factory)
    {
        $this->factory = $factory;
    }

    /**
     * {@inheritdoc}
     */
    public function findById(int $id): ?Meeting
    {
        if ($id <= 0) {
            return null;
        }

        $post = get_post($id);
        if (!$post || $post->post_type !== TsmlMeetingFields::POST_TYPE) {
            return null;
        }

        return $this->createMeetingFromPost($post);
    }

    /**
     * Find the one meeting carrying a Unity extended value
     *
     * Queries the post meta {@see ExtendedValueMeta} writes it to. Two are
     * asked for so that a value shared by more than one meeting is seen, and
     * answered with null rather than whichever came first.
     *
     * @param string $key
     * @param string $value
     * @return Meeting|null
     */
    public function findByValue(string $key, string $value): ?Meeting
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
        $defaults = [
            'post_type' => TsmlMeetingFields::POST_TYPE,
            'post_status' => 'publish',
            'posts_per_page' => 100,
            'orderby' => 'title',
            'order' => 'ASC',
        ];

        $args = array_merge($defaults, $args);

        return $this->createMeetingsFromPosts(get_posts($args));
    }

    /**
     * {@inheritdoc}
     */
    public function findByDay(int $day, array $args = []): array
    {
        $args['meta_query'] = $args['meta_query'] ?? [];

        // Set relation to AND if there are multiple meta queries
        if (!empty($args['meta_query']) && !isset($args['meta_query']['relation'])) {
            $args['meta_query']['relation'] = 'AND';
        }

        $args['meta_query'][] = [
            'key' => 'day',
            'value' => (string) $day,  // WordPress stores meta values as strings
            'compare' => '=',
        ];

        return $this->findAll($args);
    }

    /**
     * {@inheritdoc}
     */
    public function findOnline(array $args = []): array
    {
        // Get all meetings matching the other criteria
        $allMeetings = $this->findAll($args);

        // Filter to only online meetings using the Meeting's isOnline() method
        // This handles all the different ways TSML can mark a meeting as online
        $onlineMeetings = array_filter($allMeetings, function ($meeting) {
            return $meeting->isOnline();
        });

        return array_values($onlineMeetings);
    }

    /**
     * {@inheritdoc}
     */
    public function findInPerson(array $args = []): array
    {
        // Get all meetings matching the other criteria
        $allMeetings = $this->findAll($args);

        // Filter to only in-person meetings (NOT online)
        $inPersonMeetings = array_filter($allMeetings, function ($meeting) {
            return !$meeting->isOnline();
        });

        return array_values($inPersonMeetings);
    }

    /**
     * {@inheritdoc}
     */
    public function findByGroupId(int $groupId, array $args = []): array
    {
        if ($groupId <= 0) {
            return [];
        }

        $args['meta_query'] = $args['meta_query'] ?? [];
        $args['meta_query'][] = [
            'key' => 'group_id',
            'value' => $groupId,
            'compare' => '=',
        ];

        return $this->findAll($args);
    }

    /**
     * {@inheritdoc}
     */
    public function findByLocationId(int $locationId, array $args = []): array
    {
        if ($locationId <= 0) {
            return [];
        }

        $args['meta_query'] = $args['meta_query'] ?? [];
        $args['meta_query'][] = [
            'key' => 'location_id',
            'value' => $locationId,
            'compare' => '=',
        ];

        return $this->findAll($args);
    }

    /**
     * {@inheritdoc}
     */
    public function search(string $keyword, array $args = []): array
    {
        if (empty($keyword)) {
            return [];
        }

        $args['s'] = $keyword;
        return $this->findAll($args);
    }

    /**
     * {@inheritdoc}
     */
    public function count(array $args = []): int
    {
        $defaults = [
            'post_type'      => TsmlMeetingFields::POST_TYPE,
            'post_status'    => 'publish',
            'orderby'        => 'title',
            'order'          => 'ASC',
        ];

        $args = array_merge($defaults, $args);

        // An ID-only query for every match, whatever the caller passed: the
        // same arguments often go to findAll(), and its page size must not
        // turn the total into the size of one page. posts_per_page rather than
        // numberposts, which get_posts() ignores when both are set; at -1
        // WordPress ignores paged and offset too.
        $args['fields'] = 'ids';
        $args['posts_per_page'] = -1;

        $posts = get_posts($args);
        return count($posts);
    }

    /**
     * Create a Meeting object from a WordPress post.
     *
     * @param \WP_Post $post WordPress post object
     * @return Meeting|null Meeting object or null if creation fails
     */
    private function createMeetingFromPost(\WP_Post $post): ?Meeting
    {
        $meta = get_post_meta($post->ID);

        $source = [
            'id' => $post->ID,
            'name' => $post->post_title,
            'slug' => $post->post_name,
            'location_id' => $post->post_parent,
            'meta' => $meta,
        ];

        // Add common meta fields to source for easier access
        foreach ($meta as $key => $value) {
            if (!isset($source[$key]) && isset($value[0])) {
                $source[$key] = $value[0];
            }
        }

        return $this->factory->createFromSource($source);
    }

    /**
     * Create Meeting objects from an array of WordPress posts.
     *
     * The arguments behind $posts are caller-supplied, so 'fields' => 'ids'
     * can make get_posts() return plain ints. Those are looked up rather than
     * dropped: the caller still asked for meetings.
     *
     * @param array<int, \WP_Post|int> $posts WordPress post objects, or their IDs
     * @return Meeting[] Array of Meeting objects
     */
    private function createMeetingsFromPosts(array $posts): array
    {
        $meetings = [];

        foreach ($posts as $post) {
            $meeting = $post instanceof \WP_Post
                ? $this->createMeetingFromPost($post)
                : $this->findById((int) $post);
            if ($meeting !== null) {
                $meetings[] = $meeting;
            }
        }

        return $meetings;
    }
}
