<?php

declare(strict_types=1);

namespace TsmlForUnity\IntergroupMeetings;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use Unity\IntergroupMeetings\Interfaces\GroupAttendanceFinder;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingGroupAttendance;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingGroupAttendanceRepository;

/**
 * The register of groups attending intergroup meetings.
 *
 * @extends AbstractAttendanceRepository<IntergroupMeetingGroupAttendance>
 */
class TsmlIntergroupMeetingGroupAttendanceRepository extends AbstractAttendanceRepository implements
    IntergroupMeetingGroupAttendanceRepository,
    GroupAttendanceFinder
{
    public function __construct(private readonly TsmlIntergroupMeetingGroupAttendanceFactory $factory)
    {
    }

    protected function tableName(): string
    {
        return TsmlIntergroupMeetingGroupAttendanceTable::getTableName();
    }

    protected function subjectColumn(): string
    {
        return 'group_id';
    }

    protected function filters(): array
    {
        return [
            'group_id' => '%d',
            'member_id' => '%d',
            'meeting_group' => '%s',
            'gsr_name' => '%s',
        ];
    }

    protected function hydrate(array $row): IntergroupMeetingGroupAttendance
    {
        return $this->factory->hydrateFromRow($row);
    }

    public function findById(int $id): ?IntergroupMeetingGroupAttendance
    {
        return parent::findById($id);
    }

    public function save(IntergroupMeetingGroupAttendance $attendance): bool
    {
        return $this->store($attendance->getId(), [
            'intergroup_meeting_id' => $attendance->getIntergroupMeetingId(),
            'meeting_label' => $attendance->getMeetingLabel(),
            'group_id' => $attendance->getGroupId(),
            'member_id' => $attendance->getMemberId(),
            'meeting_group' => $attendance->getMeetingGroup(),
            'gsr_name' => $attendance->getGsrName(),
            'gsr_proxy' => $attendance->isGsrProxy() ? 1 : 0,
            'gsr_proxy_name' => $attendance->getGsrProxyName(),
        ]);
    }
}
