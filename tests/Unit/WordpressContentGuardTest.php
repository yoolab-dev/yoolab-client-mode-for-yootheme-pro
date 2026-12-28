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
    unset($GLOBALS['cm_posts']);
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

it('guards attachments too, and leaves their normal text alone', function () {
    $filters = (require __DIR__ . '/../../modules/clientmode-wordpress/bootstrap.php')['filters'];
    $attachment = ['post_type' => 'attachment'];

    expect($filters['wp_insert_attachment_data'] ?? null)->toBe($filters['wp_insert_post_data'])
        ->and(fn() => guarded('<!-- {"type":"layout","evil":1} -->', $attachment, 9))->toThrow(RuntimeException::class, 'Not saved.')
        ->and(guarded('A photo of "us" <em>here</em>', $attachment, 9))->toBe('A photo of "us" <em>here</em>')
        ->and(guarded('A photo', $attachment, 0))->toBe('A photo');
});
