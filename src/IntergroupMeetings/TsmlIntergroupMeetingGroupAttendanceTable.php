<?php

declare(strict_types=1);

namespace TsmlForUnity\IntergroupMeetings;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The table of groups attending intergroup meetings.
 */
class TsmlIntergroupMeetingGroupAttendanceTable extends AbstractAttendanceTable
{
    public const DB_VERSION = '1.3';

    public const DB_VERSION_OPTION = 'unity_ig_group_attendance_db_version';

    public const TABLE_NAME = 'unity_ig_group_attendance_register';

    protected static function schema(): string
    {
        return "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            intergroup_meeting_id bigint(20) unsigned NOT NULL,
            meeting_label varchar(255) NOT NULL DEFAULT '',
            group_id bigint(20) unsigned NOT NULL DEFAULT 0,
            member_id bigint(20) unsigned NOT NULL,
            meeting_group varchar(255) NOT NULL DEFAULT '',
            gsr_name varchar(255) NOT NULL DEFAULT '',
            gsr_proxy tinyint(1) NOT NULL DEFAULT 0,
            gsr_proxy_name varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            UNIQUE KEY uq_meeting_group (intergroup_meeting_id, group_id),
            KEY intergroup_meeting_id (intergroup_meeting_id),
            KEY group_id (group_id),
            KEY member_id (member_id)";
    }
}
