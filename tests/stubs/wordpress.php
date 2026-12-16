<?php

declare(strict_types=1);

/**
 * Stand-ins for WordPress classes the plugin type-checks against.
 *
 * Code guarded by `instanceof \WP_Post` can never match a plain stdClass built
 * in a test, so the classes have to exist for real.
 *
 * These are loaded *before* bleedingdeacons/wp-mocks in tests/bootstrap.php, so
 * they win its class_exists() guards.
 */

if (!class_exists('WP_Post')) {
    /**
     * Minimal WP_Post.
     *
     * Mirrors WordPress in taking the raw post object and copying its
     * properties across, so tests construct one the same way core does.
     */
    class WP_Post
    {
        public int $ID = 0;
        public string $post_type = 'post';
        public string $post_title = '';
        public string $post_status = 'publish';
        public string $post_name = '';
        public string $post_content = '';
        public string $post_modified_gmt = '';
        public int $post_parent = 0;
        public int $post_author = 0;
        public string $post_date = '';
        public string $post_excerpt = '';

        /**
         * @param object|array<string, mixed> $post Raw post data.
         */
        public function __construct($post = [])
        {
            foreach ((array) $post as $key => $value) {
                $this->$key = $value;
            }
        }
    }
}

if (!class_exists('WP_Term')) {
    /**
     * Minimal WP_Term.
     *
     * The committee factory and repository both guard on `instanceof WP_Term`
     * -- get_terms() and wp_get_object_terms() can return ints or strings when
     * a caller sets 'fields' -- so a plain stdClass would be skipped and every
     * committee test would see an empty tree. Constructed from raw data the
     * way core does, like WP_Post above.
     *
     * bleedingdeacons/wp-mocks does not carry this: its term support stops at
     * wp_get_object_terms() over WpState::$postTerms, which stores whatever a
     * test puts there and never needed a class.
     */
    class WP_Term
    {
        public int $term_id = 0;
        public string $name = '';
        public string $slug = '';
        public string $taxonomy = '';
        public string $description = '';
        public int $parent = 0;
        public int $count = 0;
        public int $term_taxonomy_id = 0;
        public int $term_group = 0;

        /**
         * @param object|array<string, mixed> $term Raw term data.
         */
        public function __construct($term = [])
        {
            foreach ((array) $term as $key => $value) {
                $this->$key = $value;
            }
        }
    }
}
