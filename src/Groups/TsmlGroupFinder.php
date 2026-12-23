<?php

declare(strict_types=1);

namespace TsmlForUnity\Groups;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use TsmlForUnity\Repositories\PostQueryArguments;
use Unity\Groups\Interfaces\GroupFinder;
use Unity\Groups\GroupQuery;

/**
 * Finds groups by turning a query into the arguments WordPress takes.
 */
final class TsmlGroupFinder implements GroupFinder
{
    public function __construct(private readonly TsmlGroupRepository $repository)
    {
    }

    public function find(GroupQuery $query): array
    {
        return $query->ids === [] ? [] : $this->repository->findAll($this->arguments($query));
    }

    public function count(GroupQuery $query): int
    {
        return $query->ids === [] ? 0 : $this->repository->count($this->arguments($query));
    }

    /** @return array<string, mixed> */
    private function arguments(GroupQuery $query): array
    {
        $meta = $query->districtId === null
            ? []
            : [PostQueryArguments::clause(TsmlGroupFields::DISTRICT_ID, $query->districtId) + ['type' => 'NUMERIC']];

        return PostQueryArguments::from($query->ids, $query->search, page: $query->page, meta: $meta);
    }
}
