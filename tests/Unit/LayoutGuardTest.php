<?php

declare(strict_types=1);

use ClientMode\Content;
use ClientMode\LayoutGuard;
use ClientMode\ValueRefused;
use YOOtheme\Builder;

require_once __DIR__ . '/../doubles/yootheme.php';

/** The log lines written for a rebuilt save that YOOtheme answered like this. */
function saveLog(string $answer): string
{
    $file = (string) tempnam(sys_get_temp_dir(), 'cm');
    $log = ini_set('error_log', $file);
    (new ReflectionProperty(LayoutGuard::class, 'save'))->setValue(null, ['page' => 7, 'user' => 2, 'context' => 'save', 'changed' => 1]);
    LayoutGuard::logSave($answer);
    LayoutGuard::logSave('{"id":7}'); // the same save is never logged twice
    ini_set('error_log', (string) $log);
    $lines = (string) file_get_contents($file);
    unlink($file);

    return $lines;
}

it('logs a save once YOOtheme has stored it', function () {
    expect(substr_count(saveLog('{"id":7,"collision":{}}'), '"client_save"'))->toBe(1);
});

it('logs no save that YOOtheme did not store', function (string $answer) {
    expect(saveLog($answer))->toBe('');
})->with(['newer version' => ['{"hasCollision":true,"collision":{}}'], 'no JSON' => ['<p>Error</p>'], 'empty' => ['']]);

/** A page as stored: a section that is released, with a headline in it, and a headline beside it that is not. */
function storedPage(): string
{
    return (string) json_encode(['type' => 'layout', 'children' => [
        ['type' => 'section', 'props' => ['yoolab_client' => true], 'children' => [['type' => 'headline', 'props' => ['content' => 'Welcome']]]],
        ['type' => 'headline', 'props' => ['content' => 'Imprint']],
    ], 'props' => new stdClass()]);
}

/** What the browser sends back: the same page with these two headlines. */
function sentPage(string $released, string $kept = 'Imprint'): stdClass
{
    $page = json_decode(storedPage());
    $page->children[0]->children[0]->props->content = $released;
    $page->children[1]->props->content = $kept;

    return $page;
}

/** rebuild() as the adapters call it, with what it wrote to the log. The sanitizer refuses a value that is only a script. */
function rebuilt(?string $stored, mixed $submitted, string $context = 'save'): array
{
    $builder = new Builder(['headline' => ['fields' => ['content' => ['type' => 'editor']]]]);
    $sanitize = static fn(string $kind, string $value): string => trim(strip_tags((string) preg_replace('~<script.*?</script>~s', '', $value)));
    $file = (string) tempnam(sys_get_temp_dir(), 'cm');
    $log = ini_set('error_log', $file);
    (new ReflectionProperty(LayoutGuard::class, 'save'))->setValue(null, null);
    try {
        $layout = LayoutGuard::rebuild($builder, $stored, $submitted, $sanitize, $context, 7, 2);
        LayoutGuard::logSave('{"id":7}');
    } finally {
        ini_set('error_log', (string) $log);
        $lines = array_map(static fn(string $line): string => (string) preg_replace('/^\[[^\]]*\] /', '', $line), file($file, FILE_IGNORE_NEW_LINES) ?: []);
        unlink($file);
    }

    return [$layout, $lines];
}

it('takes a released value into the stored layout and logs the save', function () {
    [$layout, $lines] = rebuilt(storedPage(), sentPage('Hello <b>there</b>'));

    expect(json_encode($layout))->toBe(json_encode(sentPage('Hello there')))
        ->and($lines)->toBe(['{"plugin":"clientmode","level":"INFO","event":"client_save","page":7,"user":2,"context":"save","changed":1}']);
});

it('keeps a value that is not released, says where in the log, and saves the rest', function () {
    [$layout, $lines] = rebuilt(storedPage(), sentPage('Hello', 'Changed imprint'));

    expect(json_encode($layout))->toBe(json_encode(sentPage('Hello')))
        ->and($lines)->toBe([
            '{"plugin":"clientmode","level":"WARN","event":"values_refused","page":7,"user":2,"context":"save","paths":["0-1.content"]}',
            '{"plugin":"clientmode","level":"INFO","event":"client_save","page":7,"user":2,"context":"save","changed":1}',
        ]);
});

it('refuses a page without a stored layout, a layout the builder cannot read, and anything that is no layout', function (?string $stored, mixed $submitted) {
    expect(rebuilt($stored, $submitted))->toBe([null, []]);
})->with([
    'no layout stored' => [null, new stdClass()],
    'a stored layout the builder cannot read' => ['[1]', new stdClass()],
    'an array' => [storedPage(), ['type' => 'layout']],
    'a text' => [storedPage(), storedPage()],
    'nothing' => [storedPage(), null],
]);

it('refuses a changed structure, with the place in the log and no save', function (Closure $change, string $path) {
    $page = sentPage('Welcome');
    $change($page);

    expect(rebuilt(storedPage(), $page))->toBe([null, ['{"plugin":"clientmode","level":"WARN","event":"structure_refused","page":7,"user":2,"context":"save","path":"' . $path . '"}']]);
})->with([
    'an element less' => [static fn(stdClass $page): mixed => array_pop($page->children), '0'],
    'another element in its place' => [static fn(stdClass $page): string => $page->children[1]->type = 'html', '0-1'],
]);

it('stops a save with a value the sanitizer refuses, and names it for the client', function () {
    expect(fn() => rebuilt(storedPage(), sentPage('<script>alert(1)</script>')))
        ->toThrow(ValueRefused::class, 'Not saved. This text contains only code that is not allowed: <script>alert(1)</script>');
});

it('shows the stored value in a preview of a refused one, and logs no save for a preview', function () {
    [$layout, $lines] = rebuilt(storedPage(), sentPage('<script>alert(1)</script>'), 'preview');

    expect(json_encode($layout))->toBe(json_encode(sentPage('Welcome')))
        ->and($lines)->toBe(['{"plugin":"clientmode","level":"WARN","event":"values_refused","page":7,"user":2,"context":"preview","paths":["0-0-0.content"]}']);
});

it('logs a refused save not at all as a save, even when YOOtheme answers with a page', function () {
    $file = (string) tempnam(sys_get_temp_dir(), 'cm');
    $log = ini_set('error_log', $file);
    try {
        rebuilt(storedPage(), sentPage('<script>alert(1)</script>'));
    } catch (ValueRefused) {
        LayoutGuard::logSave('{"id":7}');
    } finally {
        ini_set('error_log', (string) $log);
        $lines = (string) file_get_contents($file);
        unlink($file);
    }

    expect($lines)->not->toContain('client_save');
});

it('keeps an element that holds code, though its section is released and its definition does not say its name', function () {
    $stored = (string) json_encode(['type' => 'layout', 'props' => new stdClass(), 'children' => [
        ['type' => 'html', 'props' => ['yoolab_client' => true, 'content' => '<div>Agency</div>']],
        ['type' => 'headline', 'props' => ['yoolab_client' => true, 'content' => 'Welcome']],
        ['type' => 'gone', 'props' => ['yoolab_client' => true, 'content' => 'An element YOOtheme does not know']],
    ]]);
    $sent = json_decode($stored);
    foreach ($sent->children as $child) {
        $child->props->content = 'By the client';
    }
    $editor = ['fields' => ['content' => ['type' => 'editor']]];
    $merger = Content::merger(new Builder(['html' => $editor, 'headline' => $editor]), static fn(string $kind, string $value): string => $value);
    $layout = $merger->merge(json_decode($stored), $sent);

    expect(array_map(static fn(stdClass $child): string => $child->props->content, $layout->children))->toBe(['<div>Agency</div>', 'By the client', 'An element YOOtheme does not know'])
        ->and($merger->changed)->toBe(1);
});
