<?php

declare(strict_types=1);

use ClientMode\Link;
use ClientMode\Markup;

require_once __DIR__ . '/../doubles/browser.php';

it('shows a client\'s plain text as typed, on the page and in the lightbox caption', function (string $value, string $shown) {
    $clean = Markup::text($value);

    expect(Browser::between($clean))->toBe(['text' => $shown, 'live' => []])
        ->and(Browser::caption($clean))->toBe(['text' => $shown, 'live' => []])
        ->and(Markup::text($clean))->toBe($clean);
})->with([
    'quotes' => ['He said "hi" & \'bye\'', 'He said "hi" & \'bye\''],
    'less than' => ['a < b', 'a < b'],
    'less than, as WordPress encodes it' => ['a &lt; b', 'a < b'],
    'heart' => ['We &lt;3 you', 'We <3 you'],
    'a tag written out' => ['The &lt;h1&gt; tag', 'The <h1> tag'],
    'other references' => ['Caf&eacute; &copy; &amp; more', 'Café © & more'],
    'arrow' => ['a --> b --!> c', 'a --> b --!> c'],
    'unfinished tag' => ['a <b', 'a <b'],
]);

it('never lets encoded text become a tag', function (string $value) {
    foreach ([Markup::text($value), Markup::html($value), Markup::html("<p>{$value}</p>")] as $clean) {
        expect(array_diff(Browser::between($clean)['live'], ['p']))->toBe([])
            ->and(array_diff(Browser::caption($clean)['live'], ['p']))->toBe([]);
    }
})->with([
    'named' => ['&lt;img src=x onerror=alert(1)&gt;'],
    'named, upper case' => ['&LT;img src=x onerror=alert(1)&GT;'],
    'decimal' => ['&#60;img src=x onerror=alert(1)&#62;'],
    'decimal, padded' => ['&#0000060;img src=x onerror=alert(1)>'],
    'decimal, no semicolon' => ['&#60img src=x onerror=alert(1)>'],
    'hexadecimal' => ['&#x3c;img src=x onerror=alert(1)>'],
    'hexadecimal, upper case' => ['&#X003C;img src=x onerror=alert(1)>'],
    'hexadecimal, no semicolon' => ['&#x3cimg src=x onerror=alert(1)>'],
    'named, no semicolon' => ['&ltimg src=x onerror=alert(1)>'],
    'encoded first letter' => ['&lt;&#105;mg src=x onerror=alert(1)>'],
    'two semicolons' => ['&lt;;img src=x onerror=alert(1)>'],
    'encoded semicolon' => ['&lt&#59;img src=x onerror=alert(1)>'],
    'encoded twice' => ['&amp;lt;img src=x onerror=alert(1)&amp;gt;'],
    'nested' => ['&&lt;lt;img src=x onerror=alert(1)>'],
    'comment' => ['&lt;!--><img src=x onerror=alert(1)&gt;'],
    'end tag' => ['&lt;/h4&gt;&lt;svg/onload=alert(1)&gt;'],
]);

it('keeps the tags and attributes the CMS allowed, before and after decoding', function (string $html, array $live, string $shown) {
    $clean = Markup::html($html);

    expect(Browser::between($clean))->toBe(['text' => $shown, 'live' => $live])
        ->and(Browser::caption($clean))->toBe(['text' => $shown, 'live' => $live])
        ->and(Markup::html($clean))->toBe($clean);
})->with([
    'formatting' => ['<p>New <strong>text</strong> &amp; "more"</p>', ['p', 'strong'], 'New text & "more"'],
    'link' => ['<a href="/shop?a=1&amp;copy=2" target="_blank">x</a>', ['a', 'href=/shop?a=1&copy=2', 'target=_blank'], 'x'],
    'less than' => ['<p>1 &lt; 2 and &lt;b&gt;</p>', ['p'], '1 < 2 and <b>'],
    'less than before a tag' => ['<p>&lt;<em>b</em></p>', ['p', 'em'], '<b'],
    'quotes in an attribute' => ['<a title="say &quot;hi&quot;">x</a>', ['a', "title=say 'hi'"], 'x'],
    'attribute that would open another' => ['<a title="&quot; onmouseover=&quot;alert(1)">x</a>', ['a', "title=' onmouseover='alert(1)"], 'x'],
    'attribute that would close the tag' => ['<a title="&quot;&gt;&lt;img src=x onerror=alert(1)&gt;">x</a>', ['a', "title='><img src=x onerror=alert(1)>"], 'x'],
    'single quotes' => ["<a title='it&#39;s &quot;x&quot;'>x</a>", ['a', "title=it's 'x'"], 'x'],
    'script address encoded twice' => ['<a href="javascript&amp;#58;alert(1)">x</a>', ['a'], 'x'],
    'script address, no semicolon' => ['<a href="javascript&amp;#58alert(1)">x</a>', ['a'], 'x'],
    'script address encoded six times' => ['<a href="javascript&amp;amp;amp;amp;amp;amp;#58;alert(1)">x</a>', ['a'], 'x'],
    'style encoded twice' => ['<p style="color:red&amp;#59;position:fixed">x</p>', ['p'], 'x'],
    'style' => ['<p style="text-align: center">x</p>', ['p', 'style=text-align: center'], 'x'],
]);

it('leaves no comment that could hold or end the layout', function (string $value) {
    foreach ([Markup::text($value), Markup::html($value), Markup::attribute($value)] as $clean) {
        expect($clean)->not->toContain('<!--')->not->toContain('-->')->not->toContain('--!>');
    }
})->with(['a <!-- {"type":"layout"} --> b', 'a --> b', 'a --!> b', '<!-- {"type":"layout"}', '<!<!-- x -->-- {"type":"layout"} -->']);

it('keeps attribute text inside the attribute and shows it as typed', function (string $value) {
    $clean = Markup::attribute($value);

    expect(Browser::rawAttribute($clean))->toBe(['text' => $value, 'live' => []])
        ->and(Browser::encodedAttribute($clean))->toBe($value)
        ->and(Markup::attribute(Markup::typed($clean)))->toBe($clean)
        ->and(Markup::attribute($clean))->toBe($clean);
})->with(['He said "hi"', 'x" onerror="alert(1)', 'a < b > c', "it's 5 & more", 'plain']);

it('leaves no quoted address in a text: YOOtheme would complete it and end the attribute around it', function (string $value) {
    $tag = '<a title="' . htmlspecialchars($value, ENT_COMPAT) . '">x</a>';
    foreach ([Markup::text($value), Markup::attribute($value), Markup::html("<p>{$value}</p>"), Markup::html($tag)] as $clean) {
        expect($clean)->not->toMatch("/=\\s*'/");
    }
    expect(Browser::between(Markup::text($value)))->toBe(['text' => $value, 'live' => []])
        ->and(Browser::rawAttribute(Markup::attribute($value)))->toBe(['text' => $value, 'live' => []])
        ->and(Browser::caption(Markup::html($tag))['live'])->toBe(['a', "title={$value}"]);
})->with([
    'address' => ["x src='y' onerror=alert(1) z"],
    'two addresses' => ["x src='y' href='z' onerror=alert(1)"],
    'spaces' => ["x src= \t'y' onerror=alert(1) z"],
    'repeated' => ["x src='='y' onerror=alert(1) z"],
]);

it('knows an address by the scheme a browser would use', function (string $url, bool $allowed) {
    expect(Markup::allowedUrl($url))->toBe($allowed);
})->with([
    ['https://example.test/a:b?c=1&d=2#e', true],
    ['/a?x=javascript:1', true],
    ['index.php?option=com_content&view=article&id=1:a', true],
    ['#anchor', true],
    ['mailto:a@example.test', true],
    ['tel:+4312345', true],
    ['', true],
    ['javascript:alert(1)', false],
    ["java\tscript:alert(1)", false],
    ['javascript&#58;alert(1)', false],
    ['javascript&#58alert(1)', false],
    ['javascript&amp;#x3a;alert(1)', false],
    ['&#106avascript:alert(1)', false],
    ['data:text/html,x', false],
]);

it('keeps a typed less-than sign from the filter, not a tag', function () {
    expect(Markup::prepare('a < b, <3, 1<2 <b>bold</b><br/></p>'))->toBe('a &lt; b, &lt;3, 1&lt;2 <b>bold</b><br/></p>');
});

it('takes long addresses, but none that would keep the server busy', function () {
    $address = fn(int $length): string => '/' . str_repeat('a', $length - 1);
    expect(Link::clean($address(8192)))->toBe($address(8192))
        ->and(Link::clean($address(8193)))->toBe('');
});

it('reads an attribute in capitals or without quotes as the browser does', function (string $html, string $clean) {
    expect(Markup::html($html))->toBe($clean);
})->with([
    'address in capitals, script encoded twice' => ['<a HREF="javascript&amp;#58;alert(1)">x</a>', '<a >x</a>'],
    'style in capitals, encoded twice' => ['<P STYLE="color:red&amp;#59;position:fixed">x</P>', '<P >x</P>'],
    'no quotes' => ['<a href=/page target=_blank>x</a>', '<a href="/page" target="_blank">x</a>'],
    'no quotes, script encoded twice' => ['<a href=javascript&amp;#58;alert(1)>x</a>', '<a >x</a>'],
    'single quotes' => ["<a href='/page'>x</a>", '<a href="/page">x</a>'],
]);

it('drops an encoded attribute only where it is an address that is not allowed, or a style', function (string $html) {
    expect(Markup::html($html))->toBe($html);
})->with([
    'a title that reads like a script address' => ['<a title="javascript&amp;#58;alert(1)">x</a>'],
    'an allowed address, encoded twice' => ['<a href="/shop?a=1&amp;amp;b=2">x</a>'],
]);

it('takes a comment out and leaves nothing in its place', function () {
    expect(Markup::html('a<!-- {"type":"layout"} -->b'))->toBe('ab')
        ->and(Markup::html('a<!-- open'))->toBe('a')
        ->and(Markup::prepare('a<!-- {"type":"layout"} -->b <!-- x --!>c'))->toBe('ab c');
});

it('gives back both quotes as typed, and nothing else', function () {
    expect(Markup::typed('It&#039;s &quot;x&quot; &lt;b&gt; &amp;quot;'))->toBe('It\'s "x" &lt;b&gt; &amp;quot;');
});

it('knows an allowed scheme in capitals and with whitespace inside, as browsers read it', function (string $url) {
    expect(Markup::allowedUrl($url))->toBeTrue();
})->with(['HTTPS://example.test', 'MailTo:a@example.test', "ht\ttps://example.test", "h\nttps://example.test", ' https://example.test']);

it('reads an address encoded up to four times, and refuses one encoded more often than anybody means', function () {
    $encoded = static fn(int $times): string => '/shop?a=1&' . str_repeat('amp;', $times) . 'b=2';

    expect(Markup::allowedUrl($encoded(4)))->toBeTrue()
        ->and(Markup::allowedUrl($encoded(5)))->toBeFalse()
        ->and(Markup::allowedUrl('javascript&' . str_repeat('amp;', 3) . '#58;alert(1)'))->toBeFalse();
});

it('drops an encoded script address in every attribute that takes an address', function (string $name) {
    expect(Markup::html("<a {$name}=\"javascript&amp;#58;alert(1)\">x</a>"))->toBe('<a >x</a>')
        ->and(Markup::html("<a {$name}=\"/page?a=1&amp;amp;b=2\">x</a>"))->toBe("<a {$name}=\"/page?a=1&amp;amp;b=2\">x</a>");
})->with(['href', 'src', 'cite', 'action', 'formaction', 'background', 'poster', 'data', 'longdesc', 'xlink:href']);

it('reads the names HTML has for a colon, a tab and a line break in an address', function (string $url) {
    expect(Markup::allowedUrl($url))->toBeFalse();
})->with(['javascript&colon;alert(1)', 'javascript&amp;colon;alert(1)', 'java&Tab;script&colon;alert(1)', 'java&NewLine;script:alert(1)']);

it('gives an empty text, which counts as refused, when PHP gives up on a pattern', function (Closure $clean) {
    $limit = (string) ini_get('pcre.backtrack_limit');
    ini_set('pcre.backtrack_limit', '0');
    try {
        $value = $clean();
    } finally {
        ini_set('pcre.backtrack_limit', $limit);
    }

    expect($value)->toBe('');
})->with([
    'a text' => [static fn(): string => Markup::text("a < b = 'x' -->")],
    'a title' => [static fn(): string => Markup::title('a<br>b', static fn(string $value): string => $value)],
    'HTML' => [static fn(): string => Markup::html('<p title="x">Hello</p>')],
    'HTML before the filter of the CMS' => [static fn(): string => Markup::prepare('a &lt b <!-- x -->')],
    'a link' => [static fn(): string => Link::clean("/a\x01b")],
]);

it('reads a number that stands for no character as nothing', function () {
    expect(Markup::allowedUrl('/a&#xD800;b'))->toBeTrue()
        ->and(Markup::allowedUrl('java&#xD800;script&#58;alert(1)'))->toBeFalse()
        ->and(Markup::html('<a href="java&amp;#xD800;script&amp;#58;alert(1)">x</a>'))->toBe('<a >x</a>');
});
