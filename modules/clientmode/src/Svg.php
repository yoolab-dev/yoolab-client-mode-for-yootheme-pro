<?php

declare(strict_types=1);

namespace ClientMode;

/**
 * Is an SVG file only a drawing? YOOtheme can print an SVG image into the page itself ("Make SVG stylable with CSS"), and
 * then a script inside the file runs there.
 *
 * Allow-list on the raw text, without a parser: a browser reads the same file as XML or as HTML, and every tag that either
 * of them could see is written out here. In doubt the file is refused.
 */
final class Svg
{
    private const array TAGS = [
        'svg', 'g', 'defs', 'symbol', 'use', 'switch', 'title', 'desc', 'metadata', 'style', 'path', 'rect', 'circle', 'ellipse',
        'line', 'polyline', 'polygon', 'text', 'tspan', 'textpath', 'image', 'lineargradient', 'radialgradient', 'stop', 'pattern',
        'clippath', 'mask', 'marker', 'filter', 'feblend', 'fecolormatrix', 'fecomponenttransfer', 'fecomposite', 'feconvolvematrix',
        'fediffuselighting', 'fedisplacementmap', 'fedistantlight', 'fedropshadow', 'feflood', 'fefunca', 'fefuncb', 'fefuncg',
        'fefuncr', 'fegaussianblur', 'feimage', 'femerge', 'femergenode', 'femorphology', 'feoffset', 'fepointlight',
        'fespecularlighting', 'fespotlight', 'fetile', 'feturbulence',
    ];

    /** Notes of drawing programs, such as <sodipodi:namedview>. The part after the colon must not be a tag that acts. */
    private const string NOTES = '~^(?:rdf|cc|dc|sodipodi|inkscape|sketch|serif|i|x)(?::(?!(?:script|handler|listener|foreignobject|iframe|object|embed|a|animate\w*|set|audio|video|form|input|link|meta|base)$)[\w.-]+)$~iD';

    public static function harmless(string $file): bool
    {
        if (!mb_check_encoding($file, 'UTF-8') || str_contains($file, "\0")) {
            return false;
        }
        $refused = [
            // Another character set would be read differently by the browser.
            '~encoding\s*=\s*["\'](?!utf-8["\'])~i',
            // Only <?xml …, a plain DOCTYPE, comments and CDATA: no style sheets that transform, no entities.
            '~<\?(?!xml\s)~i',
            '~<!(?!--|\[CDATA\[|DOCTYPE\s[^\[>]*>)~i',
            // Event handlers, and attributes that UIkit acts on.
            '~(?<![\w-])(?:[\w-]+:)?on[a-z]+\s*=~i',
            '~(?<![\w-])(?:data-)?uk-[\w-]+\s*=~i',
            // Addresses: a part of the drawing itself or a picture inside the file.
            '~href\s*=(?!\s*["\'](?:\#|data:image/(?:png|jpe?g|gif|webp)[;,]))~i',
        ];
        foreach ($refused as $pattern) {
            if (preg_match($pattern, $file) !== 0) {
                return false;
            }
        }
        if (preg_match_all('~</?([a-z][^\s/>]*)~i', $file, $tags) < 1) {
            return false;
        }
        foreach (array_unique($tags[1]) as $tag) {
            if (!in_array(strtolower((string) preg_replace('/^svg:/', '', $tag)), self::TAGS, true) && preg_match(self::NOTES, $tag) !== 1) {
                return false;
            }
        }

        return true;
    }
}
