<?php

declare(strict_types=1);

namespace TsmlForUnity\Meetings;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use TsmlForUnity\Meetings\TsmlMeetingFields;
use TsmlForUnity\Repositories\AbstractPostRepository;
use Unity\Meetings\Interfaces\Meeting;
use Unity\Meetings\Interfaces\MeetingFactory;
use Unity\Meetings\Interfaces\MeetingRepository;

/**
 * TSML Meeting Repository
 *
 * Repository for retrieving Meeting objects from WordPress.
 *
 * Reads WordPress directly and caches nothing. Caching lives in Unity's
 * CachingMeetingRepository, which wraps this one and is cleared by
 * PostTypeCacheInvalidator; a cache here would be one nothing invalidates.
 *
 * @extends AbstractPostRepository<Meeting>
 */
class TsmlMeetingRepository extends AbstractPostRepository implements MeetingRepository
{
    public function __construct(private readonly MeetingFactory $factory)
    {
    }

    protected function postType(): string
    {
        return TsmlMeetingFields::POST_TYPE;
    }

    protected function defaultArgs(): array
    {
        return array_merge(parent::defaultArgs(), [
            'posts_per_page' => 100,
            'orderby' => 'title',
            'order' => 'ASC',
        ]);
    }

    protected function hydrate(int $id): ?Meeting
    {
        $post = get_post($id);

        if (!$post) {
            return null;
        }

        $meta = get_post_meta($id);

        $source = [
            'id' => $id,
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

    public function findById(int $id): ?Meeting
    {
        return parent::findById($id);
    }

    public function findByValue(string $key, string $value): ?Meeting
    {
        return parent::findByValue($key, $value);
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
}
