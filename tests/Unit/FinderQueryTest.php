<?php

declare(strict_types=1);

namespace TsmlForUnity\Tests\Unit;

use BleedingDeacons\WpMocks\WpState;
use Brain\Monkey\Functions;
use DateTimeImmutable;
use TsmlForUnity\Groups\TsmlGroupFields;
use TsmlForUnity\Groups\TsmlGroupFinder;
use TsmlForUnity\Groups\TsmlGroupRepository;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingFields;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingFinder;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingGroupAttendanceFactory;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingGroupAttendanceRepository;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingOfficerAttendanceFactory;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingOfficerAttendanceRepository;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingRepository;
use TsmlForUnity\Meetings\TsmlMeetingFields;
use TsmlForUnity\Meetings\TsmlMeetingFinder;
use TsmlForUnity\Meetings\TsmlMeetingRepository;
use TsmlForUnity\Members\TsmlMemberFields;
use TsmlForUnity\Members\TsmlMemberFinder;
use TsmlForUnity\Members\TsmlMemberRepository;
use TsmlForUnity\Positions\TsmlPositionFields;
use TsmlForUnity\Positions\TsmlPositionFinder;
use TsmlForUnity\Positions\TsmlPositionRepository;
use TsmlForUnity\Repositories\PostQueryArguments;
use TsmlForUnity\Tests\Support\FakeWpdb;
use Unity\Core\Page;
use Unity\Core\RecordStatus;
use Unity\Groups\GroupQuery;
use Unity\Groups\Interfaces\GroupFactory;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingFactory;
use Unity\IntergroupMeetings\IntergroupMeetingQuery;
use Unity\Meetings\Interfaces\MeetingFactory;
use Unity\Meetings\MeetingQuery;
use Unity\Members\Interfaces\MemberFactory;
use Unity\Members\MemberQuery;
use Unity\Positions\Interfaces\PositionFactory;
use Unity\Positions\PositionQuery;
use Unity\Testing\Doubles\MeetingStub;

/*
 * What each finder asks WordPress for.
 *
 * The other half of ConsumerQueryContractTest. A row here named after a row
 * there is the same call site asked through a finder, and has to reach
 * WordPress as the same query. Where one differs, it says why.
 */

covers(
    PostQueryArguments::class,
    TsmlMemberFinder::class,
    TsmlGroupFinder::class,
    TsmlPositionFinder::class,
    TsmlMeetingFinder::class,
    TsmlIntergroupMeetingFinder::class
);

/** @return array{object, string} The finder a query is for, and its post type */
function finderFor(object $query): array
{
    [$finder, $repository, $factory, $postType] = match ($query::class) {
        MemberQuery::class => [
            TsmlMemberFinder::class, TsmlMemberRepository::class, MemberFactory::class, TsmlMemberFields::POST_TYPE,
        ],
        GroupQuery::class => [
            TsmlGroupFinder::class, TsmlGroupRepository::class, GroupFactory::class, TsmlGroupFields::POST_TYPE,
        ],
        PositionQuery::class => [
            TsmlPositionFinder::class,
            TsmlPositionRepository::class,
            PositionFactory::class,
            TsmlPositionFields::POST_TYPE,
        ],
        MeetingQuery::class => [
            TsmlMeetingFinder::class, TsmlMeetingRepository::class, MeetingFactory::class, TsmlMeetingFields::POST_TYPE,
        ],
        IntergroupMeetingQuery::class => [
            TsmlIntergroupMeetingFinder::class,
            TsmlIntergroupMeetingRepository::class,
            IntergroupMeetingFactory::class,
            TsmlIntergroupMeetingFields::POST_TYPE,
        ],
    };

    return [new $finder(new $repository(test()->createStub($factory))), $postType];
}

/** Answer get_posts() with these IDs, recording what each call asked for. */
function finderAnswer(int ...$ids): void
{
    test()->asked = [];

    Functions\when('get_posts')->alias(static function (array $args) use ($ids): array {
        // Assigned whole: test() hands back a copy, so appending is lost.
        test()->asked = [...test()->asked, $args];

        return array_map(static fn (int $id): object => (object) ['ID' => $id], $ids);
    });
}

const FINDER_BY_TITLE = ['orderby' => 'title', 'order' => 'ASC'];

dataset('finder queries', [
    // ── By a list of IDs ──────────────────────────────────────────
    'Integrity: groups by id' => [
        new GroupQuery(ids: [3, 1]),
        ['post__in' => [3, 1], 'posts_per_page' => -1],
    ],
    'Integrity: meetings by id' => [
        new MeetingQuery(ids: [3, 1]),
        ['post__in' => [3, 1], 'posts_per_page' => -1] + FINDER_BY_TITLE,
    ],
    'Integrity: members by id' => [
        new MemberQuery(ids: [3, 1]),
        ['post__in' => [3, 1], 'posts_per_page' => -1],
    ],
    'Integrity: positions by id' => [
        new PositionQuery(ids: [3, 1]),
        ['post__in' => [3, 1], 'posts_per_page' => -1],
    ],
    'Amber: committee members by id, by title' => [
        new MemberQuery(ids: [3, 1], sortedByName: true),
        ['post__in' => [3, 1], 'posts_per_page' => -1] + FINDER_BY_TITLE,
    ],

    // ── Paged lists ───────────────────────────────────────────────
    'Integrity: a page of groups' => [
        new GroupQuery(page: new Page(2, 500)),
        ['posts_per_page' => 500, 'paged' => 2],
    ],
    'Integrity: groups by search and district' => [
        new GroupQuery(search: 'hope', districtId: 4, page: new Page(1, 100)),
        [
            'posts_per_page' => 100,
            'paged' => 1,
            's' => 'hope',
            'meta_query' => [['key' => 'district_id', 'value' => 4, 'compare' => '=', 'type' => 'NUMERIC']],
        ],
    ],
    'Integrity: members by search' => [
        new MemberQuery(search: 'alex', page: new Page(1, 100)),
        ['posts_per_page' => 100, 'paged' => 1, 's' => 'alex'],
    ],
    // Differs on purpose. The old query asked for a key nothing is kept under,
    // so it never matched. ACF stores the group as a list: a:1:{i:0;s:2:"12";}
    'Integrity: members by home group' => [
        new MemberQuery(homeGroupId: 12, page: new Page(1, 100)),
        [
            'posts_per_page' => 100,
            'paged' => 1,
            'meta_query' => [[
                'relation' => 'OR',
                ['key' => 'home-layout-group_home-group', 'value' => '"12"', 'compare' => 'LIKE'],
                ['key' => 'home-layout-group_home-group', 'value' => '12', 'compare' => '='],
            ]],
        ],
    ],
    'Integrity: positions by search' => [
        new PositionQuery(search: 'chair', page: new Page(1, 100)),
        ['posts_per_page' => 100, 'paged' => 1, 's' => 'chair'],
    ],
    'Integrity: meetings of a group, by search' => [
        new MeetingQuery(search: 'step', groupId: 7, page: new Page(1, 100)),
        [
            'posts_per_page' => 100,
            'paged' => 1,
            'meta_query' => [['key' => 'group_id', 'value' => 7, 'compare' => '=']],
            's' => 'step',
        ] + FINDER_BY_TITLE,
    ],
    'Integrity: a day of meetings, Sunday included' => [
        new MeetingQuery(day: 0, page: new Page(1, 100)),
        [
            'posts_per_page' => 100,
            'paged' => 1,
            'meta_query' => [['key' => 'day', 'value' => '0', 'compare' => '=']],
        ] + FINDER_BY_TITLE,
    ],
    // Without the relation the old one spelled out: AND is WordPress's own.
    'Integrity: intergroup meetings between two dates' => [
        new IntergroupMeetingQuery(
            from: new DateTimeImmutable('2026-01-01'),
            to: new DateTimeImmutable('2026-12-31'),
            page: new Page(1, 100)
        ),
        [
            'posts_per_page' => 100,
            'paged' => 1,
            'meta_query' => [
                ['key' => 'intergroup-meeting_date', 'value' => '20260101', 'compare' => '>='],
                ['key' => 'intergroup-meeting_date', 'value' => '20261231', 'compare' => '<='],
            ],
        ],
    ],
    'Sentinel: a directory page, by title' => [
        new MemberQuery(search: 'alex', sortedByName: true, page: new Page(2, 50)),
        ['posts_per_page' => 50, 'paged' => 2, 's' => 'alex'] + FINDER_BY_TITLE,
    ],

    // ── One-offs ──────────────────────────────────────────────────
    'Amber: every meeting' => [
        new MeetingQuery(),
        ['posts_per_page' => -1] + FINDER_BY_TITLE,
    ],
    'Amber: members in no committee' => [
        new MemberQuery(withoutCommittee: true, sortedByName: true),
        [
            'posts_per_page' => -1,
            'tax_query' => [['taxonomy' => 'intergroup-committee', 'operator' => 'NOT EXISTS']],
        ] + FINDER_BY_TITLE,
    ],
    'Amber: members, drafts too' => [
        new MemberQuery(status: RecordStatus::Any),
        ['posts_per_page' => -1, 'post_status' => 'any'],
    ],
    'Amber: positions, drafts too' => [
        new PositionQuery(status: RecordStatus::Any),
        ['posts_per_page' => -1, 'post_status' => 'any'],
    ],
    'Amber: intergroup meetings, drafts too' => [
        new IntergroupMeetingQuery(status: RecordStatus::Any),
        ['posts_per_page' => -1, 'post_status' => 'any'],
    ],
    'Reconcile: a member by anonymous name' => [
        new MemberQuery(anonymousName: 'Alex A', page: new Page(1, 1)),
        [
            'posts_per_page' => 1,
            'paged' => 1,
            'meta_query' => [
                ['key' => 'about-layout-group_anonymous-name', 'value' => 'Alex A', 'compare' => '='],
            ],
        ],
    ],
    'Scrutiny: trashed members' => [
        new MemberQuery(status: RecordStatus::Trashed),
        ['posts_per_page' => -1, 'post_status' => 'trash'],
    ],
]);

test('a query reaches WordPress as the arguments it means', function (object $query, array $expected) {
    [$finder, $postType] = finderFor($query);
    finderAnswer();

    $finder->find($query);

    expect($this->asked)->toEqual([
        $expected + ['post_type' => $postType, 'post_status' => 'publish'],
    ]);
})->with('finder queries');

test('a total uses the same filters and ignores the page', function (object $query, array $expected) {
    [$finder, $postType] = finderFor($query);
    finderAnswer(1, 2, 3);

    expect($finder->count($query))->toBe(3)
        ->and($this->asked)->toEqual([
            ['fields' => 'ids', 'posts_per_page' => -1]
                + $expected
                + ['post_type' => $postType, 'post_status' => 'publish'],
        ]);
})->with('finder queries');

test('an empty list of ids finds nobody, and never asks', function (object $query) {
    // To WordPress an empty post__in is no condition, and answers with everyone.
    [$finder] = finderFor($query);
    finderAnswer(1, 2, 3);

    expect($finder->find($query))->toBe([])
        ->and($finder->count($query))->toBe(0)
        ->and($this->asked)->toBe([]);
})->with([
    [new MemberQuery(ids: [])],
    [new GroupQuery(ids: [])],
    [new PositionQuery(ids: [])],
    [new MeetingQuery(ids: [])],
]);

test('online and in person meetings are picked out before the page is cut', function () {
    // The odd ones are online. Differs on purpose from the repository, which
    // cuts first: its page of two holds only what matched among two, and its
    // total stops at the first hundred meetings.
    finderAnswer(1, 2, 3, 4, 5);

    foreach (range(1, 5) as $id) {
        WpState::$posts[$id] = new \WP_Post(['ID' => $id, 'post_type' => TsmlMeetingFields::POST_TYPE]);
    }

    $factory = $this->createStub(MeetingFactory::class);
    $factory->method('createFromSource')->willReturnCallback(
        static fn (array $source): MeetingStub => new MeetingStub(id: $source['id'], online: $source['id'] % 2 === 1)
    );
    $finder = new TsmlMeetingFinder(new TsmlMeetingRepository($factory));
    $ids = static fn (MeetingQuery $query): array => array_map(
        static fn (object $meeting): int => $meeting->getId(),
        $finder->find($query)
    );

    expect($ids(new MeetingQuery(online: true, page: new Page(1, 2))))->toBe([1, 3])
        ->and($ids(new MeetingQuery(online: true, page: new Page(2, 2))))->toBe([5])
        ->and($ids(new MeetingQuery(online: false)))->toBe([2, 4])
        ->and($finder->count(new MeetingQuery(online: true, page: new Page(1, 2))))->toBe(3)
        ->and($finder->count(new MeetingQuery(online: false, page: new Page(1, 1))))->toBe(2);

    foreach ($this->asked as $asked) {
        expect($asked['posts_per_page'])->toBe(-1)->and($asked)->not->toHaveKey('paged');
    }
});

test('a register is read by label or position, in the order it was entered', function (
    string $repository,
    string $factory,
    string $method,
    string|int $value,
    string $where
) {
    Functions\when('esc_sql')->returnArg();
    $previous = $GLOBALS['wpdb'] ?? null;
    $GLOBALS['wpdb'] = $wpdb = new FakeWpdb();

    try {
        (new $repository($this->createStub($factory)))->$method($value);
    } finally {
        $GLOBALS['wpdb'] = $previous;
    }

    expect($wpdb->queries)->toHaveCount(1)
        ->and($wpdb->lastQuery())->toEndWith(" WHERE {$where} ORDER BY id ASC");
})->with([
    'groups by label' => [
        TsmlIntergroupMeetingGroupAttendanceRepository::class,
        TsmlIntergroupMeetingGroupAttendanceFactory::class,
        'findByMeetingLabel',
        'July 2026',
        "meeting_label = 'July 2026'",
    ],
    'officers by label' => [
        TsmlIntergroupMeetingOfficerAttendanceRepository::class,
        TsmlIntergroupMeetingOfficerAttendanceFactory::class,
        'findByMeetingLabel',
        'July 2026',
        "meeting_label = 'July 2026'",
    ],
    'officers by position' => [
        TsmlIntergroupMeetingOfficerAttendanceRepository::class,
        TsmlIntergroupMeetingOfficerAttendanceFactory::class,
        'findByPosition',
        9,
        'officer_id = 9',
    ],
]);
