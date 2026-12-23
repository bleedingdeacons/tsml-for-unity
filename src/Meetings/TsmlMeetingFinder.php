<?php

declare(strict_types=1);

namespace TsmlForUnity\Meetings;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use TsmlForUnity\Repositories\PostQueryArguments;
use Unity\Meetings\Interfaces\Meeting;
use Unity\Meetings\Interfaces\MeetingFinder;
use Unity\Meetings\MeetingQuery;

/**
 * Finds meetings by turning a query into the arguments WordPress takes.
 *
 * All but one of the conditions. A meeting is online by its attendance option
 * or by a code in its list of types, which no meta query can ask about. So
 * that one is settled on the meetings themselves, and the page is cut from
 * what is left: cutting it first would leave pages short and totals wrong.
 */
final class TsmlMeetingFinder implements MeetingFinder
{
    public function __construct(private readonly TsmlMeetingRepository $repository)
    {
    }

    public function find(MeetingQuery $query): array
    {
        if ($query->ids === []) {
            return [];
        }

        if ($query->online === null) {
            return $this->repository->findAll($this->arguments($query));
        }

        $matching = $this->attended($query, $query->online);

        return $query->page === null ? $matching : $query->page->of($matching);
    }

    public function count(MeetingQuery $query): int
    {
        if ($query->ids === []) {
            return 0;
        }

        return $query->online === null
            ? $this->repository->count($this->arguments($query))
            : count($this->attended($query, $query->online));
    }

    /**
     * The meetings on every page that are held online, or are not.
     *
     * @return array<int, Meeting>
     */
    private function attended(MeetingQuery $query, bool $online): array
    {
        $everyPage = ['posts_per_page' => -1] + $this->arguments($query);
        unset($everyPage['paged']);

        return array_values(array_filter(
            $this->repository->findAll($everyPage),
            static fn (Meeting $meeting): bool => $meeting->isOnline() === $online
        ));
    }

    /** @return array<string, mixed> */
    private function arguments(MeetingQuery $query): array
    {
        $meta = [];

        if ($query->groupId !== null) {
            $meta[] = PostQueryArguments::clause(TsmlMeetingFields::GROUP_META_KEY, $query->groupId);
        }

        if ($query->day !== null) {
            $meta[] = PostQueryArguments::clause('day', (string) $query->day);
        }

        return PostQueryArguments::from($query->ids, $query->search, page: $query->page, meta: $meta);
    }
}
