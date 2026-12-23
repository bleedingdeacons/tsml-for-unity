<?php

declare(strict_types=1);

namespace TsmlForUnity\IntergroupMeetings;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingOfficerAttendance;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingOfficerAttendanceRepository;
use Unity\IntergroupMeetings\Interfaces\OfficerAttendanceFinder;

/**
 * The register of officers attending intergroup meetings.
 *
 * @extends AbstractAttendanceRepository<IntergroupMeetingOfficerAttendance>
 */
class TsmlIntergroupMeetingOfficerAttendanceRepository extends AbstractAttendanceRepository implements
    IntergroupMeetingOfficerAttendanceRepository,
    OfficerAttendanceFinder
{
    public function __construct(private readonly TsmlIntergroupMeetingOfficerAttendanceFactory $factory)
    {
    }

    protected function tableName(): string
    {
        return TsmlIntergroupMeetingOfficerAttendanceTable::getTableName();
    }

    protected function subjectColumn(): string
    {
        return 'officer_id';
    }

    protected function filters(): array
    {
        return [
            'officer_id' => '%d',
            'position_name' => '%s',
            'officer_name' => '%s',
        ];
    }

    protected function hydrate(array $row): IntergroupMeetingOfficerAttendance
    {
        return $this->factory->hydrateFromRow($row);
    }

    public function findById(int $id): ?IntergroupMeetingOfficerAttendance
    {
        return parent::findById($id);
    }

    public function findByPosition(int $positionId): array
    {
        // The column is called the officer, and holds the position.
        return $this->findAll(['officer_id' => $positionId]);
    }

    public function save(IntergroupMeetingOfficerAttendance $attendance): bool
    {
        return $this->store($attendance->getId(), [
            'intergroup_meeting_id' => $attendance->getIntergroupMeetingId(),
            'meeting_label' => $attendance->getMeetingLabel(),
            'officer_id' => $attendance->getOfficerId(),
            'position_name' => $attendance->getPositionName(),
            'officer_name' => $attendance->getOfficerName(),
        ]);
    }

    public function updateByMeetingAndOfficer(int $intergroupMeetingId, int $officerId, string $positionName, string $officerName): int
    {
        global $wpdb;

        return (int) $wpdb->update(
            $this->tableName(),
            ['position_name' => $positionName, 'officer_name' => $officerName],
            ['intergroup_meeting_id' => $intergroupMeetingId, 'officer_id' => $officerId],
            ['%s', '%s'],
            ['%d', '%d']
        );
    }
}
