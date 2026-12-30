<?php

declare(strict_types=1);

namespace TsmlForUnity\Repositories;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use Unity\Core\Page;
use Unity\Core\RecordStatus;

/**
 * Turns the parts every query object shares into get_posts() arguments.
 *
 * Only what the query says is written, so whatever it leaves out falls to the
 * repository's defaults.
 */
final class PostQueryArguments
{
    /**
     * @param array<int, int>|null $ids Never empty: WordPress reads an empty
     *                                  post__in as no condition at all
     * @param array<int, array<int|string, mixed>> $meta Meta clauses, all to hold
     * @return array<string, mixed>
     */
    public static function from(
        ?array $ids = null,
        string $search = '',
        RecordStatus $status = RecordStatus::Published,
        ?Page $page = null,
        array $meta = []
    ): array {
        $args = $page === null
            ? ['posts_per_page' => -1]
            : ['posts_per_page' => $page->size, 'paged' => $page->number];

        if ($ids !== null) {
            $args['post__in'] = $ids;
        }

        if ($search !== '') {
            $args['s'] = $search;
        }

        if ($status !== RecordStatus::Published) {
            $args['post_status'] = $status === RecordStatus::Trashed ? 'trash' : 'any';
        }

        if ($meta !== []) {
            $args['meta_query'] = $meta;
        }

        return $args;
    }

    /** @return array{key: string, value: mixed, compare: string} */
    public static function clause(string $key, mixed $value, string $compare = '='): array
    {
        return ['key' => $key, 'value' => $value, 'compare' => $compare];
    }

    private function __construct()
    {
    }
}
