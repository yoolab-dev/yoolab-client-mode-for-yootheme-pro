<?php

declare(strict_types=1);

namespace ClientMode;

/**
 * Last step of cleaning a client's text, after the CMS's own filter.
 *
 * YOOtheme's templates print these values as they are, some of them inside an attribute, and its lightbox puts a title
 * and content through an attribute that is read back as HTML: one level of character references is decoded there, so
 * `&lt;img onerror=…&gt;` becomes a tag. The results below mean the same before and after that extra decoding.
 *
 * YOOtheme then completes the relative addresses of the finished page by pattern, also in what is only the text of an
 * attribute: ` src='x'` there comes out with double quotes and ends it. So no single quote may follow a `=`.
 */
final class Markup
{
    private const array URL_ATTRIBUTES = ['href', 'src', 'cite', 'action', 'formaction', 'background', 'poster', 'data', 'longdesc', 'xlink:href'];

    /** A `<`, typed or written as a character reference, with or without its semicolon. */
    private const string LESS_THAN = '/<|&(?:lt|LT);|&(?:lt|LT)(?![A-Za-z0-9]*;)|&#0*60(?:;|(?![0-9]))|&#[xX]0*3[cC](?:;|(?![0-9A-Fa-f]))/';

    private const string TAG = '</?[a-z][a-z0-9-]*+(?:[^<>"\']++|"[^"]*+"|\'[^\']*+\')*+>';

    private const string ATTRIBUTE = '(?<=[\s"\'/])([a-z][^\s=/"\'<>]*+)\s*+=\s*+(?:"([^"]*+)"|\'([^\']*+)\'|([^\s"\'<>]++))';

    private const string BREAK = "\u{E000}";

    /** Plain text printed between tags. */
    public static function text(string $value): string
    {
        // A reference without its semicolon is text in both readings; with it, only where no tag can start.
        $value = (string) preg_replace_callback(
            self::LESS_THAN,
            static function (array $match) use ($value): string {
                [$found, $offset] = $match[0];

                return preg_match('/\G(?:[\s0-9=;]|$)/D', $value, offset: $offset + strlen($found)) === 1 ? '&lt;' : '&lt';
            },
            $value,
            flags: PREG_OFFSET_CAPTURE,
        );

        return self::keepComment((string) preg_replace("/(=\\s*+)'/", '$1&#039;', $value));
    }

    /**
     * text() for a title: `<br>` is the one tag that agencies write into such a field, and the only one that stays.
     *
     * @param \Closure(string $value): string $plain the CMS's own way to take out every tag
     */
    public static function title(string $value, \Closure $plain): string
    {
        // A character without a meaning stands for the break, so a `<br>` inside another tag still goes with it.
        $value = (string) preg_replace('~<br\s*/?>~i', self::BREAK, str_replace(self::BREAK, '', $value));

        return str_replace(self::BREAK, '<br>', self::text($plain($value)));
    }

    /** Plain text printed inside a double-quoted attribute. No single quote either, see above. */
    public static function attribute(string $value): string
    {
        return strtr($value, ['"' => '&quot;', "'" => '&#039;', '<' => '&lt;', '>' => '&gt;']);
    }

    /** The quotes attribute() encoded, as the client typed them. The rest stays: a bare `<b>` would be taken for a tag. */
    public static function typed(string $value): string
    {
        return strtr($value, ['&quot;' => '"', '&#039;' => "'"]);
    }

    /** HTML that the CMS's filter has already reduced to allowed tags and attributes. */
    public static function html(string $value): string
    {
        $parts = preg_split('~(' . self::TAG . ')~i', self::withoutComments($value), flags: PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return '';
        }
        foreach ($parts as $i => $part) {
            $parts[$i] = $i % 2 === 1 ? self::tag($part) : self::text($part);
        }

        return self::keepComment(implode('', $parts));
    }

    /**
     * Before the CMS's filter, whose own encoding would otherwise show the short `&lt` of an earlier save. Comments go
     * too: the layout itself lives in one.
     */
    public static function prepare(string $value): string
    {
        return (string) preg_replace('/&lt(?![a-z0-9]*;)/', '&lt;', self::keepLessThan(self::withoutComments($value)));
    }

    /** The filters take "<3" or "a < b" for a tag and drop the text after it. */
    public static function keepLessThan(string $value): string
    {
        return (string) preg_replace('~<(?![a-z/!?])~i', '&lt;', $value);
    }

    private static function withoutComments(string $value): string
    {
        return (string) preg_replace('/<!--.*?(?:--!?>|$)/s', '', $value);
    }

    /** The layout is stored in an HTML comment: no value may end it. */
    private static function keepComment(string $value): string
    {
        return (string) preg_replace('/--(!?)>/', '--$1&gt;', $value);
    }

    private static function tag(string $tag): string
    {
        return (string) preg_replace_callback(
            '~' . self::ATTRIBUTE . '~i',
            static function (array $match): string {
                $name = strtolower($match[1]);
                $value = html_entity_decode($match[4] ?? $match[3] ?? $match[2] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (self::decode($value) !== $value && ($name === 'style' || (in_array($name, self::URL_ATTRIBUTES, true) && !self::allowedUrl($value)))) {
                    return '';
                }

                // A double quote would end the attribute after the extra decoding. For the single one see above.
                return $match[1] . '="' . htmlspecialchars(str_replace('"', "'", $value), ENT_QUOTES, 'UTF-8') . '"';
            },
            $tag,
        );
    }

    /**
     * Relative, or with an allowed scheme, however often its characters are encoded. Browsers skip whitespace and
     * control characters inside a scheme.
     */
    public static function allowedUrl(string $url): bool
    {
        $url = self::decode($url);

        return $url !== null && (
            preg_match('~^([a-z][^/?#:]*):~i', (string) preg_replace('/[\x00-\x20\x7F]+/', '', $url), $scheme) !== 1
            || in_array(strtolower($scheme[1]), Link::SCHEMES, true)
        );
    }

    /**
     * Every level of character references, also the numeric ones a browser reads without their semicolon.
     *
     * @return string|null null = encoded so often that nobody means it
     */
    private static function decode(string $value): ?string
    {
        for ($level = 0; $level < 5; $level++) {
            $before = $value;
            $value = (string) preg_replace_callback(
                '/&#(?:x0*([0-9a-f]{1,6})|0*([0-9]{1,7}));?/i',
                static fn(array $match): string => (string) mb_chr((int) ($match[2] ?? hexdec($match[1])), 'UTF-8'),
                html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            );
            if ($value === $before) {
                return $value;
            }
        }

        return null;
    }
}
