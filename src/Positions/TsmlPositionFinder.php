<?php

declare(strict_types=1);

namespace TsmlForUnity\Positions;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use TsmlForUnity\Repositories\PostQueryArguments;
use Unity\Positions\Interfaces\PositionFinder;
use Unity\Positions\PositionQuery;

/**
 * Finds service positions by turning a query into the arguments WordPress takes.
 */
final class TsmlPositionFinder implements PositionFinder
{
    public function __construct(private readonly TsmlPositionRepository $repository)
    {
    }

    public function find(PositionQuery $query): array
    {
        return $query->ids === [] ? [] : $this->repository->findAll($this->arguments($query));
    }

    public function count(PositionQuery $query): int
    {
        return $query->ids === [] ? 0 : $this->repository->count($this->arguments($query));
    }

    /** @return array<string, mixed> */
    private function arguments(PositionQuery $query): array
    {
        return PostQueryArguments::from($query->ids, $query->search, $query->status, $query->page);
    }
}
