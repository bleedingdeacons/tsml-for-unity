<?php

declare(strict_types=1);

namespace TsmlForUnity\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use TsmlForUnity\Members\TsmlMemberFields;
use TsmlForUnity\Members\TsmlPanellistRadioValues;
use TsmlForUnity\Tests\TestCase;

use function Brain\Monkey\Functions\when;

/**
 * Tests for converting the stored panellist lists to the radio field's values.
 *
 * A PHPUnit class in separate processes for the reason given in
 * {@see AcfFieldKeyResolverResolveTest}: acf_get_field() must not stay defined.
 */
#[CoversClass(TsmlPanellistRadioValues::class)]
class TsmlPanellistRadioValuesTest extends TestCase
{
    private const FLAG = TsmlMemberFields::FIELD_TELEPHONE_PANELLIST;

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

    private function acfFieldIs(string $type): void
    {
        when('acf_get_field')->alias(static fn (string $key): array => ['key' => $key, 'type' => $type]);
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[Test]
    public function it_turns_each_list_into_one_value(): void
    {
        $this->acfFieldIs('radio');
        $this->meta = [
            1 => [self::FLAG => ['yes']],
            2 => [self::FLAG => ['no']],
            3 => [self::FLAG => ['yes', 'no']],
            4 => [self::FLAG => ''],
            5 => [self::FLAG => 'yes'],
            6 => ['unrelated' => ['kept']],
        ];

        TsmlPanellistRadioValues::maybeRun();

        $this->assertSame([
            1 => [self::FLAG => 'yes'],
            2 => [self::FLAG => 'no'],
            3 => [self::FLAG => 'yes'],
            4 => [self::FLAG => 'no'],
            5 => [self::FLAG => 'yes'],
            6 => ['unrelated' => ['kept']],
        ], $this->meta);
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[Test]
    public function it_waits_until_the_radio_field_has_been_imported(): void
    {
        $this->meta = $before = [1 => [self::FLAG => ['yes', 'no']]];

        TsmlPanellistRadioValues::maybeRun(); // no ACF at all
        $this->acfFieldIs('checkbox');
        TsmlPanellistRadioValues::maybeRun();

        $this->assertSame($before, $this->meta);
        $this->assertSame([], $this->options, 'it must try again on the next request');
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[Test]
    public function it_runs_only_once(): void
    {
        $this->acfFieldIs('radio');
        TsmlPanellistRadioValues::maybeRun();

        $this->meta = $later = [1 => [self::FLAG => ['yes']]];
        TsmlPanellistRadioValues::maybeRun();

        $this->assertSame($later, $this->meta);
    }
}
