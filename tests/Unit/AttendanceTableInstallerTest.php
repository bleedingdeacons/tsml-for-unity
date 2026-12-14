<?php

declare(strict_types=1);

namespace TsmlForUnity\Tests\Unit;

use Brain\Monkey\Functions;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingGroupAttendanceTable;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingOfficerAttendanceTable;
use TsmlForUnity\Tests\Support\FakeWpdb;

/*
 * Tests for the custom attendance tables' install/upgrade lifecycle.
 *
 * Both registers live in their own tables, created through dbDelta() and
 * gated on a stored schema version. The behaviour worth pinning is the
 * gate: maybeUpgrade() must run the DDL when the recorded version differs
 * and stay out of the way when it matches, because it is called on every
 * load and an unguarded dbDelta() on each request would be expensive.
 */

covers(\TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingGroupAttendanceTable::class, \TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingOfficerAttendanceTable::class);

beforeEach(function () {
    $this->previousWpdb = $GLOBALS['wpdb'] ?? null;
    $this->wpdb = new FakeWpdb();
    $GLOBALS['wpdb'] = $this->wpdb;

    $GLOBALS['tsml_test_dbdelta'] = [];
    $this->storedOptions = [];

    Functions\expect('esc_sql')->andReturnUsing(static fn ($v) => $v);
    Functions\expect('get_option')
        ->andReturnUsing(fn (string $name, $default = false) => $this->storedOptions[$name] ?? $default);
    Functions\expect('update_option')
        ->andReturnUsing(function (string $name, $value): bool {
            $this->storedOptions[$name] = $value;

            return true;
        });
    Functions\expect('delete_option')
        ->andReturnUsing(function (string $name): bool {
            unset($this->storedOptions[$name]);

            return true;
        });
});

afterEach(function () {
    $GLOBALS['wpdb'] = $this->previousWpdb;
});

/** The SQL dbDelta was last handed. */
function attendanceLastDdl(): string
{
    $calls = $GLOBALS['tsml_test_dbdelta'] ?? [];

    return $calls === [] ? '' : (string) end($calls);
}

// ══ group attendance table ════════════════════════════════════════
test('the group table name is prefixed', function () {
    expect(TsmlIntergroupMeetingGroupAttendanceTable::getTableName())->toStartWith('wp_');
});

test('creating the group table issues ddl and records the version', function () {
    TsmlIntergroupMeetingGroupAttendanceTable::createTable();

    $ddl = attendanceLastDdl();
    expect($ddl)->toContain('CREATE TABLE')
        ->and($ddl)->toContain('intergroup_meeting_id')
        ->and($ddl)->toContain('group_id');
    // A group may only appear once per meeting.
    expect($ddl)->toContain('UNIQUE KEY');

    expect($this->storedOptions)->not->toBeEmpty('The schema version should be stored.');
});

test('dropping the group table removes the table and its version', function () {
    TsmlIntergroupMeetingGroupAttendanceTable::createTable();
    TsmlIntergroupMeetingGroupAttendanceTable::dropTable();

    expect($this->wpdb->lastQuery())->toContain('DROP TABLE IF EXISTS')
        ->and($this->storedOptions)->toBe([], 'The stored version should be cleared.');
});

test('the group table is created when no version is recorded', function () {
    TsmlIntergroupMeetingGroupAttendanceTable::maybeUpgrade();

    expect(attendanceLastDdl())->toContain('CREATE TABLE');
});

test('the group table upgrade is skipped when the version matches', function () {
    // First call installs and records the version.
    TsmlIntergroupMeetingGroupAttendanceTable::maybeUpgrade();
    $GLOBALS['tsml_test_dbdelta'] = [];

    // Second call sees a matching version and should do nothing.
    TsmlIntergroupMeetingGroupAttendanceTable::maybeUpgrade();

    expect($GLOBALS['tsml_test_dbdelta'])->toBe([], 'dbDelta should not run again.');
});

test('a stale group table version triggers an upgrade', function () {
    TsmlIntergroupMeetingGroupAttendanceTable::maybeUpgrade();
    // Pretend an older release installed the table.
    foreach (array_keys($this->storedOptions) as $key) {
        $this->storedOptions[$key] = '0.0.1';
    }
    $GLOBALS['tsml_test_dbdelta'] = [];

    TsmlIntergroupMeetingGroupAttendanceTable::maybeUpgrade();

    expect(attendanceLastDdl())->toContain('CREATE TABLE');
});

// ══ officer attendance table ══════════════════════════════════════
test('the officer table name is prefixed', function () {
    expect(TsmlIntergroupMeetingOfficerAttendanceTable::getTableName())->toStartWith('wp_');
});

test('creating the officer table issues ddl and records the version', function () {
    TsmlIntergroupMeetingOfficerAttendanceTable::createTable();

    $ddl = attendanceLastDdl();
    expect($ddl)->toContain('CREATE TABLE')
        ->and($ddl)->toContain('officer_id')
        ->and($ddl)->toContain('position_name')
        ->and($ddl)->toContain('UNIQUE KEY uq_meeting_officer');

    expect($this->storedOptions)->not->toBeEmpty();
});

test('dropping the officer table removes the table and its version', function () {
    TsmlIntergroupMeetingOfficerAttendanceTable::createTable();
    TsmlIntergroupMeetingOfficerAttendanceTable::dropTable();

    expect($this->wpdb->lastQuery())->toContain('DROP TABLE IF EXISTS')
        ->and($this->storedOptions)->toBe([]);
});

test('the officer table is created when no version is recorded', function () {
    TsmlIntergroupMeetingOfficerAttendanceTable::maybeUpgrade();

    expect(attendanceLastDdl())->toContain('CREATE TABLE');
});

test('the officer table upgrade is skipped when the version matches', function () {
    TsmlIntergroupMeetingOfficerAttendanceTable::maybeUpgrade();
    $GLOBALS['tsml_test_dbdelta'] = [];

    TsmlIntergroupMeetingOfficerAttendanceTable::maybeUpgrade();

    expect($GLOBALS['tsml_test_dbdelta'])->toBe([]);
});

// ══ schemas ═══════════════════════════════════════════════════════
/** A statement with its indentation and line breaks flattened. */
function attendanceFlatDdl(): string
{
    return (string) preg_replace('/\\s+/', ' ', attendanceLastDdl());
}

/*
 * Sites already hold these tables. The whole statement and the version are
 * pinned, because dbDelta() only runs again when the version moves: a column
 * changed without it would reach new sites and no existing one.
 */
test('the group table keeps the schema sites already have', function () {
    TsmlIntergroupMeetingGroupAttendanceTable::createTable();

    expect($this->storedOptions)->toBe(['unity_ig_group_attendance_db_version' => '1.3'])
        ->and(attendanceFlatDdl())->toBe(
            'CREATE TABLE wp_unity_ig_group_attendance_register ('
            . ' id bigint(20) unsigned NOT NULL AUTO_INCREMENT,'
            . ' intergroup_meeting_id bigint(20) unsigned NOT NULL,'
            . " meeting_label varchar(255) NOT NULL DEFAULT '',"
            . ' group_id bigint(20) unsigned NOT NULL DEFAULT 0,'
            . ' member_id bigint(20) unsigned NOT NULL,'
            . " meeting_group varchar(255) NOT NULL DEFAULT '',"
            . " gsr_name varchar(255) NOT NULL DEFAULT '',"
            . ' gsr_proxy tinyint(1) NOT NULL DEFAULT 0,'
            . " gsr_proxy_name varchar(255) NOT NULL DEFAULT '',"
            . ' PRIMARY KEY (id),'
            . ' UNIQUE KEY uq_meeting_group (intergroup_meeting_id, group_id),'
            . ' KEY intergroup_meeting_id (intergroup_meeting_id),'
            . ' KEY group_id (group_id),'
            . ' KEY member_id (member_id)'
            . ' ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;'
        );
});

test('the officer table keeps the schema sites already have', function () {
    TsmlIntergroupMeetingOfficerAttendanceTable::createTable();

    expect($this->storedOptions)->toBe(['unity_ig_officer_attendance_db_version' => '1.2'])
        ->and(attendanceFlatDdl())->toBe(
            'CREATE TABLE wp_unity_ig_officer_attendance_register ('
            . ' id bigint(20) unsigned NOT NULL AUTO_INCREMENT,'
            . ' intergroup_meeting_id bigint(20) unsigned NOT NULL,'
            . " meeting_label varchar(255) NOT NULL DEFAULT '',"
            . ' officer_id bigint(20) unsigned NOT NULL,'
            . " position_name varchar(255) NOT NULL DEFAULT '',"
            . " officer_name varchar(255) NOT NULL DEFAULT '',"
            . ' PRIMARY KEY (id),'
            . ' UNIQUE KEY uq_meeting_officer (intergroup_meeting_id, officer_id),'
            . ' KEY intergroup_meeting_id (intergroup_meeting_id),'
            . ' KEY officer_id (officer_id)'
            . ' ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;'
        );
});

test('dbDelta is given two spaces after PRIMARY KEY', function () {
    // It finds the primary key by that exact spacing.
    TsmlIntergroupMeetingGroupAttendanceTable::createTable();
    expect(attendanceLastDdl())->toContain('PRIMARY KEY  (id)');

    TsmlIntergroupMeetingOfficerAttendanceTable::createTable();
    expect(attendanceLastDdl())->toContain('PRIMARY KEY  (id)');
});
