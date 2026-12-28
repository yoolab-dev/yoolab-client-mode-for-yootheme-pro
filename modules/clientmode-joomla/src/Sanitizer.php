<?php

declare(strict_types=1);

namespace ClientMode\Joomla;

defined('_JEXEC') or exit;

use ClientMode\Markup;
use Joomla\Filter\InputFilter;

final class Sanitizer
{
    /** Allow-lists: Joomla's own default filter is a block-list and keeps data-uk-* attributes. */
    private const array TAGS = [
        'p', 'br', 'hr', 'span', 'div', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'ins', 'mark', 'small', 'sub', 'sup',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'blockquote', 'cite', 'q', 'code', 'pre',
        'a', 'img', 'figure', 'figcaption', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption', 'abbr', 'time',
    ];

    private const array ATTRIBUTES = [
        'href', 'target', 'rel', 'title', 'class', 'id', 'lang', 'dir', 'src', 'alt', 'width', 'height', 'loading',
        'colspan', 'rowspan', 'scope', 'cite', 'datetime', 'start', 'aria-label',
    ];

    public static function sanitize(string $kind, string $value): string
    {
        return match ($kind) {
            'html' => Markup::html((string) self::filter()->clean(Markup::prepare($value), 'html')),
            'image' => self::image($value),
            'link' => self::link($value),
            'attribute' => Markup::attribute(self::plain($value)),
            default => Markup::text(self::plain($value)),
        };
    }

    private static function plain(string $value): string
    {
        return trim(strip_tags(Markup::keepLessThan($value)));
    }

    private static function filter(): InputFilter
    {
        return new InputFilter(
            self::TAGS,
            self::ATTRIBUTES,
            InputFilter::ONLY_ALLOW_DEFINED_TAGS,
            InputFilter::ONLY_ALLOW_DEFINED_ATTRIBUTES,
        );
    }

    /** Browsers ignore whitespace and control characters inside a scheme, so they go before the check. */
    private static function link(string $value): string
    {
        $value = trim((string) preg_replace('/[\x00-\x20\x7F]+/', '', html_entity_decode($value, ENT_QUOTES | ENT_HTML5)));
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $value, $scheme) === 1
            && !in_array(strtolower($scheme[1]), ['http', 'https', 'mailto', 'tel'], true)) {
            return '';
        }

        return preg_match('/["\'<>\\\\]/', $value) === 1 || !Markup::allowedUrl($value) ? '' : $value;
    }

    /** `images/photo.jpg`, with or without the media field's `#joomlaImage://…` suffix. */
    private static function image(string $value): string
    {
        $path = explode('#', $value, 2)[0];

        return $value === '' || (
            preg_match('#^/?images/[^"\'<>\\\\]+\.(jpe?g|png|gif|webp|avif|svg)$#iD', $path) === 1
            && !str_contains($path, '..')
            && preg_match('/["\'<>\\\\\x00-\x1F\x7F]/', $value) !== 1
        ) ? $value : '';
    }
}
