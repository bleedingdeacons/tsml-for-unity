<?php

declare(strict_types=1);

namespace TsmlForUnity\Positions;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use Exception;
use TsmlForUnity\ExtendedValues\ExtendedValueMeta;
use Unity\Positions\Interfaces\Position;
use Unity\Positions\Interfaces\PositionFactory;
use Unity\Positions\Interfaces\PositionRepository;
use function get_posts;
use function is_wp_error;
use function update_field;
use function wp_insert_post;
use function wp_parse_args;
use function wp_update_post;

/**
 * TSML Position Repository
 */
class TsmlPositionRepository implements PositionRepository
{
    private PositionFactory $factory;

    /**
     * TsmlPositionRepository constructor
     *
     * @param PositionFactory $factory The position factory
     */
    public function __construct(PositionFactory $factory)
    {
        $this->factory = $factory;
    }

    /**
     * {@inheritdoc}
     */
    public function findById(int $id): ?Position
    {
        return $this->factory->createFromSource($id);
    }

    /**
     * Find the one position carrying a Unity extended value
     *
     * Queries the post meta {@see ExtendedValueMeta} writes it to. Two are
     * asked for so that a value shared by more than one position is seen, and
     * answered with null rather than whichever came first.
     *
     * @param string $key
     * @param string $value
     * @return Position|null
     */
    public function findByValue(string $key, string $value): ?Position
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
            'post_type' => TsmlPositionFields::POST_TYPE,
            'posts_per_page' => -1,
            'post_status' => 'publish',
        ];

        $queryArgs = wp_parse_args($args, $defaultArgs);
        $posts = get_posts($queryArgs);
        $positions = [];

        foreach ($posts as $post) {
            // $args is caller-supplied, so 'fields' => 'ids' can reach here and
            // make get_posts() return plain ints rather than post objects.
            // See TsmlLocationRepository::findAll() on is_object().
            $postId = is_object($post) ? (int) $post->ID : (int) $post;
            $position = $this->factory->createFromSource($postId);
            if ($position !== null) {
                $positions[] = $position;
            }
        }

        return $positions;
    }

    /**
     * {@inheritdoc}
     */
    public function count(array $args = []): int
    {
        $defaultArgs = [
            'post_type' => TsmlPositionFields::POST_TYPE,
            'post_status' => 'publish',
        ];

        $queryArgs = wp_parse_args($args, $defaultArgs);

        // An ID-only query for every match, whatever the caller passed: the
        // same arguments often go to findAll(), and its page size must not
        // turn the total into the size of one page. posts_per_page rather than
        // numberposts, which get_posts() ignores when both are set; at -1
        // WordPress ignores paged and offset too.
        $queryArgs['fields'] = 'ids';
        $queryArgs['posts_per_page'] = -1;

        $posts = get_posts($queryArgs);

        return is_array($posts) ? count($posts) : 0;
    }

    /**
     * {@inheritdoc}
     */
    public function save(Position $position): bool
    {
        $postId = $position->getId();

        if ($postId > 0) {
            return $this->update($position);
        }

        if (!$position->isValid()) {
            return false;
        }

        $encodedName = htmlspecialchars($position->getLongName(), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $postData = [
            'post_type' => TsmlPositionFields::POST_TYPE,
            'post_status' => 'publish',
            'post_title' => $encodedName,
            'post_content' => '',
        ];

        $result = wp_insert_post($postData, true);

        if (is_wp_error($result)) {
            return false;
        }

        $postId = $result;

        if (function_exists('update_field')) {
            update_field(TsmlPositionFields::MINIMUM_SOBRIETY, $position->getMinimumSobriety(), $postId);
            update_field(TsmlPositionFields::TERM_YEARS, $position->getTermYears(), $postId);
            update_field(TsmlPositionFields::EMAIL_ADDRESS, $position->getEmail(), $postId);
            update_field(TsmlPositionFields::LONG_NAME, $encodedName, $postId);
            update_field(TsmlPositionFields::SHORT_DESCRIPTION, $position->getShortDescription(), $postId);
            update_field(TsmlPositionFields::SUMMARY, $position->getSummary(), $postId);
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function update(Position $position): bool
    {
        $postId = $position->getId();

        if ($postId <= 0) {
            return false;
        }

        if (!$position->isValid()) {
            return false;
        }

        $encodedName = htmlspecialchars($position->getLongName(), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $postData = [
            'ID' => $postId,
            'post_title' => $encodedName,
            'post_type' => TsmlPositionFields::POST_TYPE,
            'post_status' => 'publish',
        ];

        $result = wp_update_post($postData, true);

        if (is_wp_error($result)) {
            return false;
        }

        if (function_exists('update_field')) {
            update_field(TsmlPositionFields::MINIMUM_SOBRIETY, $position->getMinimumSobriety(), $postId);
            update_field(TsmlPositionFields::TERM_YEARS, $position->getTermYears(), $postId);
            update_field(TsmlPositionFields::EMAIL_ADDRESS, $position->getEmail(), $postId);
            update_field(TsmlPositionFields::LONG_NAME, $encodedName, $postId);
            update_field(TsmlPositionFields::SHORT_DESCRIPTION, $position->getShortDescription(), $postId);
            update_field(TsmlPositionFields::SUMMARY, $position->getSummary(), $postId);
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
}
