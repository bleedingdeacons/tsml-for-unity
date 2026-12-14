<?php

declare(strict_types=1);

namespace TsmlForUnity\Tests\Unit;

use TsmlForUnity\Support\PostTitle;

/*
 * Tests for PostTitle, the one place that decides how a name becomes a post
 * title and back.
 */

covers(PostTitle::class);

it('round trips a name', function (string $name) {
    expect(PostTitle::decode(PostTitle::encode($name)))->toBe($name);
})->with([
    'plain' => ['Tuesday Group'],
    'ampersand' => ['Tom & Jerry'],
    'both quotes' => ['The "Early" Bird\'s Group'],
    'markup' => ['<b>Bold</b>'],
    'accents' => ['Café Réunion'],
    'an entity somebody typed' => ['Fish &amp; Chips'],
    'empty' => [''],
]);

it('stores quotes and ampersands as entities', function () {
    expect(PostTitle::encode('O\'Brien & "Co"'))->toBe('O&apos;Brien &amp; &quot;Co&quot;');
});

it('reads entities other software wrote', function () {
    // The editor and older imports store numeric and named entities that
    // encode() would never produce.
    expect(PostTitle::decode('St&#8217;s &amp; Caf&eacute;'))->toBe('St’s & Café');
});
