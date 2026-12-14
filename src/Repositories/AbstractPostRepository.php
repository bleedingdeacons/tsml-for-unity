<?php

declare(strict_types=1);

namespace TsmlForUnity\Repositories;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use TsmlForUnity\ExtendedValues\ExtendedValueMeta;
use function get_post;
use function get_posts;

/**
 * Reading models that are each stored as one WordPress post.
 *
 * Holds the lookups every such repository shares, so the same arguments mean
 * the same thing whichever one they are given to. A subclass says which post
 * type it reads and how to build its model, and keeps only its own finders and
 * its writes. It also narrows findById() and findByValue() to its own model,
 * which Unity's interfaces require and PHP cannot infer.
 *
 * Committees are terms rather than posts and do not belong here.
 *
 * @template TModel of object
 */
abstract class AbstractPostRepository
{
    /** The post type the models are stored as. */
    abstract protected function postType(): string;

    /**
     * Build the model for a post already known to exist and be of postType().
     *
     * @return TModel|null Null when the post cannot be made into a model
     */
    abstract protected function hydrate(int $id): ?object;

    /**
     * What a query asks for unless the caller says otherwise.
     *
     * A limit here must be posts_per_page; see queryArgs().
     *
     * @return array<string, mixed>
     */
    protected function defaultArgs(): array
    {
        return [
            'post_type' => $this->postType(),
            'post_status' => 'publish',
            'posts_per_page' => -1,
        ];
    }

    /**
     * Find a model by its post ID
     *
     * @return TModel|null Null for an unknown ID, or a post of another type
     */
    public function findById(int $id): ?object
    {
        // get_post(0) answers with whichever post the page is showing.
        if ($id <= 0) {
            return null;
        }

        $post = get_post($id);

        if (!$post || $post->post_type !== $this->postType()) {
            return null;
        }

        return $this->hydrate($id);
    }

    /**
     * Find the one model carrying a Unity extended value
     *
     * Queries the post meta {@see ExtendedValueMeta} writes it to. Two are
     * asked for so that a value shared by more than one is seen, and answered
     * with null rather than whichever came first: for a member this decides
     * who somebody is at sign-in.
     *
     * @return TModel|null
     * @throws \InvalidArgumentException When the key is not a valid stored value key.
     */
    public function findByValue(string $key, string $value): ?object
    {
        $clause = ExtendedValueMeta::clause($key, $value);

        if ($value === '') {
            return null;
        }

        $found = $this->findAll([
            'posts_per_page' => 2,
            'meta_query' => [$clause],
        ]);

        return count($found) === 1 ? $found[0] : null;
    }

    /**
     * Find every model matching get_posts() arguments
     *
     * Always fetches whole posts, whatever 'fields' says. WordPress then loads
     * the posts and their meta in two queries and hydrate() reads them from
     * its cache; an ID-only query primes neither, and would cost two more
     * queries for every model built.
     *
     * @param array<string, mixed> $args
     * @return array<int, TModel>
     */
    public function findAll(array $args = []): array
    {
        unset($args['fields']);

        $models = [];

        foreach ($this->queryIds($args) as $id) {
            $model = $this->findById($id);

            if ($model !== null) {
                $models[] = $model;
            }
        }

        return $models;
    }

    /**
     * Count every post matching get_posts() arguments, ignoring paging
     *
     * The same arguments often go to findAll(), and its page size must not turn
     * the total into the size of one page. At -1 WordPress ignores paged and
     * offset as well.
     *
     * @param array<string, mixed> $args
     */
    public function count(array $args = []): int
    {
        return count($this->queryIds(['fields' => 'ids', 'posts_per_page' => -1] + $args));
    }

    /**
     * The IDs of the posts matching get_posts() arguments, over the defaults
     *
     * @param array<string, mixed> $args
     * @return array<int, int>
     */
    protected function queryIds(array $args): array
    {
        return array_map(
            // is_object() rather than instanceof WP_Post: a plugin filtering
            // the query can answer with plain rows.
            static fn (mixed $post): int => is_object($post) ? (int) $post->ID : (int) $post,
            array_values(get_posts($this->queryArgs($args)))
        );
    }

    /**
     * Lay the caller's arguments over the defaults
     *
     * get_posts() takes a limit as numberposts or as posts_per_page, and the
     * latter wins. Left alone, the default would silently beat a caller who
     * used the other name.
     *
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function queryArgs(array $args): array
    {
        if (empty($args['posts_per_page']) && !empty($args['numberposts'])) {
            $args['posts_per_page'] = $args['numberposts'];
        }

        return array_merge($this->defaultArgs(), $args);
    }
}
