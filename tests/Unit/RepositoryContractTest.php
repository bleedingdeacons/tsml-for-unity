<?php

declare(strict_types=1);

namespace TsmlForUnity\Tests\Unit;

use BleedingDeacons\WpMocks\WpState;
use Brain\Monkey\Functions;
use TsmlForUnity\Groups\TsmlGroupFactory;
use TsmlForUnity\Groups\TsmlGroupFields;
use TsmlForUnity\Groups\TsmlGroupRepository;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingFactory;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingFields;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingRepository;
use TsmlForUnity\Locations\TsmlLocationFactory;
use TsmlForUnity\Locations\TsmlLocationFields;
use TsmlForUnity\Locations\TsmlLocationRepository;
use TsmlForUnity\Meetings\TsmlMeetingFactory;
use TsmlForUnity\Meetings\TsmlMeetingFields;
use TsmlForUnity\Meetings\TsmlMeetingRepository;
use TsmlForUnity\Members\TsmlMemberFactory;
use TsmlForUnity\Members\TsmlMemberFields;
use TsmlForUnity\Members\TsmlMemberRepository;
use TsmlForUnity\Positions\TsmlPositionFactory;
use TsmlForUnity\Positions\TsmlPositionFields;
use TsmlForUnity\Positions\TsmlPositionRepository;
use TsmlForUnity\PrivacyPolicies\TsmlPrivacyPolicyFactory;
use TsmlForUnity\PrivacyPolicies\TsmlPrivacyPolicyFields;
use TsmlForUnity\PrivacyPolicies\TsmlPrivacyPolicyRepository;

/*
 * The one contract every post-backed repository keeps.
 *
 * Seven repositories each wrote their own findAll() and count(), and they
 * drifted: the same arguments gave full models from one, nothing at all from
 * another and a warning from a third. Each rule here therefore runs against
 * all of them, through the real factories, and is about what comes back
 * rather than which arguments were passed on.
 *
 * Committees are terms, not posts, and are covered by their own spec.
 */

/** More posts than get_posts() returns by default (5), so a lost limit shows. */
const CONTRACT_POST_COUNT = 7;

/** An ID no post in the fixture has. */
const CONTRACT_UNKNOWN_ID = 999;

/** A post that exists, but is a page. */
const CONTRACT_PAGE_ID = 500;

/** Repository, the factory it builds through, and its post type. */
const CONTRACT_COUNTING_REPOSITORIES = [
    'group' => [TsmlGroupRepository::class, TsmlGroupFactory::class, TsmlGroupFields::POST_TYPE],
    'intergroup meeting' => [
        TsmlIntergroupMeetingRepository::class,
        TsmlIntergroupMeetingFactory::class,
        TsmlIntergroupMeetingFields::POST_TYPE,
    ],
    'meeting' => [TsmlMeetingRepository::class, TsmlMeetingFactory::class, TsmlMeetingFields::POST_TYPE],
    'member' => [TsmlMemberRepository::class, TsmlMemberFactory::class, TsmlMemberFields::POST_TYPE],
    'position' => [TsmlPositionRepository::class, TsmlPositionFactory::class, TsmlPositionFields::POST_TYPE],
    'privacy policy' => [
        TsmlPrivacyPolicyRepository::class,
        TsmlPrivacyPolicyFactory::class,
        TsmlPrivacyPolicyFields::POST_TYPE,
    ],
];

/**
 * Those, and location. Unity's LocationRepository contract has no count(), so
 * it is the one repository the counting rules cannot be asked of.
 */
const CONTRACT_REPOSITORIES = CONTRACT_COUNTING_REPOSITORIES + [
    'location' => [TsmlLocationRepository::class, TsmlLocationFactory::class, TsmlLocationFields::POST_TYPE],
];

/**
 * get_posts() as WordPress pages it: numberposts only counts when
 * posts_per_page is empty, and -1 ignores paged and offset altogether.
 *
 * wp-mocks' own double does not model paging, which is the whole question here.
 *
 * @param array<string, mixed> $args
 * @return array<int, \WP_Post|int>
 */
function contractGetPosts(array $args): array
{
    $args += ['numberposts' => 5, 'post_type' => 'post'];

    $perPage = (int) (empty($args['posts_per_page']) ? $args['numberposts'] : $args['posts_per_page']);

    $posts = array_values(array_filter(
        WpState::$posts,
        static fn (object $post): bool => $post->post_type === $args['post_type']
    ));

    if ($perPage !== -1) {
        $offset = $args['offset'] ?? (max(1, (int) ($args['paged'] ?? 1)) - 1) * $perPage;
        $posts = array_slice($posts, (int) $offset, $perPage);
    }

    if (($args['fields'] ?? '') === 'ids') {
        return array_map(static fn (object $post): int => $post->ID, $posts);
    }

    return $posts;
}

/**
 * Seed the posts, and build the repository over its real factory.
 *
 * @param class-string $repository
 * @param class-string $factory
 */
function contractRepository(string $repository, string $factory, string $postType): object
{
    foreach (range(1, CONTRACT_POST_COUNT) as $id) {
        WpState::$posts[$id] = new \WP_Post([
            'ID' => $id,
            'post_type' => $postType,
            'post_title' => 'Post ' . $id,
            'post_name' => 'post-' . $id,
            'post_status' => 'publish',
            'post_parent' => 0,
            'post_modified_gmt' => '2026-12-01 10:00:00',
        ]);
    }

    WpState::$posts[CONTRACT_PAGE_ID] = new \WP_Post([
        'ID' => CONTRACT_PAGE_ID,
        'post_type' => 'page',
        'post_title' => 'A page',
        'post_name' => 'a-page',
    ]);

    return new $repository(new $factory());
}

/**
 * @param array<int, object> $models
 * @return array<int, int>
 */
function contractIds(array $models): array
{
    return array_map(static fn (object $model): int => $model->getId(), $models);
}

beforeEach(function () {
    $this->queries = [];

    Functions\when('get_posts')->alias(function (array $args = []): array {
        $this->queries[] = $args;

        return contractGetPosts($args);
    });

    // ACF, with nothing stored in any field.
    Functions\when('get_field')->justReturn(null);
    Functions\when('get_fields')->justReturn([]);
});

// ─── findAll() ──────────────────────────────────────────────────
test('an ids only query still returns full models', function (string $repository, string $factory, string $postType) {
    $repository = contractRepository($repository, $factory, $postType);

    $models = $repository->findAll();

    expect(contractIds($models))->toBe(range(1, CONTRACT_POST_COUNT))
        // 'fields' is about how the posts are fetched; it must not change
        // what the caller is handed.
        ->and($repository->findAll(['fields' => 'ids']))->toEqual($models);
})->with(CONTRACT_REPOSITORIES);

test('a paged query returns that page', function (string $repository, string $factory, string $postType) {
    $repository = contractRepository($repository, $factory, $postType);

    $page = ['posts_per_page' => 3, 'paged' => 2];

    expect(contractIds($repository->findAll($page)))->toBe([4, 5, 6])
        ->and(contractIds($repository->findAll($page + ['fields' => 'ids'])))->toBe([4, 5, 6]);
})->with(CONTRACT_REPOSITORIES);

// ─── count() ────────────────────────────────────────────────────
test('a count ignores paging and returns the full total', function (
    string $repository,
    string $factory,
    string $postType
) {
    $repository = contractRepository($repository, $factory, $postType);

    // An API endpoint passes one set of arguments to both findAll() and
    // count(), and divides the total by the page size to get its page count.
    expect($repository->count())->toBe(CONTRACT_POST_COUNT)
        ->and($repository->count(['posts_per_page' => 3, 'paged' => 1]))->toBe(CONTRACT_POST_COUNT)
        ->and($repository->count(['posts_per_page' => 3, 'paged' => 3]))->toBe(CONTRACT_POST_COUNT)
        ->and($repository->count(['posts_per_page' => 3, 'offset' => 6]))->toBe(CONTRACT_POST_COUNT)
        ->and($repository->count(['numberposts' => 3]))->toBe(CONTRACT_POST_COUNT);
})->with(CONTRACT_COUNTING_REPOSITORIES);

test('a count never loads whole posts', function (string $repository, string $factory, string $postType) {
    $repository = contractRepository($repository, $factory, $postType);

    $repository->count(['fields' => 'all']);

    expect($this->queries)->toHaveCount(1)
        ->and($this->queries[0]['fields'])->toBe('ids');
})->with(CONTRACT_COUNTING_REPOSITORIES);

// ─── findById() ─────────────────────────────────────────────────
test('an unknown id or another post type is null', function (string $repository, string $factory, string $postType) {
    $repository = contractRepository($repository, $factory, $postType);

    expect($repository->findById(1)?->getId())->toBe(1)
        ->and($repository->findById(CONTRACT_UNKNOWN_ID))->toBeNull()
        ->and($repository->findById(CONTRACT_PAGE_ID))->toBeNull();
})->with(CONTRACT_REPOSITORIES);
