<?php

declare(strict_types=1);

use ClientMode\Value;

it('takes the links YOOtheme embeds', function (string $url) {
    expect(Value::embed($url))->toBe($url);
})->with([
    'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://youtu.be/dQw4w9WgXcQ?si=a_b-c&t=10', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?controls=0',
    'https://m.youtube.com/watch?app=desktop&v=dQw4w9WgXcQ&t=1m2s', 'https://www.youtube.com/shorts/dQw4w9WgXcQ', 'https://vimeo.com/76979871', 'https://player.vimeo.com/video/76979871?h=8272103f6e',
]);

it('refuses every other video address', function (string $url) {
    expect(Value::embed($url))->toBe('');
})->with([
    'https://evil.test/x.mp4', 'https://evil.test/youtube.com/embed/dQw4w9WgXcQ', 'https://youtube.com.evil.test/embed/dQw4w9WgXcQ', 'https://evil.test/?u=vimeo.com/123',
    'javascript:alert(1)//youtu.be/dQw4w9WgXcQ', '//youtu.be/dQw4w9WgXcQ', 'https://youtu.be/dQw4w9WgXcQ"onload="alert(1)', 'https://youtu.be/dQw4w9WgXcQ?a=<!--', 'https://user@youtu.be/dQw4w9WgXcQ',
    'https://www.youtube.com/@channel', "https://vimeo.com/123\nx",
]);

it('takes dates and coordinates in their own form only', function () {
    foreach (['2027-01-31T10:00:00.000Z', '2027-01-31T10:00+02:00', '2027-01-31'] as $date) {
        expect(Value::date($date))->toBe($date);
    }
    foreach (['2027-01-31; reload: true', 'tomorrow', "2027-01-31\n;", '2027-01-31T10:00:00Z; date: x'] as $date) {
        expect(Value::date($date))->toBe('');
    }
    foreach (['53.5502,9.992', '-33.86, 151.2'] as $place) {
        expect(Value::location($place))->toBe($place);
    }
    foreach (['Hamburg', '53.5', '1,2,3', '1,2"><script>', '53.5502,9.992<!--'] as $place) {
        expect(Value::location($place))->toBe('');
    }
});

it('takes a value with spaces around it, and stores it without them', function () {
    expect(Value::embed("  https://youtu.be/abcdefghijk \n"))->toBe('https://youtu.be/abcdefghijk')
        ->and(Value::embed(' https://vimeo.com/123456 '))->toBe('https://vimeo.com/123456')
        ->and(Value::date(" 2027-01-31\n"))->toBe('2027-01-31')
        ->and(Value::location(" 48.2, 16.3\t"))->toBe('48.2, 16.3');
});

it('names a refused value for the client, cut to a line', function () {
    expect(ClientMode\ValueRefused::of('link', '  ' . str_repeat('a', 100) . '  ')->getMessage())->toBe('Not saved. This link cannot be used: ' . str_repeat('a', 79) . '…')
        ->and(ClientMode\ValueRefused::of('date', ' tomorrow ')->getMessage())->toBe('Not saved. This is not a date: tomorrow');
});
