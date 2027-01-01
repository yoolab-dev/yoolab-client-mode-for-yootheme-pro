<?php

declare(strict_types=1);

use ClientMode\Svg;

it('takes drawings', function (string $file) {
    expect(Svg::harmless($file))->toBeTrue();
})->with([
    'plain' => ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 9 9"><path d="M0 0h9"/></svg>'],
    'as programs write it' => [<<<'SVG'
        <?xml version="1.0" encoding="UTF-8" standalone="no"?>
        <!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">
        <!-- Created with Inkscape -->
        <svg xmlns="http://www.w3.org/2000/svg" xmlns:svg="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:sodipodi="x" version="1.1">
          <sodipodi:namedview id="a" /><metadata><rdf:RDF><cc:Work rdf:about=""><dc:format>image/svg+xml</dc:format></cc:Work></rdf:RDF></metadata>
          <style type="text/css"><![CDATA[ .st0 { fill: url(#g) } ]]></style>
          <defs><linearGradient id="g"><stop offset="0" /></linearGradient><clipPath id="c"><rect /></clipPath></defs>
          <svg:g clip-path="url(#c)"><use xlink:href="#g" /><image href="data:image/png;base64,AAAA" /></svg:g>
        </svg>
        SVG],
]);

it('refuses what could act', function (string $inside) {
    expect(Svg::harmless("<svg xmlns=\"http://www.w3.org/2000/svg\"><path/>{$inside}</svg>"))->toBeFalse();
})->with([
    '<script>alert(1)</script>', '<SCRIPT href="#a"/>', '<svg:script>1</svg:script>', '<x:script xmlns:x="http://www.w3.org/2000/svg">1</x:script>',
    '<g onload="1"/>', '<g/onload=1>', "<g id='a'onclick='1'/>", '<g ev:onload = "1"/>', '<foreignObject><p/></foreignObject>',
    '<a href="#x"><path/></a>', '<a href="javascript:alert(1)"/>', '<use href="https://evil.test/#a"/>', '<use xlink:href="data:image/svg+xml,x"/>',
    '<use href=" javascript:1"/>', '<use href=x />', '<animate attributeName="href" to="javascript:1"/>', '<set/>', '<iframe/>',
    '<g data-uk-tooltip="title: x"/>', '<g uk-toggle="x"/>', '<!DOCTYPE svg [<!ENTITY a "b">]>', '<!ENTITY a "b">', '<?xml-stylesheet href="#a"?>',
    '<?php ?>', "<g>\0</g>", "\xff", '<path<script>',
]);

it('refuses other files with that name', function (string $file) {
    expect(Svg::harmless($file))->toBeFalse();
})->with(['', 'text', "\x1f\x8b\x08", '<?xml version="1.0" encoding="UTF-7"?><svg/>', '<html></html>']);

it('takes a drawing of one tag, and none without a tag', function () {
    expect(Svg::harmless('<svg xmlns="http://www.w3.org/2000/svg"/>'))->toBeTrue()
        ->and(Svg::harmless('no drawing at all'))->toBeFalse()
        ->and(Svg::harmless(''))->toBeFalse();
});
