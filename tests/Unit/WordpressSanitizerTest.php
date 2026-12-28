<?php

declare(strict_types=1);

use ClientMode\Wordpress\Sanitizer;

require_once __DIR__ . '/../doubles/wordpress.php';
require_once __DIR__ . '/../doubles/browser.php';

it('takes images of the uploads folder', function (string $image) {
    expect(Sanitizer::sanitize('image', $image))->toBe($image);
})->with(['', 'wp-content/uploads/2026/12/photo-1.jpg', '/wp-content/uploads/Größe (2)_final@2x.webp', 'wp-content/uploads/a%20b.svg']);

it('refuses an image address that is anything else', function (string $image) {
    expect(Sanitizer::sanitize('image', $image))->toBe('');
})->with([
    'layout comment' => ['wp-content/uploads/x<!-- {"type":"layout","children":[]} -->.jpg'],
    'quote' => ['wp-content/uploads/x" onerror="alert(1).jpg'],
    'single quote' => ["wp-content/uploads/x'.jpg"],
    'braces' => ['wp-content/uploads/{x}.jpg'],
    'backslash' => ['wp-content/uploads/x\\.jpg'],
    'line break' => ["wp-content/uploads/x\n.jpg"],
    'line break at the end' => ["wp-content/uploads/x.jpg\n"],
    'parent folder' => ['wp-content/uploads/../x.jpg'],
    'elsewhere' => ['https://evil.test/x.jpg'],
]);
