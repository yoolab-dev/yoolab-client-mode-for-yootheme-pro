<?php

declare(strict_types=1);

namespace ClientMode;

/** Links a client may enter. The value is kept as typed: a relative address is how YOOtheme stores a picked page or file. */
final class Link
{
    public const array SCHEMES = ['http', 'https', 'mailto', 'tel', 'sms', 'whatsapp'];

    /** @return string '' = refused */
    public static function clean(string $value): string
    {
        // Browsers ignore control characters inside a scheme, so they go before the check.
        do {
            $before = $value;
            $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5);
        } while ($value !== $before);
        $value = str_replace(' ', '%20', trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $value)));
        if (preg_match('/["\'<>\\\\]/', $value) === 1) {
            return '';
        }
        // Anything before the first colon counts as a scheme, unless a path, query or anchor started earlier.
        if (preg_match('~^([^:/?#]*):~', $value, $scheme) === 1 && !in_array(strtolower($scheme[1]), self::SCHEMES, true)) {
            return '';
        }
        // Character references that a browser reads without their semicolon.
        if (!Markup::allowedUrl($value)) {
            return '';
        }

        // What people type for a web address; without the scheme it would be a page of this site.
        return preg_match('/^www\./i', $value) === 1 ? "http://{$value}" : $value;
    }
}
