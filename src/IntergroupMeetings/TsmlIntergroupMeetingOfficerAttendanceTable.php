<?php

declare(strict_types=1);

namespace TsmlForUnity\IntergroupMeetings;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The table of officers attending intergroup meetings.
 */
class TsmlIntergroupMeetingOfficerAttendanceTable extends AbstractAttendanceTable
{
    public const DB_VERSION = '1.2';

    public const DB_VERSION_OPTION = 'unity_ig_officer_attendance_db_version';

    public const TABLE_NAME = 'unity_ig_officer_attendance_register';

    protected static function schema(): string
    {
        return "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            intergroup_meeting_id bigint(20) unsigned NOT NULL,
            meeting_label varchar(255) NOT NULL DEFAULT '',
            officer_id bigint(20) unsigned NOT NULL,
            position_name varchar(255) NOT NULL DEFAULT '',
            officer_name varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            UNIQUE KEY uq_meeting_officer (intergroup_meeting_id, officer_id),
            KEY intergroup_meeting_id (intergroup_meeting_id),
            KEY officer_id (officer_id)";
    }
}
