<?php

declare(strict_types=1);

use ClientMode\Refusal;

it('compares layouts by content, not by spelling', function (?string $one, ?string $other, bool $same) {
    expect(Refusal::sameLayout($one, $other))->toBe($same);
})->with([
    'none' => [null, null, true],
    'removed' => [null, '{"type":"layout"}', false],
    'added' => ['{"type":"layout"}', null, false],
    'escaped' => ['{"a":"\u003Cp>é/"}', '{"a":"<p>\u00e9\/"}', true],
    'changed' => ['{"a":"x"}', '{"a":"y"}', false],
    'object and list' => ['{"props":{}}', '{"props":[]}', false],
    'broken' => ['{a}', '{b}', false],
]);
