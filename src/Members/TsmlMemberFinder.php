<?php

declare(strict_types=1);

namespace TsmlForUnity\Members;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use TsmlForUnity\Committees\TsmlCommitteeFields;
use TsmlForUnity\Repositories\PostQueryArguments;
use Unity\Members\Interfaces\MemberFinder;
use Unity\Members\MemberQuery;

/**
 * Finds members by turning a query into the arguments WordPress takes.
 */
final class TsmlMemberFinder implements MemberFinder
{
    public function __construct(private readonly TsmlMemberRepository $repository)
    {
    }

    public function find(MemberQuery $query): array
    {
        return $query->ids === [] ? [] : $this->repository->findAll($this->arguments($query));
    }

    public function count(MemberQuery $query): int
    {
        return $query->ids === [] ? 0 : $this->repository->count($this->arguments($query));
    }

    /** @return array<string, mixed> */
    private function arguments(MemberQuery $query): array
    {
        $meta = [];

        if ($query->homeGroupId !== null) {
            $meta[] = $this->belongsTo($query->homeGroupId);
        }

        if ($query->anonymousName !== null) {
            $meta[] = PostQueryArguments::clause(TsmlMemberFields::FIELD_ANONYMOUS_NAME, $query->anonymousName);
        }

        $args = PostQueryArguments::from($query->ids, $query->search, $query->status, $query->page, $meta);

        if ($query->withoutCommittee) {
            $args['tax_query'] = [['taxonomy' => TsmlCommitteeFields::TAXONOMY, 'operator' => 'NOT EXISTS']];
        }

        // The post title is the anonymous name.
        return $query->sortedByName ? $args + ['orderby' => 'title', 'order' => 'ASC'] : $args;
    }

    /**
     * ACF keeps the home group as a list of one, and quotes the ID in it so
     * that one can be told from another that starts the same. A plain ID is
     * what a field written without ACF holds; the member reads both.
     *
     * @return array<int|string, mixed>
     */
    private function belongsTo(int $groupId): array
    {
        return [
            'relation' => 'OR',
            PostQueryArguments::clause(TsmlMemberFields::FIELD_HOME_GROUP, '"' . $groupId . '"', 'LIKE'),
            PostQueryArguments::clause(TsmlMemberFields::FIELD_HOME_GROUP, (string) $groupId),
        ];
    }
}
