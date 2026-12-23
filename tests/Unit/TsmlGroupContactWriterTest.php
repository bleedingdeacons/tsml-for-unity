<?php

declare(strict_types=1);

namespace TsmlForUnity\Tests\Unit;

use BleedingDeacons\WpMocks\WpState;
use InvalidArgumentException;
use TsmlForUnity\Contacts\TsmlContact;
use TsmlForUnity\Groups\TsmlGroupContactWriter;
use TsmlForUnity\Groups\TsmlGroupFields;

use function Brain\Monkey\Functions\when;

covers(TsmlGroupContactWriter::class);

beforeEach(function () {
    WpState::$postTypes = [5 => TsmlGroupFields::POST_TYPE, 6 => 'page'];

    when('wp_slash')->alias('addslashes');
    $this->written = [];
    when('update_post_meta')->alias(function (int $id, string $key, mixed $value): bool {
        // As core does.
        $this->written[$id][$key] = stripslashes($value);

        // And as core answers when the value was there already.
        return false;
    });

    $this->writer = new TsmlGroupContactWriter();
});

it('replaces all three contacts, clearing the places left over', function () {
    $saved = $this->writer->saveContacts(5, [
        new TsmlContact('Alice O\'Hara', 'alice@example.org', '0117 496 0001'),
        new TsmlContact('Bob \\ Rob', '', '0117 496 0002'),
    ]);

    expect($saved)->toBeTrue()
        ->and($this->written)->toBe([5 => [
            'contact_1_name' => 'Alice O\'Hara',
            'contact_1_email' => 'alice@example.org',
            'contact_1_phone' => '0117 496 0001',
            'contact_2_name' => 'Bob \\ Rob',
            'contact_2_email' => '',
            'contact_2_phone' => '0117 496 0002',
            'contact_3_name' => '',
            'contact_3_email' => '',
            'contact_3_phone' => '',
        ]]);
});

it('writes the group\'s own email, and nothing else', function () {
    expect($this->writer->saveEmail(5, 'group@example.org'))->toBeTrue()
        ->and($this->written)->toBe([5 => ['email' => 'group@example.org']]);
});

it('writes nothing to what is not a group', function (int $id) {
    expect($this->writer->saveEmail($id, 'group@example.org'))->toBeFalse()
        ->and($this->writer->saveContacts($id, []))->toBeFalse()
        ->and($this->written)->toBe([]);
})->with(['another post' => [6], 'nothing' => [99], 'zero' => [0]]);

it('refuses a fourth contact before writing any', function () {
    expect(fn () => $this->writer->saveContacts(5, array_fill(0, 4, new TsmlContact('Alice'))))
        ->toThrow(InvalidArgumentException::class)
        ->and($this->written)->toBe([]);
});
