<?php

declare(strict_types=1);

namespace TsmlForUnity\Tests\Unit;

use Brain\Monkey\Functions;
use TsmlForUnity\IntergroupMeetings\AbstractAttendanceRepository;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingGroupAttendanceFactory;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingGroupAttendanceRepository;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingOfficerAttendanceFactory;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingOfficerAttendanceRepository;
use TsmlForUnity\Tests\Support\FakeWpdb;
use Unity\IntergroupMeetings\Interfaces\AttendanceRepository;

/*
 * What both attendance registers promise, asked of each through the contract
 * they share and their real factories.
 */

covers(
    AbstractAttendanceRepository::class,
    TsmlIntergroupMeetingGroupAttendanceRepository::class,
    TsmlIntergroupMeetingOfficerAttendanceRepository::class,
);

const ATTENDANCE_REGISTERS = [
    'groups' => [
        TsmlIntergroupMeetingGroupAttendanceRepository::class,
        TsmlIntergroupMeetingGroupAttendanceFactory::class,
        'wp_unity_ig_group_attendance_register',
        'group_id',
    ],
    'officers' => [
        TsmlIntergroupMeetingOfficerAttendanceRepository::class,
        TsmlIntergroupMeetingOfficerAttendanceFactory::class,
        'wp_unity_ig_officer_attendance_register',
        'officer_id',
    ],
];

/** @return AttendanceRepository<object> */
function attendanceRegister(string $repository, string $factory): AttendanceRepository
{
    return new $repository(new $factory());
}

beforeEach(function () {
    Functions\expect('esc_sql')->andReturnUsing(static fn ($v) => $v);

    $this->previousWpdb = $GLOBALS['wpdb'] ?? null;
    $this->wpdb = new FakeWpdb();
    $GLOBALS['wpdb'] = $this->wpdb;
});

afterEach(function () {
    $GLOBALS['wpdb'] = $this->previousWpdb;
});

test('a subject is found by its own column', function (string $repository, string $factory, string $table, string $subject) {
    $this->wpdb->var = '1';

    expect(attendanceRegister($repository, $factory)->existsFor(42, 9))->toBeTrue()
        ->and($this->wpdb->lastQuery())->toContain("FROM `{$table}`")
        ->and($this->wpdb->lastQuery())->toContain("intergroup_meeting_id = 42 AND {$subject} = 9");
})->with(ATTENDANCE_REGISTERS);

test('a subject is deleted by its own column, from one meeting only', function (string $repository, string $factory, string $table, string $subject) {
    expect(attendanceRegister($repository, $factory)->deleteFor(42, 9))->toBeTrue()
        ->and($this->wpdb->deletes)->toBe([
            [$table, ['intergroup_meeting_id' => 42, $subject => 9], ['%d', '%d']],
        ]);
})->with(ATTENDANCE_REGISTERS);

test('count and find all ask for the same records', function (string $repository, string $factory, string $table, string $subject) {
    $register = attendanceRegister($repository, $factory);
    $filters = ['intergroup_meeting_id' => 42, 'meeting_label' => 'July', $subject => 9];
    $where = "WHERE intergroup_meeting_id = 42 AND meeting_label = 'July' AND {$subject} = 9";

    $register->findAll($filters);
    expect($this->wpdb->lastQuery())->toContain($where);

    $register->count($filters + ['number' => 5, 'offset' => 10]);
    expect($this->wpdb->lastQuery())->toContain($where)
        ->and($this->wpdb->lastQuery())->not->toContain('LIMIT');
})->with(ATTENDANCE_REGISTERS);

test('an argument that is not a column is ignored', function (string $repository, string $factory) {
    attendanceRegister($repository, $factory)->count(['1 = 1; DROP TABLE wp_posts; --' => 1]);

    expect($this->wpdb->lastQuery())->not->toContain('DROP TABLE')
        ->and($this->wpdb->lastQuery())->not->toContain('WHERE');
})->with(ATTENDANCE_REGISTERS);

test('a filter value with a percent sign survives paging', function (string $repository, string $factory) {
    // One prepare() for the whole statement: preparing it in two passes reads
    // the first pass's values as placeholders.
    attendanceRegister($repository, $factory)->findAll(['meeting_label' => '100%d', 'number' => 5, 'offset' => 10]);

    expect($this->wpdb->lastQuery())->toContain("'100%d'")
        ->and($this->wpdb->prepares)->toBe(1);
})->with(ATTENDANCE_REGISTERS);

test('emptying a register reports how many records went', function (string $repository, string $factory, string $table) {
    $this->wpdb->queryResult = 7;

    expect(attendanceRegister($repository, $factory)->deleteAll())->toBe(7)
        ->and($this->wpdb->queries)->toBe(["DELETE FROM `{$table}`"]);
})->with(ATTENDANCE_REGISTERS);

test('a register that could not be emptied reports none', function (string $repository, string $factory) {
    $this->wpdb->queryResult = false;

    expect(attendanceRegister($repository, $factory)->deleteAll())->toBe(0);
})->with(ATTENDANCE_REGISTERS);

test('meeting labels come newest first, each with its latest meeting', function (string $repository, string $factory, string $table) {
    $this->wpdb->results = [
        ['meeting_label' => 'July IG', 'meeting_id' => '42'],
        ['meeting_label' => '2025', 'meeting_id' => '7'],
    ];

    expect(attendanceRegister($repository, $factory)->meetingLabels())->toBe([
        ['label' => 'July IG', 'meetingId' => 42],
        ['label' => '2025', 'meetingId' => 7],
    ])->and($this->wpdb->lastQuery())->toBe(
        "SELECT meeting_label, MAX(intergroup_meeting_id) AS meeting_id FROM `{$table}`"
        . " WHERE meeting_label != '' GROUP BY meeting_label ORDER BY meeting_id DESC"
    );
})->with(ATTENDANCE_REGISTERS);

test('a register with no records has no meeting labels', function (string $repository, string $factory) {
    $this->wpdb->results = [];

    expect(attendanceRegister($repository, $factory)->meetingLabels())->toBe([]);
})->with(ATTENDANCE_REGISTERS);

test('writes bind numbers as numbers and text as text', function () {
    $groups = new TsmlIntergroupMeetingGroupAttendanceFactory();
    $officers = new TsmlIntergroupMeetingOfficerAttendanceFactory();

    (new TsmlIntergroupMeetingGroupAttendanceRepository($groups))
        ->save($groups->createNew(42, 'July', 10, 7, '2024', 'Alex', true, 'Sam'));
    (new TsmlIntergroupMeetingOfficerAttendanceRepository($officers))
        ->save($officers->createNew(42, 'July', 9, 'Chair', 'Jo'));

    expect($this->wpdb->inserts)->toBe([
        ['wp_unity_ig_group_attendance_register', [
            'intergroup_meeting_id' => 42,
            'meeting_label' => 'July',
            'group_id' => 10,
            'member_id' => 7,
            'meeting_group' => '2024',
            'gsr_name' => 'Alex',
            'gsr_proxy' => 1,
            'gsr_proxy_name' => 'Sam',
        ], ['%d', '%s', '%d', '%d', '%s', '%s', '%d', '%s']],
        ['wp_unity_ig_officer_attendance_register', [
            'intergroup_meeting_id' => 42,
            'meeting_label' => 'July',
            'officer_id' => 9,
            'position_name' => 'Chair',
            'officer_name' => 'Jo',
        ], ['%d', '%s', '%d', '%s', '%s']],
    ]);
});
