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

it('takes a video of the uploads folder, YouTube or Vimeo', function () {
    expect(Sanitizer::sanitize('video', 'wp-content/uploads/a.mp4'))->toBe('wp-content/uploads/a.mp4')
        ->and(Sanitizer::sanitize('video', 'https://youtu.be/dQw4w9WgXcQ'))->toBe('https://youtu.be/dQw4w9WgXcQ')
        ->and(Sanitizer::sanitize('video', 'wp-content/uploads/a.jpg'))->toBe('')
        ->and(Sanitizer::sanitize('image', 'wp-content/uploads/a.mp4'))->toBe('')
        ->and(Sanitizer::sanitize('video', 'https://evil.test/a.mp4'))->toBe('');
});

it('cleans encoded markup in texts and HTML', function (string $kind) {
    $clean = Sanitizer::sanitize($kind, '&lt;img src=x onerror=alert(1)&gt;');

    expect(Browser::caption($clean))->toBe(['text' => '<img src=x onerror=alert(1)>', 'live' => []]);
})->with(['text', 'html']);

it('encodes quotes where a template prints the value inside an attribute', function () {
    expect(Sanitizer::sanitize('attribute', 'x" onerror="alert(1)'))->toBe('x&quot; onerror=&quot;alert(1)')
        ->and(Sanitizer::sanitize('text', 'He said "hi"'))->toBe('He said "hi"');
});

it('keeps a percent sign, and the spaces of a sentence only', function (string $kind) {
    expect(Sanitizer::sanitize($kind, " 70%cacau \n  100%de "))->toBe('70%cacau 100%de');
})->with(['text', 'attribute']);

it('refuses a link whose scheme is hidden', function () {
    expect(Sanitizer::sanitize('link', 'javascript&#58alert(1)//?:'))->toBe('')
        ->and(Sanitizer::sanitize('link', '/shop?a=1&b=2#c'))->toBe('/shop?a=1&b=2#c');
});

it('keeps the line breaks of a title and no other tag', function () {
    expect(Sanitizer::sanitize('text', 'One<br>two<BR />three <b>four</b>'))->toBe('One<br>two<br>three four')
        ->and(Sanitizer::sanitize('text', 'A<br onclick="alert(1)">b'))->toBe('Ab')
        ->and(Sanitizer::sanitize('text', "A\u{E000}b"))->toBe('Ab')
        ->and(Sanitizer::sanitize('attribute', 'One<br>two'))->toBe('Onetwo');
});

it('never lets a line break complete another tag', function (string $attack) {
    for ($at = 0; $at <= strlen($attack); $at++) {
        $clean = Sanitizer::sanitize('text', substr($attack, 0, $at) . '<br>' . substr($attack, $at));
        expect(array_diff(Browser::between($clean)['live'], ['br']))->toBe([], $clean)
            ->and(array_diff(Browser::caption($clean)['live'], ['br']))->toBe([], $clean)
            ->and($clean)->not->toContain('<!--')->not->toContain('-->')
            ->and(Sanitizer::sanitize('text', $clean))->toBe($clean);
    }
})->with([
    'tag' => ['<img src=x onerror=alert(1)>'],
    'encoded tag' => ['&lt;img src=x onerror=alert(1)&gt;'],
    'numeric' => ['&#60img src=x onerror=alert(1)>'],
    'encoded twice' => ['&amp;lt;img src=x onerror=alert(1)&amp;gt;'],
    'layout comment' => ['<!-- {"type":"layout"} -->'],
    'end of the comment' => ['x --> <script>alert(1)</script>'],
]);
