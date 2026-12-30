<?php

declare(strict_types=1);

namespace TsmlForUnity\Tests\Unit;

use TsmlForUnity\Tests\Support\WpdbStub;
use TsmlForUnity\Plugin;
use Unity\Testing\Doubles\FakeContainer;
use Unity\Committees\Interfaces\Committee;
use Unity\Committees\Interfaces\CommitteeFactory;
use Unity\Committees\Interfaces\CommitteeRepository;
use Unity\Core\Interfaces\Configuration;
use Unity\Core\Interfaces\PostTypes;
use Unity\Groups\Interfaces\Group;
use Unity\Groups\Interfaces\GroupContactWriter;
use Unity\Groups\Interfaces\GroupFactory;
use Unity\Groups\Interfaces\GroupFinder;
use Unity\Groups\Interfaces\GroupRepository;
use Unity\IntergroupMeetings\Interfaces\GroupAttendanceFinder;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeeting;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingFinder;
use Unity\IntergroupMeetings\Interfaces\OfficerAttendanceFinder;
use Unity\Locations\Interfaces\LocationFactory;
use Unity\Locations\Interfaces\LocationRepository;
use Unity\Meetings\Interfaces\Meeting;
use Unity\Meetings\Interfaces\MeetingFactory;
use Unity\Meetings\Interfaces\MeetingFinder;
use Unity\Meetings\Interfaces\MeetingRepository;
use Unity\Members\Interfaces\Member;
use Unity\Members\Interfaces\MemberFactory;
use Unity\Members\Interfaces\MemberFinder;
use Unity\Members\Interfaces\MemberRepository;
use Unity\Positions\Interfaces\Position;
use Unity\Positions\Interfaces\PositionFactory;
use Unity\Positions\Interfaces\PositionFinder;
use Unity\Positions\Interfaces\PositionRepository;
use Unity\PrivacyPolicies\Interfaces\PrivacyPolicy;

/*
 * Tests for the plugin's Unity integration.
 *
 * registerWithUnity() is pure wiring: it hands Unity a closure per service.
 * Asserting only that register() was called would leave every closure
 * unexecuted, and the closures are where the wiring actually lives — which
 * dependencies are optional, and what each constructor is handed. So these
 * tests use a resolving container double and then *build* every registered
 * service, which is the only way to prove the graph is constructible.
 */

covers(\TsmlForUnity\Plugin::class);

beforeEach(function () {
    $this->storedConfig = [];

    $this->config = $this->createMock(Configuration::class);
    $this->config->method('setConfig')
        ->willReturnCallback(function (string $key, array $source): void {
            $this->storedConfig[$key] = $source;
        });

    $this->container = new FakeContainer();
    $this->container->prime(Configuration::class, $this->config);

    // The credential repository takes a wpdb, so building the graph
    // needs one in the global the closure reads. Restored in tearDown
    // rather than left behind: this file builds every service the
    // plugin registers, and a global set by one test leaking into the
    // next is exactly the kind of thing that makes that useful test
    // pass for the wrong reason.
    $this->previousWpdb = $GLOBALS['wpdb'] ?? null;
    $GLOBALS['wpdb'] = new WpdbStub();
});

afterEach(function () {
    $GLOBALS['wpdb'] = $this->previousWpdb;
});

// ─── the Unity this plugin needs ────────────────────────────────
test('only a new enough Unity is supported', function (?string $version, bool $supported) {
    expect(Plugin::supportsUnity($version))->toBe($supported);
})->with([
    'none, or stood down by its kill switch' => [null, false],
    'too old' => ['2.509.9', false],
    'too old, though it sorts later as text' => ['2.99.9', false],
    'the minimum' => [Plugin::MINIMUM_UNITY_VERSION, true],
    'a later fix' => ['2.510.1', true],
    'a later feature' => ['2.511.0', true],
]);

test('the running Unity is read from the version it declares', function () {
    expect(Plugin::unityIsAvailable())->toBe(Plugin::supportsUnity(UNITY_VERSION));
});

// ─── registerWithUnity ──────────────────────────────────────────
it('registers the core factories and repositories', function () {
    Plugin::registerWithUnity($this->container);

    foreach (
        [
        LocationFactory::class,
        LocationRepository::class,
        MeetingFactory::class,
        MeetingRepository::class,
        GroupFactory::class,
        GroupRepository::class,
        MemberFactory::class,
        MemberRepository::class,
        PositionFactory::class,
        PositionRepository::class,
        CommitteeFactory::class,
        CommitteeRepository::class,
        ] as $id
    ) {
        expect($this->container->registeredIds())->toContain($id);
    }
});

/*
 * Plugins that have not moved to PostTypes yet still read POST_TYPE from the
 * configuration, so the two have to agree.
 */
it('names the same post types as the configuration', function () {
    Plugin::registerWithUnity($this->container);
    $postTypes = $this->container->get(PostTypes::class);

    expect([
        Member::class => $postTypes->member(),
        Position::class => $postTypes->position(),
        Meeting::class => $postTypes->meeting(),
        Group::class => $postTypes->group(),
        IntergroupMeeting::class => $postTypes->intergroupMeeting(),
        PrivacyPolicy::class => $postTypes->privacyPolicy(),
    ])->toEqual(array_filter(array_map(
        static fn (array $fields): ?string => $fields['POST_TYPE'] ?? null,
        $this->storedConfig
    )));
});

/*
 * The point of the exercise: build every service the plugin registered.
 * A closure that asks for a dependency the container cannot supply, or
 * passes the wrong thing to a constructor, only fails here.
 */
test('every registered service can actually be built', function () {
    Plugin::registerWithUnity($this->container);

    $built = 0;
    foreach ($this->container->registeredIds() as $id) {
        $service = $this->container->get($id);

        expect($service)->toBeObject($id . ' should resolve to an object');
        $built++;
    }

    expect($built)->toBeGreaterThan(10, 'the integration registers a substantial graph');
});

test('resolved services implement the unity contracts they are registered against', function () {
    Plugin::registerWithUnity($this->container);

    foreach ($this->container->registeredIds() as $id) {
        if (!interface_exists($id)) {
            continue;
        }

        expect($this->container->get($id))->toBeInstanceOf($id, $id . ' must resolve to something satisfying its own contract');
    }
});

it('offers a finder for everything other plugins search or page through', function (string $finder) {
    Plugin::registerWithUnity($this->container);

    expect($this->container->has($finder))->toBeTrue()
        ->and($this->container->get($finder))->toBeInstanceOf($finder);
})->with([
    MemberFinder::class,
    GroupContactWriter::class,
    GroupFinder::class,
    PositionFinder::class,
    MeetingFinder::class,
    IntergroupMeetingFinder::class,
    GroupAttendanceFinder::class,
    OfficerAttendanceFinder::class,
]);

test('services are resolved once and reused', function () {
    Plugin::registerWithUnity($this->container);

    expect($this->container->get(MeetingFactory::class))->toBe($this->container->get(MeetingFactory::class));
});

// ─── field-map configuration ────────────────────────────────────
it('stores the tsml field maps against the unity contracts', function () {
    Plugin::registerWithUnity($this->container);

    // The field maps are what let Scrutiny and Amber resolve an ACF key
    // from a Unity interface, so the mapping has to be registered.
    expect($this->storedConfig)->toHaveKey(Member::class)
        ->and($this->storedConfig[Member::class])->toHaveKey('POST_TYPE')
        ->and($this->storedConfig[Member::class]['POST_TYPE'])->toBe('intergroup-member');
});

test('the committee field map carries the taxonomy and its acf fields', function () {
    Plugin::registerWithUnity($this->container);

    $committeeConfig = $this->storedConfig[Committee::class];

    expect($committeeConfig['TAXONOMY'])->toBe('intergroup-committee');

    // The member's field is nested in the "Service" ACF Group field, so
    // its meta key carries the group prefix; the position's is top level.
    // Nothing in this plugin reads either -- the term relationships are the
    // source of truth -- but importers and field-key lookups need them.
    expect($committeeConfig['FIELD_MEMBER_COMMITTEES'])->toBe('service-layout-group_member-committees')
        ->and($committeeConfig['FIELD_POSITION_COMMITTEES'])->toBe('position-committees')
        ->and($committeeConfig)->toHaveKey('KEY_MEMBER_COMMITTEES')
        ->and($committeeConfig)->toHaveKey('KEY_POSITION_COMMITTEES');
});

test('the member field map carries the acf field names and keys', function () {
    Plugin::registerWithUnity($this->container);

    $memberConfig = $this->storedConfig[Member::class];

    // Downstream plugins look these up by constant name.
    expect($memberConfig['FIELD_PERSONAL_EMAIL'])->toBe('about-layout-group_personal-email')
        ->and($memberConfig['FIELD_RESPONDER_CERTIFICATION'])->toBe('service-layout-group_responder-certification')
        ->and($memberConfig['FIELD_TELEPHONE_PANELLIST'])->toBe('service-layout-group_is-telephone-panellist')
        ->and($memberConfig['FIELD_ASSIGNED_PANELLIST'])->toBe('service-layout-group_telephone-panellist')
        ->and($memberConfig)->toHaveKey('KEY_RESPONDER_CERTIFICATION');
});

test('a field map is stored for each configured contract', function () {
    Plugin::registerWithUnity($this->container);

    expect(count($this->storedConfig))->toBeGreaterThanOrEqual(4, 'meetings, groups, members and positions all publish field maps');

    foreach ($this->storedConfig as $key => $map) {
        expect($map)->not->toBeEmpty($key . ' should have a non-empty field map');
    }
});
