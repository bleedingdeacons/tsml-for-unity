<?php

declare(strict_types=1);

use BleedingDeacons\WpMocks\WpState;
use TsmlForUnity\Contacts\TsmlContact;
use TsmlForUnity\Groups\TsmlGroup;
use TsmlForUnity\Groups\TsmlGroupChangeTracker;
use TsmlForUnity\Groups\TsmlGroupFields;
use TsmlForUnity\Support\AbstractPostChangeTracker;
use TsmlForUnity\Tests\Support\PostLifecycle;
use Unity\Groups\Interfaces\GroupRepository;

/**
 * A group is edited in two places in wp-admin, and neither leaves its changes
 * to ACF: its own form saves the name with the post, before acf/save_post, and
 * 12 Step Meeting List saves its contacts from the form of any of its meetings.
 * Scrutiny's audit of those contacts depends on both being announced.
 */

covers(TsmlGroupChangeTracker::class, AbstractPostChangeTracker::class);

const EDITED_MEETING = 50;

beforeEach(function () {
    // The groups in the database, by ID.
    $this->groups = $groups = new ArrayObject();

    $GLOBALS['wpdb'] = new class ($groups) {
        public string $posts = 'wp_posts';
        public string $last_error = '';

        /** @param ArrayObject<int, object> $groups */
        public function __construct(private readonly ArrayObject $groups)
        {
        }

        public function prepare(string $query, mixed ...$args): string
        {
            return $query;
        }

        /** @return list<string> */
        public function get_col(string $query): array
        {
            return $this->last_error === '' ? array_map(strval(...), array_keys($this->groups->getArrayCopy())) : [];
        }
    };

    $repository = $this->createMock(GroupRepository::class);
    $repository->method('findById')->willReturnCallback(static function (int $id) use ($groups): ?object {
        $found = $groups[$id] ?? null;

        return $found instanceof Exception ? throw $found : $found;
    });

    WpState::$postTypes[EDITED_MEETING] = 'tsml_meeting';

    $this->lifecycle = new PostLifecycle(array_map(
        static fn (string $event): string => "unity/group_{$event}",
        ['before_save', 'changing', 'changed', 'deleted', 'hidden']
    ));
    new TsmlGroupChangeTracker($repository);
});

afterEach(function () {
    unset($GLOBALS['wpdb']);
});

/** A group as its repository would return it, with one contact when named. */
function formGroup(int $id, string $title, string $contact = ''): TsmlGroup
{
    return new TsmlGroup(
        id: $id,
        title: $title,
        contacts: $contact === '' ? [] : [new TsmlContact($contact, '', '')]
    );
}

/** Put a group in the database. */
function storeGroup(TsmlGroup $group): TsmlGroup
{
    WpState::$postTypes[$group->getId()] = TsmlGroupFields::POST_TYPE;
    WpState::$posts[$group->getId()] = (object) ['ID' => $group->getId(), 'post_title' => $group->getTitle()];
    test()->groups[$group->getId()] = $group;

    return $group;
}

/** Store a group's contacts as the meeting form does, one meta value at a time. */
function writeGroup(TsmlGroup $group): void
{
    test()->lifecycle->writeMeta($group->getId(), 'contact_1_name', 'x');
    test()->groups[$group->getId()] = $group;
    test()->lifecycle->writeMeta($group->getId(), 'contact_1_email', 'x');
}

// ─── the group's own form ───────────────────────────────────────

test('a group renamed on its own form is announced as changed', function () {
    $old = storeGroup(formGroup(7, 'Old Name'));
    $new = formGroup(7, 'New Name');

    $this->lifecycle->submit(7, TsmlGroupFields::POST_TYPE, static function (): void {
    }, update: fn () => $this->groups[7] = $new);

    expect($this->lifecycle->announced)->toBe([
        ['unity/group_before_save', 7, $old],
        ['unity/group_changing', $new, $old],
        ['unity/group_changed', 7, $new, $old],
    ]);
});

test('a renamed group keeps the title it was given', function () {
    // 12 Step Meeting List finds a group by its exact title, and would make a
    // second one if "Old & New" had been stored again as "Old &amp; New".
    storeGroup(formGroup(7, 'Old'));

    $this->lifecycle->submit(7, TsmlGroupFields::POST_TYPE, static function (): void {
    }, update: function (): void {
        storeGroup(formGroup(7, 'Old & New'));
    });

    expect($this->lifecycle->names())->toContain('unity/group_changing')
        ->and(WpState::$updatedPosts)->toBe([]);
});

test('a group updated in code is not announced, nor mistaken for the next one saved', function () {
    storeGroup(formGroup(7, 'Old Name'));
    $other = storeGroup(formGroup(8, 'Other'));

    // Reconcile's importer saves this way, and announces its own changes.
    $this->lifecycle->updatePost(7, TsmlGroupFields::POST_TYPE, fn () => $this->groups[7] = formGroup(7, 'New Name'));
    expect($this->lifecycle->announced)->toBe([]);

    $this->lifecycle->submit(8, TsmlGroupFields::POST_TYPE, static function (): void {
    });
    expect($this->lifecycle->announced)->toBe([
        ['unity/group_before_save', 8, $other],
        ['unity/group_changed', 8, $other, $other],
    ]);
});

// ─── the meeting form ───────────────────────────────────────────

test('a contact replaced on the meeting form is announced on its group', function () {
    $old = storeGroup(formGroup(7, 'Tuesday', 'Ann'));
    $new = formGroup(7, 'Tuesday', 'Bob');
    WpState::$postMeta[EDITED_MEETING]['group_id'] = 7;

    $this->lifecycle->submitMeeting(EDITED_MEETING, static fn () => writeGroup($new));

    expect($this->lifecycle->announced)->toBe([
        ['unity/group_before_save', 7, $old],
        ['unity/group_changing', $new, $old],
        ['unity/group_changed', 7, $new, $old],
    ])->and(WpState::$updatedPosts)->toBe([]);
});

test('a meeting form that leaves its group alone is not a change', function () {
    $group = storeGroup(formGroup(7, 'Tuesday', 'Ann'));

    $this->lifecycle->submitMeeting(EDITED_MEETING, static fn () => writeGroup($group));

    expect($this->lifecycle->names())->toBe(['unity/group_before_save', 'unity/group_changed']);
});

test('a group made by the meeting form is announced with the contacts it was given', function () {
    $empty = formGroup(7, 'Tuesday');
    $filled = formGroup(7, 'Tuesday', 'Ann');

    $this->lifecycle->submitMeeting(EDITED_MEETING, function () use ($empty, $filled): void {
        storeGroup($empty);
        writeGroup($filled);
    });

    expect($this->lifecycle->announced[1])->toBe(['unity/group_changing', $filled, $empty]);
});

test('a meeting moved between groups is announced on both', function () {
    $from = storeGroup(formGroup(7, 'Tuesday', 'Ann'));
    $to = storeGroup(formGroup(8, 'Friday', 'Cat'));
    $fromAfter = formGroup(7, 'Tuesday');
    $toAfter = formGroup(8, 'Friday', 'Ann');
    WpState::$postMeta[EDITED_MEETING]['group_id'] = 7;

    $this->lifecycle->submitMeeting(EDITED_MEETING, function () use ($fromAfter, $toAfter): void {
        $this->lifecycle->writeMeta(EDITED_MEETING, 'group_id', 8);
        $this->groups[7] = $fromAfter;
        $this->groups[8] = $toAfter;
    });

    $changes = array_filter($this->lifecycle->announced, static fn (array $a): bool => $a[0] === 'unity/group_changing');
    expect(array_values($changes))->toBe([
        ['unity/group_changing', $fromAfter, $from],
        ['unity/group_changing', $toAfter, $to],
    ]);
});

test('groups the meeting form clears away are announced as deleted', function () {
    $left = storeGroup(formGroup(7, 'Tuesday', 'Ann'));
    storeGroup(formGroup(8, 'Friday'));
    storeGroup(formGroup(9, 'Long without a meeting', 'Dee'));
    WpState::$postMeta[EDITED_MEETING]['group_id'] = 7;

    $this->lifecycle->submitMeeting(EDITED_MEETING, function (): void {
        $this->lifecycle->writeMeta(EDITED_MEETING, 'group_id', 8);
        // Straight from the database, for every group without a meeting.
        unset($this->groups[7], $this->groups[9]);
    });

    $deletions = array_filter($this->lifecycle->announced, static fn (array $a): bool => $a[0] === 'unity/group_deleted');
    expect(array_values($deletions))->toBe([
        ['unity/group_deleted', 7, $left],
        ['unity/group_deleted', 9, null],
    ]);
});

test('a failed look at which groups remain does not read as their deletion', function () {
    storeGroup(formGroup(7, 'Tuesday', 'Ann'));

    $this->lifecycle->submitMeeting(EDITED_MEETING, static function (): void {
        $GLOBALS['wpdb']->last_error = 'MySQL server has gone away';
    });

    expect($this->lifecycle->announced)->toBe([]);
});

test('groups written outside the meeting form are left to whoever wrote them', function () {
    storeGroup(formGroup(7, 'Tuesday', 'Ann'));

    writeGroup(formGroup(7, 'Tuesday', 'Bob'));
    $this->lifecycle->submitMeeting(EDITED_MEETING, static function (): void {
    });
    writeGroup(formGroup(7, 'Tuesday', 'Cat'));

    expect($this->lifecycle->announced)->toBe([]);
});

test('a failure while watching the meeting form does not stop the save', function (string $when) {
    $group = storeGroup(formGroup(7, 'Tuesday', 'Ann'));
    $this->lifecycle->failsOn = $when;

    if ($when === '') {
        $this->groups[7] = new Exception('row vanished');
    }

    $saved = false;
    $this->lifecycle->submitMeeting(EDITED_MEETING, function () use ($group, &$saved): void {
        $this->lifecycle->writeMeta(7, 'contact_1_name', 'x');
        $saved = true;
    });

    expect($saved)->toBeTrue();
})->with([
    'an unreadable group' => '',
    'a listener before the save' => 'unity/group_before_save',
    'a listener after the save' => 'unity/group_changed',
]);
