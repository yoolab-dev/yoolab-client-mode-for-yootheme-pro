<?php

declare(strict_types=1);

use ClientMode\Wordpress\ContentGuard;

require_once __DIR__ . '/../doubles/wordpress.php';

const STORED = "<p>Old</p>\n<!--more-->\n<!-- {\"type\":\"layout\",\"v\":1} -->";

/** What reaches the database when a client saves this content. */
function guarded(string $content, array $data = [], int $id = 7): string
{
    $data += ['post_type' => 'page', 'post_content' => addslashes($content)];

    return stripslashes(ContentGuard::handle($data, ['ID' => $id])['post_content']);
}

beforeEach(function () {
    $GLOBALS['cm_posts'] = [7 => STORED];
    $this->log = ini_set('error_log', '/dev/null');
});

afterEach(function () {
    ContentGuard::$saving = 0;
    unset($GLOBALS['cm_posts'], $GLOBALS['cm_revisions'], $GLOBALS['cm_revisions_asked'], $GLOBALS['cm_locale']);
    $_REQUEST = [];
    ini_set('error_log', (string) $this->log);
});

it('stores the page that RouteGuard rebuilt', function (string $content) {
    ContentGuard::$saving = 7;

    expect(guarded($content))->toBe($content)
        ->and(guarded($content, ['post_type' => 'revision', 'post_parent' => 7], 0))->toBe($content);
})->with([
    'plain' => ["<p>New \"text\"</p>\n<!--more-->\n<!-- {\"type\":\"layout\",\"v\":2,\"t\":\"a\\\\nb\"} -->"],
    'agency comment in the text' => ["<!-- agency --><p>New</p>\n<!--more-->\n<!-- {\"type\":\"layout\",\"v\":2} -->"],
]);

it('stops the save when YOOtheme would read another layout than the rebuilt one', function (string $content) {
    ContentGuard::$saving = 7;

    expect(fn() => guarded($content))->toThrow(RuntimeException::class, 'Not saved.');
})->with([
    'layout in the text' => ["<img src=\"x<!-- {\"type\":\"layout\",\"evil\":1} -->.jpg\">\n<!--more-->\n<!-- {\"type\":\"layout\",\"v\":2} -->"],
    'no layout' => ['<p>New</p>'],
]);

it('refuses a layout from any other door', function () {
    expect(guarded('<!-- {"type":"layout","evil":1} -->'))->toBe(STORED)
        ->and(fn() => guarded('<!-- {"type":"layout","evil":1} -->', [], 8))->toThrow(RuntimeException::class, 'Not saved.');
});

it('refuses in every language', function (string $locale, string $message) {
    $GLOBALS['cm_locale'] = $locale;

    expect(fn() => guarded('<!-- {"type":"layout","evil":1} -->', [], 8))->toThrow(RuntimeException::class, $message);
})->with([
    ['pt_BR', 'Não salvo. Este conteúdo'],
    ['es_ES', 'No se ha guardado. Este contenido'],
    ['de_DE', 'Nicht gespeichert. Dieser Inhalt'],
    ['fr_FR', 'Not saved. This content'],
]);

it('guards attachments too, and leaves their normal text alone', function () {
    $filters = (require __DIR__ . '/../../modules/clientmode-wordpress/bootstrap.php')['filters'];
    $attachment = ['post_type' => 'attachment'];

    expect($filters['wp_insert_attachment_data'] ?? null)->toBe($filters['wp_insert_post_data'])
        ->and(fn() => guarded('<!-- {"type":"layout","evil":1} -->', $attachment, 9))->toThrow(RuntimeException::class, 'Not saved.')
        ->and(guarded('A photo of "us" <em>here</em>', $attachment, 9))->toBe('A photo of "us" <em>here</em>')
        ->and(guarded('A photo', $attachment, 0))->toBe('A photo');
});

it('refuses to restore a revision that holds another layout, before WordPress reports it as done', function () {
    $GLOBALS['cm_revisions'] = [15 => new WP_Post(7, '<!-- {"type":"layout","v":0} -->')];
    $_REQUEST = ['action' => 'restore', 'revision' => '15'];

    expect(fn() => ContentGuard::restore())->toThrow(RuntimeException::class, htmlspecialchars(ClientMode\Refusal::CONTENT, ENT_QUOTES));
});

it('lets a revision with the stored layout through, and a request that restores nothing', function (array $request) {
    $GLOBALS['cm_revisions'] = [15 => new WP_Post(7, "<p>Older text</p>\n<!-- {\"type\":\"layout\",\"v\":1} -->"), 16 => new WP_Post(7, '<!-- {"type":"layout","v":0} -->')];
    $_REQUEST = $request;
    ContentGuard::restore();

    expect(true)->toBeTrue();
})->with([
    'the same layout' => [['action' => 'restore', 'revision' => '15']],
    'another action' => [['action' => 'diff', 'revision' => '16']],
    'no action' => [['revision' => '16']],
    'a revision that does not exist' => [['action' => 'restore', 'revision' => '99']],
]);

it('reads the number of the revision as WordPress reads it, so both look at the same one', function (mixed $sent, int $asked) {
    $_REQUEST = ['action' => 'restore'] + ($sent === null ? [] : ['revision' => $sent]);
    ContentGuard::restore();

    expect($GLOBALS['cm_revisions_asked'])->toBe([$asked]);
})->with([
    'a number' => ['15', 15],
    'a number followed by text' => ['15abc', 15],
    'a negative number' => ['-15', 15],
    'text' => ['abc', 0],
    'a list: WordPress reads 1' => [['x'], 1],
    'an empty list' => [[], 0],
    'nothing' => [null, 0],
]);
