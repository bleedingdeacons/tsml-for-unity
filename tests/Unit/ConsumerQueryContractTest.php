<?php

declare(strict_types=1);

namespace TsmlForUnity\Tests\Unit;

use BleedingDeacons\WpMocks\WpState;
use Brain\Monkey\Functions;
use TsmlForUnity\Groups\TsmlGroupFields;
use TsmlForUnity\Groups\TsmlGroupRepository;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingFields;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingGroupAttendanceFactory;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingGroupAttendanceRepository;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingOfficerAttendanceFactory;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingOfficerAttendanceRepository;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingRepository;
use TsmlForUnity\Meetings\TsmlMeetingFields;
use TsmlForUnity\Meetings\TsmlMeetingRepository;
use TsmlForUnity\Members\TsmlMemberFields;
use TsmlForUnity\Members\TsmlMemberRepository;
use TsmlForUnity\Positions\TsmlPositionFields;
use TsmlForUnity\Positions\TsmlPositionRepository;
use TsmlForUnity\PrivacyPolicies\TsmlPrivacyPolicyFields;
use TsmlForUnity\PrivacyPolicies\TsmlPrivacyPolicyRepository;
use TsmlForUnity\Tests\Support\FakeWpdb;
use Unity\Groups\Interfaces\GroupFactory;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingFactory;
use Unity\Meetings\Interfaces\Meeting;
use Unity\Meetings\Interfaces\MeetingFactory;
use Unity\Members\Interfaces\Member;
use Unity\Members\Interfaces\MemberFactory;
use Unity\Positions\Interfaces\PositionFactory;
use Unity\PrivacyPolicies\Interfaces\PrivacyPolicyFactory;

/*
 * The queries other plugins send through Unity's repositories, pinned.
 *
 * Amber, Integrity, Reconcile, Scrutiny and Sentinel pass get_posts()
 * arguments across Unity's contracts. Those arguments are due to be replaced
 * by named finder methods, which must ask WordPress for exactly what is asked
 * here. Every row is a real call site, and the whole argument array is
 * compared: an ordering or a limit gained on the way changes the result of a
 * paged API that Register syncs from.
 *
 * This records what happens today, including what looks wrong. Such rows say
 * so. Change one only together with the behaviour, on purpose.
 */

/** @return array{class-string, class-string, string} Repository, its factory, its post type */
function consumerQueryTarget(string $model): array
{
    return match ($model) {
        'group' => [TsmlGroupRepository::class, GroupFactory::class, TsmlGroupFields::POST_TYPE],
        'meeting' => [TsmlMeetingRepository::class, MeetingFactory::class, TsmlMeetingFields::POST_TYPE],
        'member' => [TsmlMemberRepository::class, MemberFactory::class, TsmlMemberFields::POST_TYPE],
        'position' => [TsmlPositionRepository::class, PositionFactory::class, TsmlPositionFields::POST_TYPE],
        'intergroup meeting' => [
            TsmlIntergroupMeetingRepository::class,
            IntergroupMeetingFactory::class,
            TsmlIntergroupMeetingFields::POST_TYPE,
        ],
        'privacy policy' => [
            TsmlPrivacyPolicyRepository::class,
            PrivacyPolicyFactory::class,
            TsmlPrivacyPolicyFields::POST_TYPE,
        ],
    };
}

/** Answer get_posts() with these posts, recording what each call asked for. */
function consumerQueryAnswer(string $postType, int ...$ids): void
{
    test()->asked = [];

    foreach ($ids as $id) {
        WpState::$posts[$id] = new \WP_Post(['ID' => $id, 'post_type' => $postType]);
    }

    Functions\when('get_posts')->alias(static function (array $args) use ($ids): array {
        // Assigned whole: test() hands back a copy, so appending is lost.
        test()->asked = [...test()->asked, $args];

        return array_map(static fn (int $id): object => (object) ['ID' => $id], $ids);
    });
}

/** A clause as Integrity writes it. */
function consumerQueryClause(string $key, mixed $value, string $compare = '='): array
{
    return ['key' => $key, 'value' => $value, 'compare' => $compare];
}

/** What a meeting query adds to the defaults every other model has. */
const CONSUMER_QUERY_MEETING_DEFAULTS = ['orderby' => 'title', 'order' => 'ASC'];

dataset('findAll call sites', [
    // ── By a list of IDs ──────────────────────────────────────────
    'Integrity: groups by id' => [
        'group',
        ['post__in' => [3, 1], 'posts_per_page' => -1],
        ['post__in' => [3, 1], 'posts_per_page' => -1],
    ],
    'Integrity: meetings by id' => [
        'meeting',
        ['post__in' => [3, 1], 'posts_per_page' => -1],
        ['post__in' => [3, 1], 'posts_per_page' => -1] + CONSUMER_QUERY_MEETING_DEFAULTS,
    ],
    'Integrity: members by id' => [
        'member',
        ['post__in' => [3, 1], 'posts_per_page' => -1],
        ['post__in' => [3, 1], 'posts_per_page' => -1],
    ],
    'Integrity: positions by id' => [
        'position',
        ['post__in' => [3, 1], 'posts_per_page' => -1],
        ['post__in' => [3, 1], 'posts_per_page' => -1],
    ],
    'Integrity: does this position exist' => [
        'position',
        ['post__in' => [9], 'posts_per_page' => 1],
        ['post__in' => [9], 'posts_per_page' => 1],
    ],
    'Sentinel: members and groups by id leave the limit to the default' => [
        'member',
        ['post__in' => [3, 1]],
        ['post__in' => [3, 1], 'posts_per_page' => -1],
    ],
    'Amber: committee members by id, by title' => [
        'member',
        ['post__in' => [3, 1], 'orderby' => 'title', 'order' => 'ASC'],
        ['post__in' => [3, 1], 'orderby' => 'title', 'order' => 'ASC', 'posts_per_page' => -1],
    ],

    // ── Paged lists. No order is sent, so WordPress's own applies ──
    'Integrity: a page of groups' => [
        'group',
        ['posts_per_page' => 500, 'paged' => 2],
        ['posts_per_page' => 500, 'paged' => 2],
    ],
    'Integrity: groups by search and district' => [
        'group',
        [
            'posts_per_page' => 100,
            'paged' => 1,
            's' => 'hope',
            'meta_query' => [consumerQueryClause('district_id', 4) + ['type' => 'NUMERIC']],
        ],
        [
            'posts_per_page' => 100,
            'paged' => 1,
            's' => 'hope',
            'meta_query' => [consumerQueryClause('district_id', 4) + ['type' => 'NUMERIC']],
        ],
    ],
    'Integrity: members by search' => [
        'member',
        ['posts_per_page' => 100, 'paged' => 1, 's' => 'alex'],
        ['posts_per_page' => 100, 'paged' => 1, 's' => 'alex'],
    ],
    // Looks wrong: nothing here stores 'home_group'. See the test below.
    'Integrity: members by home group' => [
        'member',
        ['posts_per_page' => 100, 'paged' => 1, 'meta_query' => [consumerQueryClause('home_group', 12)]],
        ['posts_per_page' => 100, 'paged' => 1, 'meta_query' => [consumerQueryClause('home_group', 12)]],
    ],
    'Integrity: positions by search' => [
        'position',
        ['posts_per_page' => 100, 'paged' => 1, 's' => 'chair'],
        ['posts_per_page' => 100, 'paged' => 1, 's' => 'chair'],
    ],
    'Integrity: meetings of a group, by search' => [
        'meeting',
        ['posts_per_page' => 100, 'paged' => 1, 'meta_query' => [consumerQueryClause('group_id', 7)], 's' => 'step'],
        [
            'posts_per_page' => 100,
            'paged' => 1,
            'meta_query' => [consumerQueryClause('group_id', 7)],
            's' => 'step',
        ] + CONSUMER_QUERY_MEETING_DEFAULTS,
    ],
    'Integrity: intergroup meetings between two dates' => [
        'intergroup meeting',
        [
            'posts_per_page' => 100,
            'paged' => 1,
            'meta_query' => [
                consumerQueryClause('intergroup-meeting_date', '20260101', '>='),
                consumerQueryClause('intergroup-meeting_date', '20261231', '<='),
                'relation' => 'AND',
            ],
        ],
        [
            'posts_per_page' => 100,
            'paged' => 1,
            'meta_query' => [
                consumerQueryClause('intergroup-meeting_date', '20260101', '>='),
                consumerQueryClause('intergroup-meeting_date', '20261231', '<='),
                'relation' => 'AND',
            ],
        ],
    ],
    'Sentinel: a directory page, by title' => [
        'member',
        ['posts_per_page' => 50, 'paged' => 2, 'orderby' => 'title', 'order' => 'ASC', 's' => 'alex'],
        ['posts_per_page' => 50, 'paged' => 2, 'orderby' => 'title', 'order' => 'ASC', 's' => 'alex'],
    ],

    // ── One-offs ──────────────────────────────────────────────────
    'Amber: every meeting' => [
        'meeting',
        ['posts_per_page' => -1],
        ['posts_per_page' => -1] + CONSUMER_QUERY_MEETING_DEFAULTS,
    ],
    'Amber: members in no committee' => [
        'member',
        [
            'orderby' => 'title',
            'order' => 'ASC',
            'tax_query' => [['taxonomy' => 'committee', 'operator' => 'NOT EXISTS']],
        ],
        [
            'orderby' => 'title',
            'order' => 'ASC',
            'tax_query' => [['taxonomy' => 'committee', 'operator' => 'NOT EXISTS']],
            'posts_per_page' => -1,
        ],
    ],
    "Amber: today's intergroup meeting" => [
        'intergroup meeting',
        ['meta_key' => '_intergroup_meeting_date_sortable', 'meta_value' => '2026-12-23'],
        ['meta_key' => '_intergroup_meeting_date_sortable', 'meta_value' => '2026-12-23', 'posts_per_page' => -1],
    ],
    'Reconcile: a member by anonymous name' => [
        'member',
        [
            'meta_query' => [consumerQueryClause(TsmlMemberFields::FIELD_ANONYMOUS_NAME, 'Alex A')],
            'numberposts' => 1,
        ],
        [
            'meta_query' => [consumerQueryClause(TsmlMemberFields::FIELD_ANONYMOUS_NAME, 'Alex A')],
            'numberposts' => 1,
            'posts_per_page' => 1,
        ],
    ],
    'Scrutiny: trashed members' => [
        'member',
        ['post_status' => 'trash'],
        ['post_status' => 'trash', 'posts_per_page' => -1],
    ],
    'Scrutiny: privacy policies, newest first' => [
        'privacy policy',
        ['orderby' => 'date', 'order' => 'DESC'],
        ['orderby' => 'date', 'order' => 'DESC', 'posts_per_page' => -1],
    ],
]);

test('a consumer query reaches WordPress as written, over the defaults', function (
    string $model,
    array $args,
    array $expected
) {
    [$repository, $factory, $postType] = consumerQueryTarget($model);
    consumerQueryAnswer($postType);

    (new $repository($this->createMock($factory)))->findAll($args);

    // toEqual: the order of the keys means nothing to WordPress, and every
    // key and value is still compared.
    expect($this->asked)->toEqual([
        $expected + ['post_type' => $postType, 'post_status' => 'publish'],
    ]);
})->with('findAll call sites');

test('a consumer total uses the same filters and ignores the page', function (
    string $model,
    array $args,
    array $expected
) {
    [$repository, $factory, $postType] = consumerQueryTarget($model);
    consumerQueryAnswer($postType, 1, 2, 3);

    $total = (new $repository($this->createMock($factory)))->count($args);

    expect($total)->toBe(3)
        ->and($this->asked)->toEqual([
            ['fields' => 'ids', 'posts_per_page' => -1]
                + $expected
                + ['post_type' => $postType, 'post_status' => 'publish'],
        ]);
})->with('findAll call sites');

test('results keep the order WordPress gave them', function () {
    consumerQueryAnswer(TsmlMemberFields::POST_TYPE, 30, 10, 20);

    $factory = $this->createMock(MemberFactory::class);
    $factory->method('createFromSource')->willReturnCallback(function (int $id): Member {
        $member = $this->createMock(Member::class);
        $member->method('getId')->willReturn($id);

        return $member;
    });

    $ids = array_map(
        static fn (Member $member): int => $member->getId(),
        (new TsmlMemberRepository($factory))->findAll(['post__in' => [10, 20, 30]])
    );

    expect($ids)->toBe([30, 10, 20]);
});

test('integrity filters members on a key that is not the home group field', function () {
    // GET /members?home_group_id= asks for 'home_group'. Members keep their
    // home group under the field below, so the filter cannot match on it. The
    // finder that replaces the query must use the field; this then goes.
    expect(TsmlMemberFields::FIELD_HOME_GROUP)->toBe('home-layout-group_home-group')
        ->not->toBe('home_group');
});

// ─── Meetings by day and by attendance ──────────────────────────
test('integrity asks for a day on top of its own clauses', function () {
    consumerQueryAnswer(TsmlMeetingFields::POST_TYPE);

    (new TsmlMeetingRepository($this->createMock(MeetingFactory::class)))->findByDay(2, [
        'posts_per_page' => 100,
        'paged' => 1,
        'meta_query' => [consumerQueryClause('attendance_option', 'online')],
    ]);

    expect($this->asked)->toEqual([[
        'post_type' => TsmlMeetingFields::POST_TYPE,
        'post_status' => 'publish',
        'posts_per_page' => 100,
        'paged' => 1,
        'orderby' => 'title',
        'order' => 'ASC',
        'meta_query' => [
            consumerQueryClause('attendance_option', 'online'),
            'relation' => 'AND',
            consumerQueryClause('day', '2'),
        ],
    ]]);
});

test('online and in person meetings are picked out after the page is cut', function () {
    // Looks wrong: the page is taken first, so a page of three holds only
    // however many of those three match.
    consumerQueryAnswer(TsmlMeetingFields::POST_TYPE, 1, 2, 3);

    $factory = $this->createMock(MeetingFactory::class);
    $factory->method('createFromSource')->willReturnCallback(function (array $source): Meeting {
        $meeting = $this->createMock(Meeting::class);
        $meeting->method('isOnline')->willReturn($source['id'] === 2);

        return $meeting;
    });

    $repository = new TsmlMeetingRepository($factory);

    expect($repository->findOnline(['posts_per_page' => 3, 'paged' => 1]))->toHaveCount(1)
        ->and($repository->findInPerson(['posts_per_page' => 3, 'paged' => 1]))->toHaveCount(2)
        ->and($this->asked[0])->not->toHaveKey('meta_query')
        ->and($this->asked[0]['posts_per_page'])->toBe(3);
});

test('meetings asked for without a limit stop at a hundred', function () {
    // Integrity drops the page to total its online meetings and counts what
    // comes back, so that total is taken from the first hundred meetings.
    consumerQueryAnswer(TsmlMeetingFields::POST_TYPE);

    (new TsmlMeetingRepository($this->createMock(MeetingFactory::class)))->findOnline([]);

    expect($this->asked[0]['posts_per_page'])->toBe(100);
});

// ─── Attendance registers ───────────────────────────────────────
test('amber reads a register by label or officer, in the order it was entered', function (
    string $repository,
    string $factory,
    array $args,
    string $where
) {
    Functions\when('esc_sql')->returnArg();
    $previous = $GLOBALS['wpdb'] ?? null;
    $GLOBALS['wpdb'] = $wpdb = new FakeWpdb();

    try {
        (new $repository($this->createMock($factory)))->findAll($args);
    } finally {
        $GLOBALS['wpdb'] = $previous;
    }

    expect($wpdb->queries)->toHaveCount(1)
        ->and($wpdb->lastQuery())->toEndWith(" WHERE {$where} ORDER BY id ASC");
})->with([
    'groups by label' => [
        TsmlIntergroupMeetingGroupAttendanceRepository::class,
        TsmlIntergroupMeetingGroupAttendanceFactory::class,
        ['meeting_label' => 'July 2026'],
        "meeting_label = 'July 2026'",
    ],
    'officers by label' => [
        TsmlIntergroupMeetingOfficerAttendanceRepository::class,
        TsmlIntergroupMeetingOfficerAttendanceFactory::class,
        ['meeting_label' => 'July 2026'],
        "meeting_label = 'July 2026'",
    ],
    'officers by position' => [
        TsmlIntergroupMeetingOfficerAttendanceRepository::class,
        TsmlIntergroupMeetingOfficerAttendanceFactory::class,
        ['officer_id' => 9],
        'officer_id = 9',
    ],
]);
