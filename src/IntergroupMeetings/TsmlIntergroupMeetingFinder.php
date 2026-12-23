<?php

declare(strict_types=1);

namespace TsmlForUnity\IntergroupMeetings;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use TsmlForUnity\Repositories\PostQueryArguments;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingFinder;
use Unity\IntergroupMeetings\IntergroupMeetingQuery;

/**
 * Finds intergroup meetings by turning a query into the arguments WordPress takes.
 */
final class TsmlIntergroupMeetingFinder implements IntergroupMeetingFinder
{
    public function __construct(private readonly TsmlIntergroupMeetingRepository $repository)
    {
    }

    public function find(IntergroupMeetingQuery $query): array
    {
        return $this->repository->findAll($this->arguments($query));
    }

    public function count(IntergroupMeetingQuery $query): int
    {
        return $this->repository->count($this->arguments($query));
    }

    /** @return array<string, mixed> */
    private function arguments(IntergroupMeetingQuery $query): array
    {
        $meta = [];

        // ACF stores a date as Ymd, which sorts as text.
        if ($query->from !== null) {
            $meta[] = PostQueryArguments::clause(
                TsmlIntergroupMeetingFields::FIELD_DATE,
                $query->from->format('Ymd'),
                '>='
            );
        }

        if ($query->to !== null) {
            $meta[] = PostQueryArguments::clause(
                TsmlIntergroupMeetingFields::FIELD_DATE,
                $query->to->format('Ymd'),
                '<='
            );
        }

        return PostQueryArguments::from(status: $query->status, page: $query->page, meta: $meta);
    }
}
