<?php

declare(strict_types=1);

namespace TsmlForUnity\Locations;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use Exception;
use TsmlForUnity\ExtendedValues\ExtendedValueMeta;
use Unity\Locations\Interfaces\Location;
use Unity\Locations\Interfaces\LocationFactory;
use Unity\Locations\Interfaces\LocationRepository;
use function get_posts;
use function wp_parse_args;

/**
 * TSML Location Repository
 *
 * Handles retrieval of Location entities from the WordPress database.
 * Save/update/delete operations are not implemented as locations are
 * typically managed by the TSML plugin.
 */
class TsmlLocationRepository implements LocationRepository
{
    private LocationFactory $factory;

    /**
     * The location post type - uses TSML's location post type
     */
    private const LOCATION_POST_TYPE = 'tsml_location';

    /**
     * TsmlLocationRepository constructor
     *
     * @param LocationFactory $factory The location factory
     */
    public function __construct(LocationFactory $factory)
    {
        $this->factory = $factory;
    }

    /**
     * {@inheritdoc}
     */
    public function findById(int $id): ?Location
    {
        return $this->factory->createFromSource($id);
    }

    /**
     * Find the one location carrying a Unity extended value
     *
     * Queries the post meta {@see ExtendedValueMeta} writes it to. Two are
     * asked for so that a value shared by more than one location is seen, and
     * answered with null rather than whichever came first.
     *
     * @param string $key
     * @param string $value
     * @return Location|null
     */
    public function findByValue(string $key, string $value): ?Location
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
            'post_type' => self::LOCATION_POST_TYPE,
            'posts_per_page' => -1,
            'post_status' => 'publish',
            'orderby' => 'title',
            'order' => 'ASC',
        ];

        $queryArgs = wp_parse_args($args, $defaultArgs);
        $posts = get_posts($queryArgs);
        $locations = [];

        foreach ($posts as $post) {
            // $args is caller-supplied, so 'fields' => 'ids' can reach here and
            // make get_posts() return plain ints rather than post objects.
            // is_object() rather than instanceof WP_Post on purpose: anything
            // object-shaped that reaches here already carried an ID before, and
            // narrowing must not start rejecting it.
            $postId = is_object($post) ? (int) $post->ID : (int) $post;
            $location = $this->factory->createFromSource($postId);
            if ($location !== null) {
                $locations[] = $location;
            }
        }

        return $locations;
    }

    /**
     * {@inheritdoc}
     */
    public function findByCity(string $city): array
    {
        return $this->findAll([
            'meta_query' => [
                [
                    'key' => 'city',
                    'value' => $city,
                    'compare' => '=',
                ],
            ],
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function findByRegion(string $region): array
    {
        return $this->findAll([
            'tax_query' => [
                [
                    'taxonomy' => 'tsml_region',
                    'field' => 'name',
                    'terms' => $region,
                ],
            ],
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function save(Location $location): bool
    {
        throw new Exception('Save is not implemented - locations are managed by the TSML plugin');
    }

    /**
     * {@inheritdoc}
     */
    public function update(Location $location): bool
    {
        throw new Exception('Update is not implemented - locations are managed by the TSML plugin');
    }

    /**
     * {@inheritdoc}
     */
    public function delete(int $id): bool
    {
        throw new Exception('Delete is not implemented - locations are managed by the TSML plugin');
    }
}
