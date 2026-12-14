<?php

declare(strict_types=1);

namespace TsmlForUnity\Tests\Unit;

use TsmlForUnity\UnityVersion;

covers(UnityVersion::class);

test('only a new enough Unity is supported', function (?string $version, bool $supported) {
    expect(UnityVersion::isSupported($version))->toBe($supported);
})->with([
    'none, or stood down by its kill switch' => [null, false],
    'too old' => ['2.104.0', false],
    'too old, though it sorts later as text' => ['2.99.9', false],
    'the minimum' => [UnityVersion::MINIMUM, true],
    'a later fix' => ['2.500.1', true],
    'a later feature' => ['2.501.0', true],
]);

test('the running Unity is read from the version it declares', function () {
    expect(UnityVersion::isAvailable())->toBe(UnityVersion::isSupported(UNITY_VERSION));
});
