<?php

declare(strict_types=1);

namespace TsmlForUnity\Tests\Unit;

use BleedingDeacons\WpMocks\WpState;
use Brain\Monkey\Functions;
use Closure;
use InvalidArgumentException;
use TsmlForUnity\Committees\TsmlCommittee;
use TsmlForUnity\Committees\TsmlCommitteeFactory;
use TsmlForUnity\Committees\TsmlCommitteeFields;
use TsmlForUnity\Committees\TsmlCommitteeRepository;
use TsmlForUnity\ExtendedValues\ExtendedValueMeta;
use TsmlForUnity\Groups\TsmlGroup;
use TsmlForUnity\Groups\TsmlGroupFields;
use TsmlForUnity\Groups\TsmlGroupRepository;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeeting;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingFields;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingRepository;
use TsmlForUnity\Locations\TsmlLocation;
use TsmlForUnity\Locations\TsmlLocationFields;
use TsmlForUnity\Locations\TsmlLocationRepository;
use TsmlForUnity\Meetings\TsmlMeeting;
use TsmlForUnity\Meetings\TsmlMeetingFields;
use TsmlForUnity\Meetings\TsmlMeetingRepository;
use TsmlForUnity\Members\TsmlMember;
use TsmlForUnity\Members\TsmlMemberFields;
use TsmlForUnity\Positions\TsmlPosition;
use TsmlForUnity\Positions\TsmlPositionFields;
use TsmlForUnity\Positions\TsmlPositionRepository;
use Unity\Core\Interfaces\KeyValueStoreInterface;
use Unity\Core\Interfaces\ValueLookup;
use Unity\Groups\Interfaces\GroupFactory;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingFactory;
use Unity\Locations\Interfaces\LocationFactory;
use Unity\Meetings\Interfaces\MeetingFactory;
use Unity\Positions\Interfaces\PositionFactory;
use Unity\Testing\Doubles\GroupStub;
use Unity\Testing\Doubles\LocationStub;
use Unity\Testing\Doubles\MeetingStub;
use Unity\Testing\Doubles\PositionStub;
use WP_Post;
use WP_Term;

/*
 * Unity extended values on every TSML model and repository.
 *
 * The member's own cases stay in TsmlMemberTest and TsmlMemberRepositoryTest;
 * these prove the shared traits and lookups behave the same on the rest.
 */

// ─── The storage format ─────────────────────────────────────────

it('keeps the member prefix as the one shared prefix', function () {
    expect(TsmlMemberFields::EXTENDED_VALUE_META_PREFIX)->toBe(ExtendedValueMeta::PREFIX)
        ->and(ExtendedValueMeta::PREFIX)->toBe('unity_kv_')
        ->and(ExtendedValueMeta::clause('ExternalId', 'x'))
        ->toBe(['key' => 'unity_kv_ExternalId', 'value' => 'x', 'compare' => '=']);
});

// ─── Post meta: every post-backed model ─────────────────────────

dataset('post-backed models', [
    'member' => [fn (int $id): KeyValueStoreInterface => new TsmlMember(id: $id)],
    'group' => [fn (int $id): KeyValueStoreInterface => new TsmlGroup(id: $id)],
    'meeting' => [fn (int $id): KeyValueStoreInterface => new TsmlMeeting(
        id: $id,
        name: '',
        slug: '',
        location: null,
        url: '',
        day: 0,
        dayOfWeek: '',
        time: '',
        endTime: '',
        types: [],
        state: '',
        online: false,
    )],
    'position' => [fn (int $id): KeyValueStoreInterface => new TsmlPosition(id: $id)],
    'location' => [fn (int $id): KeyValueStoreInterface => new TsmlLocation(id: $id)],
    'intergroup meeting' => [fn (int $id): KeyValueStoreInterface => new TsmlIntergroupMeeting(id: $id)],
]);

it('stores a value in post meta under the prefixed key, case kept', function (Closure $make) {
    $make(42)->setUnityExtendedValue('ExternalId', 'ext-42');

    expect(WpState::$postMeta[42]['unity_kv_ExternalId'] ?? null)->toBe('ext-42')
        ->and($make(42)->getUnityExtendedValue('ExternalId'))->toBe('ext-42')
        ->and($make(42)->getUnityExtendedValue('externalid'))->toBeNull()
        ->and($make(43)->getUnityExtendedValue('ExternalId'))->toBeNull();
})->with('post-backed models');

it('lists only its own values, sorted, and forgets a deleted one', function (Closure $make) {
    WpState::$postMeta[42] = [
        'some_acf_field' => ['ignored'],
        'unity_kv_Zeta' => ['z'],
        'unity_kv_ExternalId' => ['ext-42'],
        'unity_kv_bad key' => ['ignored'],
    ];

    expect($make(42)->allUnityExtendedValues())->toBe(['ExternalId' => 'ext-42', 'Zeta' => 'z']);

    $make(42)->deleteUnityExtendedValue('ExternalId');

    expect($make(42)->allUnityExtendedValues())->toBe(['Zeta' => 'z']);
})->with('post-backed models');

it('refuses an invalid key on a post-backed model', function (Closure $make) {
    $make(42)->setUnityExtendedValue('dash-ed', 'x');
})->with('post-backed models')->throws(InvalidArgumentException::class);

// ─── Term meta: committees ──────────────────────────────────────

/**
 * Term meta kept in an array: wp-mocks has no term meta, so the three calls
 * are stubbed over one shared store, shaped as WordPress returns it.
 */
function stubTermMeta(): void
{
    $store = [];

    Functions\when('update_term_meta')->alias(
        function (int $id, string $key, string $value) use (&$store): bool {
            $store[$id][$key] = $value;

            return true;
        }
    );
    Functions\when('delete_term_meta')->alias(
        function (int $id, string $key) use (&$store): bool {
            unset($store[$id][$key]);

            return true;
        }
    );
    Functions\when('get_term_meta')->alias(
        function (int $id, string $key = '', bool $single = false) use (&$store): mixed {
            if ($key === '') {
                return array_map(static fn (string $v): array => [$v], $store[$id] ?? []);
            }

            return $store[$id][$key] ?? ($single ? '' : []);
        }
    );
}

it('keeps a committee value in term meta, seen by every copy of the committee', function () {
    stubTermMeta();

    (new TsmlCommittee(id: 9))->setUnityExtendedValue('ExternalId', 'ext-9');
    (new TsmlCommittee(id: 9))->setUnityExtendedValue('Alpha', 'a');

    expect((new TsmlCommittee(id: 9))->getUnityExtendedValue('ExternalId'))->toBe('ext-9')
        ->and((new TsmlCommittee(id: 9))->allUnityExtendedValues())->toBe(['Alpha' => 'a', 'ExternalId' => 'ext-9'])
        ->and((new TsmlCommittee(id: 10))->getUnityExtendedValue('ExternalId'))->toBeNull();

    (new TsmlCommittee(id: 9))->deleteUnityExtendedValue('Alpha');

    expect((new TsmlCommittee(id: 9))->allUnityExtendedValues())->toBe(['ExternalId' => 'ext-9']);
});

it('refuses an invalid key on a committee', function () {
    (new TsmlCommittee(id: 9))->getUnityExtendedValue('');
})->throws(InvalidArgumentException::class);

// ─── findByValue(): every repository ────────────────────────────

/**
 * A repository whose query answers with the given ids, and whose factory
 * hydrates each id the way that repository's factory is called.
 *
 * @param array<int, int> $ids
 * @param array<string, mixed>|null $captured The query arguments, once run.
 * @return ValueLookup<KeyValueStoreInterface>
 */
function lookupRepository(Closure $mockFactory, string $which, array $ids, ?array &$captured): ValueLookup
{
    $posts = array_map(static fn (int $id): WP_Post => new WP_Post(['ID' => $id]), $ids);
    $capture = function (array $args) use (&$captured, $posts): array {
        $captured = $args;

        return $posts;
    };

    if ($which === 'committee') {
        Functions\expect('get_terms')->andReturnUsing(function (array $args) use (&$captured, $ids): array {
            $captured = $args;

            return array_map(static fn (int $id): WP_Term => new WP_Term([
                'term_id' => $id,
                'name' => 'Committee ' . $id,
                'slug' => 'committee-' . $id,
                'taxonomy' => TsmlCommitteeFields::TAXONOMY,
                'parent' => 0,
            ]), $ids);
        });

        return new TsmlCommitteeRepository(new TsmlCommitteeFactory());
    }

    Functions\expect('get_posts')->andReturnUsing($capture);

    $postType = match ($which) {
        'group' => TsmlGroupFields::POST_TYPE,
        'position' => TsmlPositionFields::POST_TYPE,
        'location' => TsmlLocationFields::POST_TYPE,
        'meeting' => TsmlMeetingFields::POST_TYPE,
        'intergroup meeting' => TsmlIntergroupMeetingFields::POST_TYPE,
    };

    foreach ($ids as $id) {
        WpState::$posts[$id] = new WP_Post(['ID' => $id, 'post_type' => $postType]);
    }

    return match ($which) {
        'group' => new TsmlGroupRepository($mockFactory(
            GroupFactory::class,
            static fn (int $id) => new GroupStub(id: $id),
        )),
        'position' => new TsmlPositionRepository($mockFactory(
            PositionFactory::class,
            static fn (int $id) => new PositionStub(id: $id),
        )),
        'location' => new TsmlLocationRepository($mockFactory(
            LocationFactory::class,
            static fn (int $id) => new LocationStub(id: $id),
        )),
        'meeting' => new TsmlMeetingRepository($mockFactory(
            MeetingFactory::class,
            static fn (array $source) => new MeetingStub(id: (int) $source['id']),
        )),
        'intergroup meeting' => new TsmlIntergroupMeetingRepository($mockFactory(
            IntergroupMeetingFactory::class,
            static fn (int $id) => new TsmlIntergroupMeeting(id: $id),
        )),
    };
}

dataset('repositories', ['group', 'meeting', 'position', 'location', 'intergroup meeting', 'committee']);

beforeEach(function () {
    // Handed to lookupRepository(), which runs outside the test case and so
    // cannot reach createMock() itself.
    $this->mockFactory = function (string $class, Closure $build): object {
        $factory = $this->createMock($class);
        $factory->method('createFromSource')->willReturnCallback($build);

        return $factory;
    };
});

it('finds the one carrier, asking for two by the prefixed meta key', function (string $which) {
    $captured = null;

    $found = lookupRepository($this->mockFactory, $which, [7], $captured)->findByValue('ExternalId', 'ext-7');

    $limit = $captured['number'] ?? $captured['posts_per_page'] ?? $captured['numberposts'] ?? null;

    expect($found?->getId())->toBe(7)
        ->and($limit)->toBe(2)
        ->and($captured['meta_query'] ?? null)
        ->toBe([['key' => 'unity_kv_ExternalId', 'value' => 'ext-7', 'compare' => '=']]);
})->with('repositories');

it('refuses to choose between two carriers', function (string $which) {
    $captured = null;

    expect(lookupRepository($this->mockFactory, $which, [7, 8], $captured)->findByValue('ExternalId', 'shared'))->toBeNull();
})->with('repositories');

it('answers an empty value with null unqueried, and refuses a bad key', function (string $which) {
    Functions\expect('get_posts')->never();
    Functions\expect('get_terms')->never();

    $repository = match ($which) {
        'group' => new TsmlGroupRepository($this->createMock(GroupFactory::class)),
        'meeting' => new TsmlMeetingRepository($this->createMock(MeetingFactory::class)),
        'position' => new TsmlPositionRepository($this->createMock(PositionFactory::class)),
        'location' => new TsmlLocationRepository($this->createMock(LocationFactory::class)),
        'intergroup meeting' => new TsmlIntergroupMeetingRepository($this->createMock(IntergroupMeetingFactory::class)),
        'committee' => new TsmlCommitteeRepository(new TsmlCommitteeFactory()),
    };

    expect($repository->findByValue('ExternalId', ''))->toBeNull();

    $repository->findByValue('bad key', 'x');
})->with('repositories')->throws(InvalidArgumentException::class);
