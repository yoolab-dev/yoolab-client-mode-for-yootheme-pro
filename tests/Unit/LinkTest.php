<?php

declare(strict_types=1);

use ClientMode\Link;

it('keeps a link as typed', function (string $link) {
    expect(Link::clean($link))->toBe($link);
})->with([
    'sample-page/', '/sample-page/', 'cardapio.pdf', 'wp-content/uploads/a.pdf', 'index.php?option=com_content&view=article&id=1', '#contato', '?a=1:2',
    'https://wa.me/55?text=Ol%C3%A1%20mundo&x=1', 'tel:+5511999', 'mailto:a@example.test?subject=x', 'sms:+5511999', 'whatsapp://send?phone=55', '//example.test/x', '',
]);

it('repairs what people type', function (string $typed, string $link) {
    expect(Link::clean($typed))->toBe($link);
})->with([
    [' https://example.test ', 'https://example.test'],
    ['www.example.test', 'http://www.example.test'],
    ['mailto:a@example.test?subject=Olá mundo', 'mailto:a@example.test?subject=Olá%20mundo'],
    ['/a?b=1&amp;c=2', '/a?b=1&c=2'],
]);

it('refuses other schemes and markup', function (string $link) {
    expect(Link::clean($link))->toBe('');
})->with([
    'javascript:alert(1)', 'JavaScript:alert(1)', "java\tscript:alert(1)", ' javascript:alert(1)', 'java script:alert(1)', 'javascript&colon;alert(1)',
    'javascript&amp;colon;alert(1)', '&#106;avascript:alert(1)', 'data:text/html,x', 'vbscript:x', 'ftp://example.test', 'file:///etc/passwd', '/x" onclick="y', '/x<b>',
]);

it('refuses a quote however often it is encoded, and in either way HTML writes it', function (string $link) {
    expect(Link::clean($link))->toBe('');
})->with(['/a&quot;b', '/a&amp;quot;b', '/a&amp;amp;quot;b', '/a&apos;b', '/a&amp;apos;b', '/a&#39;b', '/a&amp;#x27;b', '/a&lt;b', '/a&amp;gt;b', '/a&bsol;b']);

it('takes an allowed scheme in capitals, and control characters do not hide another one', function () {
    expect(Link::clean('HTTPS://Example.test/A'))->toBe('HTTPS://Example.test/A')
        ->and(Link::clean('MailTo:a@example.test'))->toBe('MailTo:a@example.test')
        ->and(Link::clean("ht\x01tps://example.test"))->toBe('https://example.test')
        ->and(Link::clean("java\x01script:alert(1)"))->toBe('')
        ->and(Link::clean("/a\x00b c"))->toBe('/ab%20c');
});

it('refuses whatever stands before a colon and is no allowed scheme, also what no browser takes for one', function (string $link) {
    expect(Link::clean($link))->toBe('');
})->with([':alert(1)', '1:x', '-javascript:alert(1)', '1javascript:alert(1)', '%6Aavascript:alert(1)']);
