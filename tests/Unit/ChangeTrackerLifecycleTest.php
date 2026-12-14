<?php

declare(strict_types=1);

namespace TsmlForUnity\Tests\Unit;

use ArrayObject;
use BleedingDeacons\WpMocks\WpState;
use Brain\Monkey\Functions;
use Exception;
use TsmlForUnity\Groups\TsmlGroup;
use TsmlForUnity\Groups\TsmlGroupChangeTracker;
use TsmlForUnity\Groups\TsmlGroupFields;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeeting;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingChangeTracker;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingFields;
use TsmlForUnity\Members\TsmlMemberChangeTracker;
use TsmlForUnity\Members\TsmlMemberFields;
use TsmlForUnity\Positions\TsmlPosition;
use TsmlForUnity\Positions\TsmlPositionChangeTracker;
use TsmlForUnity\Positions\TsmlPositionFields;
use TsmlForUnity\Support\AbstractPostChangeTracker;
use TsmlForUnity\Tests\Support\PostLifecycle;
use Unity\Groups\Interfaces\GroupRepository;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingRepository;
use Unity\Members\Interfaces\MemberRepository;
use Unity\Positions\Interfaces\PositionRepository;
use Unity\Testing\Doubles\MemberStub;

/*
 * What every change tracker announces while WordPress and ACF save, bin or
 * delete a post, with the hooks run in their real order.
 *
 * The trackers are built here and never called: only what they hooked runs.
 */

covers(
    AbstractPostChangeTracker::class,
    TsmlGroupChangeTracker::class,
    TsmlIntergroupMeetingChangeTracker::class,
    TsmlMemberChangeTracker::class,
    TsmlPositionChangeTracker::class,
);

const TRACKED_TYPES = ['group', 'intergroup_meeting', 'member', 'position'];

const TRACKED_POST_TYPES = [
    'group' => TsmlGroupFields::POST_TYPE,
    'intergroup_meeting' => TsmlIntergroupMeetingFields::POST_TYPE,
    'member' => TsmlMemberFields::POST_TYPE,
    'position' => TsmlPositionFields::POST_TYPE,
];

const TRACKED_REPOSITORIES = [
    'group' => GroupRepository::class,
    'intergroup_meeting' => IntergroupMeetingRepository::class,
    'member' => MemberRepository::class,
    'position' => PositionRepository::class,
];

beforeEach(function () {
    // What the repository answers for each ID. An exception is thrown instead.
    $this->stored = new ArrayObject();

    // The mentor box, read on save from any member who is not a mentor.
    Functions\when('get_field')->justReturn(['no']);
});

/** A record of one type that differs from another of its type by its name alone. */
function trackedRecord(string $type, int $id, string $name): object
{
    return match ($type) {
        'group' => new TsmlGroup(id: $id, title: $name),
        'intergroup_meeting' => new TsmlIntergroupMeeting(id: $id, title: $name),
        'member' => new MemberStub($id, $name),
        'position' => new TsmlPosition(id: $id, longName: $name),
    };
}

/** Hook up the tracker of one type, with a post already stored for each record. */
function trackType(string $type, object ...$records): PostLifecycle
{
    $stored = test()->stored;

    foreach ($records as $record) {
        $id = $record->getId();
        $stored[$id] = $record;
        WpState::$postTypes[$id] = TRACKED_POST_TYPES[$type];
        WpState::$posts[$id] = (object) ['ID' => $id, 'post_title' => 'Old Name'];
    }

    $repository = test()->createMock(TRACKED_REPOSITORIES[$type]);
    $repository->method('findById')->willReturnCallback(
        static function (int $id) use ($stored): ?object {
            $found = $stored[$id] ?? null;

            return $found instanceof Exception ? throw $found : $found;
        }
    );

    $lifecycle = new PostLifecycle(array_map(
        static fn (string $event): string => "unity/{$type}_{$event}",
        ['before_save', 'created', 'changing', 'changed', 'deleted', 'hidden']
    ));

    match ($type) {
        'group' => new TsmlGroupChangeTracker($repository),
        'intergroup_meeting' => new TsmlIntergroupMeetingChangeTracker($repository),
        'member' => new TsmlMemberChangeTracker($repository),
        'position' => new TsmlPositionChangeTracker($repository),
    };

    return $lifecycle;
}

/** Submit a record's edit form, storing the given answer in its place. */
function submitRecord(PostLifecycle $lifecycle, string $type, int $id, object $becomes): void
{
    $stored = test()->stored;
    $lifecycle->submit($id, TRACKED_POST_TYPES[$type], static function () use ($stored, $id, $becomes): void {
        $stored[$id] = $becomes;
    });
}

// ─── saving ─────────────────────────────────────────────────────
test('an edit is announced with the record before and after it', function (string $type) {
    $old = trackedRecord($type, 7, 'Old Name');
    $new = trackedRecord($type, 7, 'New Name');
    $lifecycle = trackType($type, $old);

    submitRecord($lifecycle, $type, 7, $new);

    expect($lifecycle->announced)->toBe([
        ["unity/{$type}_before_save", 7, $old],
        ["unity/{$type}_changing", $new, $old],
        ["unity/{$type}_changed", 7, $new, $old],
    ]);
})->with(TRACKED_TYPES);

test('a save that alters nothing is not announced as a change', function (string $type) {
    $old = trackedRecord($type, 7, 'Old Name');
    $same = trackedRecord($type, 7, 'Old Name');
    $lifecycle = trackType($type, $old);

    submitRecord($lifecycle, $type, 7, $same);

    expect($lifecycle->announced)->toBe([
        ["unity/{$type}_before_save", 7, $old],
        ["unity/{$type}_changed", 7, $same, $old],
    ])->and(WpState::$updatedPosts)->toBe([]);
})->with(TRACKED_TYPES);

test('a new name is stored as the post title', function (string $type, string $title) {
    $lifecycle = trackType($type, trackedRecord($type, 7, 'Old Name'));

    submitRecord($lifecycle, $type, 7, trackedRecord($type, 7, 'Tea & Talk'));

    expect(WpState::$updatedPosts)->toBe([['ID' => 7, 'post_title' => $title]]);
})->with([
    ['group', 'Tea &amp; Talk'],
    ['intergroup_meeting', 'Tea & Talk'],
    ['member', 'Tea &amp; Talk'],
    ['position', 'Tea &amp; Talk'],
]);

test('each save in a request is compared with its own record', function (string $type) {
    $first = trackedRecord($type, 7, 'Old Name');
    $second = trackedRecord($type, 8, 'Other');
    $lifecycle = trackType($type, $first, $second);

    submitRecord($lifecycle, $type, 7, trackedRecord($type, 7, 'New Name'));
    $lifecycle->announced = [];
    submitRecord($lifecycle, $type, 8, $second);

    expect($lifecycle->names())->toBe(["unity/{$type}_before_save", "unity/{$type}_changed"]);
})->with(TRACKED_TYPES);

test('posts of other types pass unremarked', function (string $type) {
    $lifecycle = trackType($type);
    WpState::$postTypes[7] = 'page';

    $lifecycle->submit(7, 'page', static function (): void {
    });
    $lifecycle->submit(7, 'page', static function (): void {
    }, 'publish', 'private');
    $lifecycle->trash(7, 'page');
    $lifecycle->delete(7, 'page');

    expect($lifecycle->announced)->toBe([]);
})->with(TRACKED_TYPES);

test('only a member is announced as created', function () {
    $blank = trackedRecord('member', 7, '');
    $new = trackedRecord('member', 7, 'New Name');
    $lifecycle = trackType('member', $blank);

    $stored = $this->stored;
    $lifecycle->submit(7, TsmlMemberFields::POST_TYPE, static function () use ($stored, $new): void {
        $stored[7] = $new;
    }, 'auto-draft', 'publish');

    expect($lifecycle->announced)->toBe([
        ['unity/member_before_save', 7, $blank],
        ['unity/member_created', $new],
        ['unity/member_changed', 7, $new, $blank],
    ]);
});

// ─── a save that cannot be followed ─────────────────────────────
test('a record that cannot be read again is not compared with the next one', function (string $type, ?Exception $answer) {
    $lifecycle = trackType($type, trackedRecord($type, 7, 'Old Name'), trackedRecord($type, 8, 'Other'));

    $stored = $this->stored;
    $lifecycle->submit(7, TRACKED_POST_TYPES[$type], static function () use ($stored, $answer): void {
        $stored[7] = $answer;
    });
    $lifecycle->announced = [];

    // The next one cannot be read until ACF has written it.
    $this->stored[8] = new Exception('not yet');
    submitRecord($lifecycle, $type, 8, trackedRecord($type, 8, 'Other'));

    expect($lifecycle->announced)->toBe([]);
})->with(TRACKED_TYPES)->with(['gone' => [null], 'unreadable' => [new Exception('boom')]]);

test('a listener that fails before the save does not hide the change', function (string $type) {
    $lifecycle = trackType($type, trackedRecord($type, 7, 'Old Name'));
    $lifecycle->failsOn = "unity/{$type}_before_save";

    submitRecord($lifecycle, $type, 7, trackedRecord($type, 7, 'New Name'));

    expect($lifecycle->names())->toBe([
        "unity/{$type}_before_save",
        "unity/{$type}_changing",
        "unity/{$type}_changed",
    ]);
})->with(TRACKED_TYPES);

// ─── removal ────────────────────────────────────────────────────
test('binning and deleting are each announced with the record', function (string $type) {
    $record = trackedRecord($type, 7, 'Old Name');
    $lifecycle = trackType($type, $record);

    $lifecycle->trash(7, TRACKED_POST_TYPES[$type]);
    $lifecycle->delete(7, TRACKED_POST_TYPES[$type]);

    expect($lifecycle->announced)->toBe([
        ["unity/{$type}_deleted", 7, $record],
        ["unity/{$type}_deleted", 7, $record],
    ]);
})->with(['group', 'intergroup_meeting', 'member']);

test('a removal is announced even when the record cannot be read', function (string $type) {
    $lifecycle = trackType($type, trackedRecord($type, 7, 'Old Name'));
    $this->stored[7] = new Exception('row vanished');

    $lifecycle->delete(7, TRACKED_POST_TYPES[$type]);

    expect($lifecycle->announced)->toBe([["unity/{$type}_deleted", 7, null]]);
})->with(['group', 'intergroup_meeting', 'member']);

test('a group made private is announced as hidden before it is saved', function () {
    $old = trackedRecord('group', 7, 'Old Name');
    $lifecycle = trackType('group', $old);

    $lifecycle->submit(7, TsmlGroupFields::POST_TYPE, static function (): void {
    }, 'publish', 'private');

    expect($lifecycle->announced)->toBe([
        ['unity/group_hidden', 7, $old],
        ['unity/group_before_save', 7, $old],
        ['unity/group_changed', 7, $old, $old],
    ]);
});
