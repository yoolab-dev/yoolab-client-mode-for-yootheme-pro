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
