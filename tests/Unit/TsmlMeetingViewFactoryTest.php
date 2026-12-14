<?php

declare(strict_types=1);

namespace TsmlForUnity\Tests\Unit;

use TsmlForUnity\Meetings\TsmlMeetingViewFactory;
use Unity\Meetings\Interfaces\MeetingViewFactory;

/*
 * Tests for TsmlMeetingViewFactory
 */

covers(\TsmlForUnity\Meetings\TsmlMeetingViewFactory::class);

it('implements the factory interface', function () {
    expect(new TsmlMeetingViewFactory())->toBeInstanceOf(MeetingViewFactory::class);
});

/*
 * The factory was never finished: createFrom() deliberately throws rather
 * than silently returning nothing from a non-nullable-in-practice method.
 */
test('create from throws because it is not implemented', function () {
    new TsmlMeetingViewFactory()->createFrom(1);
})->throws(\LogicException::class, 'is not implemented');
