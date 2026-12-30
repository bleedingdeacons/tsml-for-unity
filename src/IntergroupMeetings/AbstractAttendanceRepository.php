<?php

declare(strict_types=1);

namespace TsmlForUnity\IntergroupMeetings;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use Unity\IntergroupMeetings\Interfaces\AttendanceRepository;

/**
 * An attendance register kept in a table of its own.
 *
 * Holds every query the group and officer registers share. A subclass names
 * its table, the columns that can be filtered on, the one that says who
 * attended, and how a row becomes a record.
 *
 * @template TRecord of object
 * @implements AttendanceRepository<TRecord>
 */
abstract class AbstractAttendanceRepository implements AttendanceRepository
{
    /** The columns every register has, with their prepare() placeholders. */
    private const SHARED_FILTERS = [
        'intergroup_meeting_id' => '%d',
        'meeting_label' => '%s',
    ];

    /** The full name of the table the register is kept in. */
    abstract protected function tableName(): string;

    /** The column naming who attended. */
    abstract protected function subjectColumn(): string;

    /**
     * The register's own columns findAll() and count() can match, with their
     * prepare() placeholders.
     *
     * @return array<string, '%d'|'%s'>
     */
    abstract protected function filters(): array;

    /**
     * @param array<string, mixed> $row
     * @return TRecord
     */
    abstract protected function hydrate(array $row): object;

    /** @return TRecord|null */
    public function findById(int $id): ?object
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->from()} WHERE id = %d", $id), ARRAY_A);

        return $row ? $this->hydrate($row) : null;
    }

    /**
     * Find all records matching the given arguments.
     *
     * Every key of filters() matches that column exactly, along with
     * `intergroup_meeting_id` and `meeting_label`. Also takes:
     *  - number  (int)    Limit (default -1 = all)
     *  - offset  (int)    Offset for pagination
     *  - orderby (string) A column that can be filtered on, or 'id' (default)
     *  - order   (string) ASC (default) or DESC
     *
     * @param array<string, mixed> $args
     * @return array<int, TRecord>
     */
    public function findAll(array $args = []): array
    {
        global $wpdb;

        [$where, $values] = $this->buildWhere($args);

        // Column names cannot be bound, so only known ones get through.
        $orderBy = (string) ($args['orderby'] ?? 'id');
        $orderBy = isset($this->columns()[$orderBy]) ? $orderBy : 'id';
        $order = strtoupper((string) ($args['order'] ?? '')) === 'DESC' ? 'DESC' : 'ASC';

        $sql = "SELECT * FROM {$this->from()}{$where} ORDER BY {$orderBy} {$order}";

        $number = (int) ($args['number'] ?? -1);
        if ($number > 0) {
            $sql .= ' LIMIT %d OFFSET %d';
            array_push($values, $number, (int) ($args['offset'] ?? 0));
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rows = $wpdb->get_results($this->bind($sql, $values), ARRAY_A);

        return is_array($rows) ? array_map($this->hydrate(...), array_values($rows)) : [];
    }

    /** @return array<int, TRecord> */
    public function findByIntergroupMeeting(int $intergroupMeetingId): array
    {
        return $this->findAll(['intergroup_meeting_id' => $intergroupMeetingId]);
    }

    /** @return array<int, TRecord> */
    public function findByMeetingLabel(string $label): array
    {
        return $this->findAll(['meeting_label' => $label]);
    }

    public function count(array $args = []): int
    {
        global $wpdb;

        [$where, $values] = $this->buildWhere($args);

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        return (int) $wpdb->get_var($this->bind("SELECT COUNT(*) FROM {$this->from()}{$where}", $values));
    }

    public function existsFor(int $intergroupMeetingId, int $subjectId): bool
    {
        return $this->count([
            'intergroup_meeting_id' => $intergroupMeetingId,
            $this->subjectColumn() => $subjectId,
        ]) > 0;
    }

    public function delete(int $id): bool
    {
        global $wpdb;

        return $wpdb->delete($this->tableName(), ['id' => $id], ['%d']) !== false;
    }

    public function deleteFor(int $intergroupMeetingId, int $subjectId): bool
    {
        global $wpdb;

        return $wpdb->delete(
            $this->tableName(),
            ['intergroup_meeting_id' => $intergroupMeetingId, $this->subjectColumn() => $subjectId],
            ['%d', '%d']
        ) !== false;
    }

    public function deleteAll(): int
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->query("DELETE FROM {$this->from()}");
    }

    public function meetingLabels(): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            "SELECT meeting_label, MAX(intergroup_meeting_id) AS meeting_id FROM {$this->from()}"
            . " WHERE meeting_label != '' GROUP BY meeting_label ORDER BY meeting_id DESC",
            ARRAY_A
        );

        return array_map(
            static fn (array $row): array => [
                'label' => (string) $row['meeting_label'],
                'meetingId' => (int) $row['meeting_id'],
            ],
            is_array($rows) ? array_values($rows) : []
        );
    }

    /**
     * Insert a row, or update it when it already has an ID.
     *
     * Integers are bound as numbers and everything else as text.
     *
     * @param array<string, int|string> $data
     */
    protected function store(int $id, array $data): bool
    {
        global $wpdb;

        $formats = array_map(
            static fn (int|string $value): string => is_int($value) ? '%d' : '%s',
            array_values($data)
        );

        $result = $id > 0
            ? $wpdb->update($this->tableName(), $data, ['id' => $id], $formats, ['%d'])
            : $wpdb->insert($this->tableName(), $data, $formats);

        return $result !== false;
    }

    /**
     * Every column that can be matched or sorted by.
     *
     * @return array<string, '%d'|'%s'>
     */
    private function columns(): array
    {
        return self::SHARED_FILTERS + $this->filters();
    }

    /**
     * The WHERE clause for the filters among the arguments, and its values.
     *
     * @param array<string, mixed> $args
     * @return array{string, array<int, mixed>}
     */
    private function buildWhere(array $args): array
    {
        $where = [];
        $values = [];

        foreach ($this->columns() as $column => $placeholder) {
            if (isset($args[$column])) {
                $where[] = "{$column} = {$placeholder}";
                $values[] = $placeholder === '%d' ? (int) $args[$column] : $args[$column];
            }
        }

        return [$where === [] ? '' : ' WHERE ' . implode(' AND ', $where), $values];
    }

    /** The table name quoted for a statement. */
    private function from(): string
    {
        return '`' . esc_sql($this->tableName()) . '`';
    }

    /**
     * Bind values to a statement, all at once.
     *
     * prepare() objects to a statement with no placeholders, so one without
     * values is passed through.
     *
     * @param array<int, mixed> $values
     */
    private function bind(string $sql, array $values): string
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        return $values === [] ? $sql : (string) $wpdb->prepare($sql, ...$values);
    }
}
