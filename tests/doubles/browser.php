<?php

declare(strict_types=1);

/**
 * What a browser makes of a value in the three places YOOtheme's templates print it: between tags, inside a
 * double-quoted attribute, and in the lightbox caption (an attribute whose text is then read as HTML).
 */
final class Browser
{
    /** @return array{text: string, live: list<string>} the visible text, and every tag and attribute it created */
    public static function between(string $value): array
    {
        return self::read($value);
    }

    /** @return array{text: string, live: list<string>} */
    public static function caption(string $value): array
    {
        // YOOtheme encodes the attribute without encoding references again.
        $attribute = '<a data-caption="' . htmlspecialchars("<h4>{$value}</h4>", ENT_COMPAT, 'UTF-8', false) . '"></a>';
        $caption = self::read(self::body($attribute)->querySelector('a')->getAttribute('data-caption'));
        array_splice($caption['live'], 0, 1);

        return $caption;
    }

    /** The fallback content prints the attribute raw. */
    public static function rawAttribute(string $value): array
    {
        $image = self::body('<img src="a.jpg" alt="' . $value . '">');

        return ['text' => (string) $image->querySelector('img')->getAttribute('alt'), 'live' => array_slice(self::live($image), 3)];
    }

    /** The page templates print it encoded, but not references again. */
    public static function encodedAttribute(string $value): string
    {
        return self::rawAttribute(htmlspecialchars($value, ENT_COMPAT, 'UTF-8', false))['text'];
    }

    private static function read(string $html): array
    {
        $body = self::body($html);

        return ['text' => (string) $body->textContent, 'live' => self::live($body)];
    }

    private static function body(string $html): \Dom\Element
    {
        return \Dom\HTMLDocument::createFromString("<!DOCTYPE html><body>{$html}", LIBXML_NOERROR, 'UTF-8')->body;
    }

    /** @return list<string> */
    private static function live(\Dom\Element $body): array
    {
        $live = [];
        foreach ($body->querySelectorAll('*') as $element) {
            $live[] = strtolower($element->tagName);
            foreach ($element->attributes as $attribute) {
                $live[] = "{$attribute->name}={$attribute->value}";
            }
        }

        return $live;
    }
}
