<?php

declare(strict_types=1);

use ClientMode\PageRequest;
use ClientMode\ThemeVersion;

$encode = fn(mixed $page): string => base64_encode((string) json_encode($page));

it('reads a page request and rebuilds the body from scratch', function () use ($encode) {
    $page = PageRequest::decode($encode(['id' => '7', 'content' => ['type' => 'layout'], 'collision' => ['contentHash' => 'h'], 'extra' => 1]));
    $body = $page?->body((object) ['type' => 'layout', 'props' => new stdClass()]);
    expect($page?->id)->toBe(7)
        ->and($body['overwrite'] ?? null)->toBeFalse()
        ->and(base64_decode($body['page'] ?? ''))->toBe('{"id":7,"content":{"type":"layout","props":{}},"collision":{"contentHash":"h"}}');
});

it('passes a confirmed overwrite on, and nothing that only looks like one', function (mixed $overwrite, bool $expected) use ($encode) {
    $body = PageRequest::decode($encode(['id' => 7]), $overwrite)?->body(new stdClass());
    expect($body['overwrite'] ?? null)->toBe($expected);
})->with([[true, true], [false, false], [null, false], ['1', false], [1, false]]);

it('refuses anything else', function (mixed $raw) {
    expect(PageRequest::decode($raw))->toBeNull();
})->with([
    'nothing' => [null], 'array' => [['id' => 1]], 'not base64' => ['%%%'], 'no id' => [$encode(['content' => null])],
    'zero' => [$encode(['id' => 0])], 'text id' => [$encode(['id' => 'x'])], 'list' => [$encode([1])],
]);

it('fails closed on old and unknown YOOtheme versions', function (mixed $version, bool $ok) {
    expect(ThemeVersion::supported($version))->toBe($ok);
})->with([['5.0.60', true], ['5.0.61', true], ['5.1.0-beta.4', true], ['5.0.59', false], ['5.0.60-beta', false], [null, false], ['', false]]);
