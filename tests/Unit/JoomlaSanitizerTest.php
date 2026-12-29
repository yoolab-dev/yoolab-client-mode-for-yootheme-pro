<?php

declare(strict_types=1);

use ClientMode\Joomla\Sanitizer;

defined('_JEXEC') || define('_JEXEC', 1);
require_once __DIR__ . '/../doubles/joomla.php';
require_once __DIR__ . '/../doubles/browser.php';

it('cleans encoded markup in texts and HTML', function (string $kind) {
    $clean = Sanitizer::sanitize($kind, '&lt;img src=x onerror=alert(1)&gt;');

    expect(Browser::caption($clean))->toBe(['text' => '<img src=x onerror=alert(1)>', 'live' => []]);
})->with(['text', 'html']);

it('encodes quotes where a template prints the value inside an attribute', function () {
    expect(Sanitizer::sanitize('attribute', 'x" onerror="alert(1)'))->toBe('x&quot; onerror=&quot;alert(1)')
        ->and(Sanitizer::sanitize('text', 'He said "hi"'))->toBe('He said "hi"');
});

it('shows a typed less-than sign', function (string $kind) {
    foreach (['a < b', 'We <3 you', '<5 minutes'] as $typed) {
        expect(Browser::between(Sanitizer::sanitize($kind, $typed)))->toBe(['text' => $typed, 'live' => []]);
    }
    expect(Sanitizer::sanitize($kind, 'a <b onclick=x>c</b>'))->toBe('a c');
})->with(['text', 'attribute']);

it('takes the links people use', function (string $link) {
    expect(Sanitizer::sanitize('link', $link))->toBe($link);
})->with(['https://example.test/a?b=1&c=2#d', 'index.php?option=com_content&view=article&id=1:a&Itemid=2', '/', '#top', 'mailto:a@example.test', 'tel:+4312345', 'images/a.pdf']);

it('refuses a link whose scheme is hidden', function (string $link) {
    expect(Sanitizer::sanitize('link', $link))->toBe('');
})->with([
    'plain' => ['javascript:alert(1)'],
    'encoded' => ['javascript&#58;alert(1)'],
    'encoded, no semicolon' => ['javascript&#58alert(1)'],
    'encoded twice' => ['javascript&amp;#58;alert(1)'],
    'first letter encoded' => ['&#106avascript:alert(1)'],
    'tab' => ["java\tscript:alert(1)"],
    'encoded tab, no semicolon' => ['java&#9script:alert(1)'],
]);

it('takes a video of the images folder, YouTube or Vimeo', function () {
    expect(Sanitizer::sanitize('video', 'images/a.webm'))->toBe('images/a.webm')
        ->and(Sanitizer::sanitize('video', 'https://vimeo.com/76979871'))->toBe('https://vimeo.com/76979871')
        ->and(Sanitizer::sanitize('video', 'images/a.jpg'))->toBe('')
        ->and(Sanitizer::sanitize('video', 'media/a.mp4'))->toBe('');
});

it('refuses an image address with markup', function () {
    expect(Sanitizer::sanitize('image', 'images/x<!-- {"a":1} -->.jpg'))->toBe('')
        ->and(Sanitizer::sanitize('image', 'images/x.jpg#joomlaImage://local-images/x.jpg?width=1&height=2'))->toBe('images/x.jpg#joomlaImage://local-images/x.jpg?width=1&height=2');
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
