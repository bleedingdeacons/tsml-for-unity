<?php

declare(strict_types=1);

namespace TsmlForUnity\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use TsmlForUnity\Members\TsmlMemberFields;
use TsmlForUnity\Members\TsmlPanellistFieldRename;
use TsmlForUnity\Tests\TestCase;

use function Brain\Monkey\Functions\when;

/**
 * Tests for moving the stored mentor values to the panellist field names.
 *
 * A PHPUnit class in separate processes for the reason given in
 * {@see AcfFieldKeyResolverResolveTest}: acf_get_field() must not stay defined.
 */
#[CoversClass(TsmlPanellistFieldRename::class)]
class TsmlPanellistFieldRenameTest extends TestCase
{
    private const OLD_FLAG = 'service-layout-group_is-telephone-mentor';
    private const OLD_ASSIGNED = 'service-layout-group_telephone-mentor';

    /** @var array<int, array<string, mixed>> Post meta, by post ID */
    private array $meta = [];

    /** @var array<string, mixed> */
    private array $options = [];

    private mixed $previousWpdb = null;

    protected function setUp(): void
    {
        parent::setUp();

        when('get_option')->alias(fn (string $name, $default = false) => $this->options[$name] ?? $default);
        when('update_option')->alias(function (string $name, $value): bool {
            $this->options[$name] = $value;

            return true;
        });
        when('get_metadata')->alias(
            fn (string $type, int $id, string $key): array => isset($this->meta[$id][$key]) ? [$this->meta[$id][$key]] : []
        );
        when('update_metadata')->alias(function (string $type, int $id, string $key, $value): bool {
            $this->meta[$id][$key] = $value;

            return true;
        });
        when('delete_metadata')->alias(function (string $type, int $id, string $key): bool {
            unset($this->meta[$id][$key]);

            return true;
        });

        $this->previousWpdb = $GLOBALS['wpdb'] ?? null;
        $GLOBALS['wpdb'] = new class ($this->meta) {
            public string $postmeta = 'wp_postmeta';

            /** @param array<int, array<string, mixed>> $meta */
            public function __construct(private array &$meta)
            {
            }

            public function prepare(string $sql, string $key): string
            {
                return $key;
            }

            /** @return list<string> IDs come back from the database as strings */
            public function get_col(string $key): array
            {
                return array_map('strval', array_keys(array_filter(
                    $this->meta,
                    static fn (array $row): bool => array_key_exists($key, $row)
                )));
            }
        };
    }

    protected function tearDown(): void
    {
        $GLOBALS['wpdb'] = $this->previousWpdb;
        parent::tearDown();
    }

    private function acfNamesTheFields(string $flag, string $assigned): void
    {
        $names = [
            TsmlMemberFields::KEY_TELEPHONE_PANELLIST => $flag,
            TsmlMemberFields::KEY_ASSIGNED_PANELLIST  => $assigned,
        ];
        when('acf_get_field')->alias(static fn (string $key): array => ['key' => $key, 'name' => $names[$key]]);
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[Test]
    public function it_moves_the_values_and_their_acf_references(): void
    {
        $this->acfNamesTheFields('is-telephone-panellist', 'telephone-panellist');
        $this->meta = [
            5 => [
                self::OLD_FLAG           => ['yes'],
                '_' . self::OLD_FLAG     => TsmlMemberFields::KEY_TELEPHONE_PANELLIST,
                self::OLD_ASSIGNED       => ['77'],
                '_' . self::OLD_ASSIGNED => TsmlMemberFields::KEY_ASSIGNED_PANELLIST,
            ],
            6 => ['unrelated' => 'kept'],
        ];

        TsmlPanellistFieldRename::maybeRun();

        $this->assertSame([
            5 => [
                TsmlMemberFields::FIELD_TELEPHONE_PANELLIST       => ['yes'],
                '_' . TsmlMemberFields::FIELD_TELEPHONE_PANELLIST => TsmlMemberFields::KEY_TELEPHONE_PANELLIST,
                TsmlMemberFields::FIELD_ASSIGNED_PANELLIST        => ['77'],
                '_' . TsmlMemberFields::FIELD_ASSIGNED_PANELLIST  => TsmlMemberFields::KEY_ASSIGNED_PANELLIST,
            ],
            6 => ['unrelated' => 'kept'],
        ], $this->meta);
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[Test]
    public function the_old_value_wins_over_one_written_before_the_import(): void
    {
        $this->acfNamesTheFields('is-telephone-panellist', 'telephone-panellist');
        $this->meta = [5 => [
            self::OLD_FLAG                              => ['yes'],
            TsmlMemberFields::FIELD_TELEPHONE_PANELLIST => ['no'],
        ]];

        TsmlPanellistFieldRename::maybeRun();

        $this->assertSame([5 => [TsmlMemberFields::FIELD_TELEPHONE_PANELLIST => ['yes']]], $this->meta);
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[Test]
    public function it_waits_until_both_fields_have_been_imported(): void
    {
        $this->meta = $before = [5 => [self::OLD_FLAG => ['yes']]];

        TsmlPanellistFieldRename::maybeRun(); // no ACF at all
        $this->acfNamesTheFields('is-telephone-mentor', 'telephone-mentor');
        TsmlPanellistFieldRename::maybeRun();
        $this->acfNamesTheFields('is-telephone-panellist', 'telephone-mentor');
        TsmlPanellistFieldRename::maybeRun();

        $this->assertSame($before, $this->meta);
        $this->assertSame([], $this->options, 'it must try again on the next request');
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[Test]
    public function it_runs_only_once(): void
    {
        $this->acfNamesTheFields('is-telephone-panellist', 'telephone-panellist');
        TsmlPanellistFieldRename::maybeRun();

        $this->meta = $later = [5 => [self::OLD_FLAG => ['yes']]];
        TsmlPanellistFieldRename::maybeRun();

        $this->assertSame($later, $this->meta);
    }
}
